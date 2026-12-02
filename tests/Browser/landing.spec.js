import { test, expect } from '@playwright/test';
import { watchErrors } from './helpers.js';

test('the public page loads its pictures and works on a phone', async ({ page }) => {
    const problems = watchErrors(page);
    await page.goto('/');
    await expect(page.getByRole('heading', { level: 1 })).toHaveText('Know where every birr of a project has gone');

    // Every picture is really there (lazy ones are loaded by scrolling to them).
    for (const image of await page.locator('main img').all()) {
        await image.scrollIntoViewIfNeeded();
        await expect.poll(() => image.evaluate((img) => img.complete && img.naturalWidth > 0)).toBe(true);
    }

    // A question opens to its answer.
    await page.locator('#faq summary').first().click();
    await expect(page.locator('#faq details').first()).toHaveAttribute('open', '');

    // On a phone the links are behind the menu button.
    await page.setViewportSize({ width: 390, height: 800 });
    await page.getByRole('button', { name: 'Menu' }).click();
    await page.locator('#site-menu').getByRole('link', { name: 'Pricing' }).click();
    await expect(page.locator('#pricing')).toBeInViewport();
    expect(problems).toEqual([]);
});
