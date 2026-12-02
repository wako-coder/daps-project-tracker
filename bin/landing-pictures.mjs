// Takes the pictures on the public page (public/images/landing) from the
// showcase project, so they are real screens rather than mock-ups.
//
//   php artisan db:seed --class=ShowcaseSeeder     (a throwaway database)
//   BASE_URL=http://127.0.0.1:8000 node bin/landing-pictures.mjs
//
// Run it again whenever the screens it shows change.
import { chromium } from '@playwright/test';
import { readFileSync } from 'node:fs';

const base = process.env.BASE_URL || 'http://127.0.0.1:8000';
const out = 'public/images/landing';
const browser = await chromium.launch(process.env.CI ? {} : { channel: 'msedge' });
const page = await browser.newPage({ viewport: { width: 1280, height: 800 }, deviceScaleFactor: 1.5, colorScheme: 'light' });

await page.goto(`${base}/login`);
await page.fill('input[name=email]', 'showcase@hojiko.test');
await page.fill('input[name=password]', 'Browser-Test-Pass-2026');
await page.locator('form[action$="/login"] button[type=submit]').click();
await page.waitForURL(/\/orgs/);

await page.goto(`${base}/orgs`);
const org = (await page.locator('main a[href*="/orgs/"]:not([href*="notifications"])', { hasText: 'Abay Construction' }).first().getAttribute('href')).match(/orgs\/(\d+)/)[1];
await page.goto(`${base}/orgs/${org}/projects`);
const project = (await page.locator('main a[href*="/projects/"]', { hasText: 'Bole Mixed-Use Building' }).first().getAttribute('href')).match(/projects\/(\d+)/)[1];
const at = `${base}/orgs/${org}/projects/${project}`;

for (const [name, path] of [['overview', ''], ['budget', '/budget'], ['timeline', '/timeline'], ['expenses', '/expenses']]) {
    await page.goto(at + path);
    await page.waitForLoadState('networkidle');
    if (name === 'timeline') {
        // Straight to the bars.
        await page.evaluate(() => window.scrollTo(0, document.querySelector('table').getBoundingClientRect().top + window.scrollY - 24));
    }
    await page.screenshot({ path: `${out}/${name}.jpg`, type: 'jpeg', quality: 80 });
}

// The picture a shared link shows: the mark, the promise, and the overview.
const overview = readFileSync(`${out}/overview.jpg`).toString('base64');
const mark = readFileSync('public/brand/hojiko-mark.svg').toString('base64');
await page.setViewportSize({ width: 1200, height: 630 });
await page.goto(`${base}/login`); // for the fonts
await page.setContent(`<html><head>${await page.evaluate(() => [...document.querySelectorAll('link[rel=stylesheet]')].map((l) => l.outerHTML).join(''))}</head>
<body style="margin:0;width:1200px;height:630px;background:#f7f5ef;font-family:'IBM Plex Sans Variable',sans-serif;overflow:hidden;position:relative">
  <div style="position:absolute;left:64px;top:64px;width:500px">
    <div style="display:flex;align-items:center;gap:14px"><img src="data:image/svg+xml;base64,${mark}" width="56" height="56">
      <span style="font-family:'IBM Plex Sans Variable',sans-serif;font-weight:600;font-size:40px;color:#1b2420">Hojiko</span></div>
    <h1 style="font-family:'IBM Plex Sans Variable',sans-serif;font-weight:600;font-size:54px;line-height:1.08;letter-spacing:-0.02em;color:#1b2420;margin:48px 0 20px">Know where every birr of a project has gone</h1>
    <p style="font-size:22px;color:#5d6862;margin:0">Budgets, expenses and approvals for teams in Ethiopia</p>
  </div>
  <img src="data:image/jpeg;base64,${overview}" style="position:absolute;left:620px;top:90px;width:760px;border-radius:14px;border:1px solid #e3dfd4;box-shadow:0 24px 48px -16px rgba(29,92,72,.35)">
</body></html>`, { waitUntil: 'networkidle' });
await page.screenshot({ path: `${out}/share.jpg`, type: 'jpeg', quality: 85 });

await browser.close();
console.log(`Pictures written to ${out}`);
