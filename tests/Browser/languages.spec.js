import { test, expect } from '@playwright/test';
import { login } from './helpers.js';

test('the interface switches between English, Amharic and Afaan Oromo', async ({ page }) => {
    await login(page);
    await page.locator('main a[href*="/orgs/"]').first().click();
    const nav = page.getByRole('navigation', { name: /Main|ዋና|Ijoo/ });

    await page.locator('.avatar-button').click(); // the language is in the account menu
    await page.getByRole('button', { name: 'Afaan Oromoo' }).click();
    await expect(nav).toContainText('Pirojektoota');
    await expect(page.locator('html')).toHaveAttribute('lang', 'om');

    await page.locator('.avatar-button').click();
    await page.getByRole('button', { name: 'አማርኛ' }).click();
    await expect(nav).toContainText('ፕሮጀክቶች');

    await page.locator('.avatar-button').click();
    await page.getByRole('button', { name: 'English' }).click();
    await expect(nav).toContainText('Projects');
});
