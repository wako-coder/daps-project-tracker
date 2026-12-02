import { test, expect } from '@playwright/test';
import { login, ids } from './helpers.js';

// Playwright cannot cut a service worker off the network in Chromium, so this checks
// what the worker stores rather than pulling the plug: the offline page is cached on
// install, "My tasks" is kept after a visit, and logging out removes it.
test('the site installs as an app and keeps My tasks for offline reading', async ({ page }) => {
    await login(page);
    const { org } = await ids(page);

    const manifest = await (await page.request.get('/manifest.webmanifest')).json();
    expect(manifest.start_url).toBe('/orgs');
    expect(manifest.display).toBe('standalone');
    expect((await page.request.get('/icons/icon-512.png')).status()).toBe(200);
    expect((await page.request.get('/offline.html')).status()).toBe(200);

    const myTasks = `/orgs/${org}/my-tasks`;
    await page.goto(myTasks);
    await page.evaluate(() => navigator.serviceWorker.ready);
    await page.reload();
    await expect.poll(() => page.evaluate(() => !!navigator.serviceWorker.controller)).toBe(true);

    // The offline page was cached on install.
    expect(await page.evaluate(async () => !!(await caches.match('/offline.html')))).toBe(true);

    // A visit under the worker keeps a copy of My tasks, with its content.
    await page.reload();
    await expect.poll(() => page.evaluate(async (path) => {
        const hit = await caches.match(path, { cacheName: 'pt-pages' });
        return hit ? (await hit.text()).includes('Foundation') : false;
    }, myTasks)).toBe(true);

    // Other pages are never kept.
    await page.goto(`/orgs/${org}/dashboard`);
    expect(await page.evaluate(async () => (await (await caches.open('pt-pages')).keys()).map((r) => new URL(r.url).pathname))).toEqual([myTasks]);

    // Logging out removes the offline copy.
    await page.locator('.avatar-button').click(); // log out is in the account menu
    await page.getByRole('button', { name: 'Log out' }).click();
    await expect.poll(() => page.evaluate(async () => (await caches.keys()).includes('pt-pages'))).toBe(false);
});
