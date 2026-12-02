import { test, expect } from '@playwright/test';
import { login } from './helpers.js';

// Paying (Chapa), single sign-on and Connect Telegram all post a form here and are
// then redirected to another https site. A Content-Security-Policy that limits
// form-action to our own site silently blocks that in Chromium; this catches it.
// Telegram is used because it needs no outside service: the test only checks that
// the browser is allowed to leave for t.me.
test('a form may redirect the browser to another https site', async ({ page, context }) => {
    await context.route('https://t.me/**', (route) => route.fulfill({ status: 200, contentType: 'text/html', body: '<h1>Telegram (stub)</h1>' }));
    await login(page);
    await page.goto('/profile');

    const connect = page.getByRole('button', { name: 'Connect Telegram' });
    await expect(connect).toBeVisible();
    // The form opens in a new tab (target=_blank).
    const [popup] = await Promise.all([page.waitForEvent('popup'), connect.click()]);
    await popup.waitForURL(/https:\/\/t\.me\/BrowserTestBot\?start=/, { waitUntil: 'domcontentloaded' });
    // Reaching t.me at all is the point: a blocked redirect leaves the new tab on our site or blank.
    expect(popup.url()).toMatch(/^https:\/\/t\.me\/BrowserTestBot\?start=[A-Za-z0-9]{32}$/);
});
