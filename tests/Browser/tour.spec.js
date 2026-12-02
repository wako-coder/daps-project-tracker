import { test, expect } from '@playwright/test';
import { login, watchErrors } from './helpers.js';

test('a newcomer sees the tour once, and can step through it', async ({ page }) => {
    const problems = watchErrors(page);
    await login(page, 'new@browser.test');
    // From a clean start, also on a retry: the profile's button shows the tour again.
    await page.goto('/profile');
    await page.getByRole('button', { name: 'Show the tour again' }).click();
    await page.locator('main a[href*="/orgs/"]').first().click();

    const card = page.getByRole('dialog');
    await expect(card).toContainText('Welcome to Project Tracker');
    for (const title of ['Projects', 'Start a project', 'Your tasks', 'Find anything', 'Notifications', 'Your language', 'Settings']) {
        await card.getByRole('button', { name: /Next|Done/ }).click();
        await expect(card.locator('h2')).toHaveText(title);
    }
    await card.getByRole('button', { name: 'Done' }).click();
    await expect(card).toBeHidden();

    await page.reload();
    await expect(page.getByRole('dialog')).toHaveCount(0);
    expect(problems).toEqual([]);
});
