import { expect } from '@playwright/test';

export const PASSWORD = 'Browser-Test-Pass-2026';

export async function login(page, email = 'owner@browser.test') {
    await page.goto('/login');
    await page.fill('input[name=email]', email);
    await page.fill('input[name=password]', PASSWORD);
    await page.locator('form[action$="/login"] button[type=submit]').click();
    await expect(page).toHaveURL(/\/orgs/);
}

/** The organization and project the seeder made. */
export async function ids(page) {
    await page.goto('/orgs');
    const org = (await page.locator('main a[href*="/orgs/"]').first().getAttribute('href')).match(/\/orgs\/(\d+)/)[1];
    await page.goto(`/orgs/${org}/projects`);
    const href = await page.locator('main a', { hasText: 'Bole Tower' }).first().getAttribute('href');
    return { org, project: href.match(/projects\/(\d+)/)[1] };
}

/** Collects JavaScript errors and Alpine/Livewire warnings while a page is used. */
export function watchErrors(page) {
    const problems = [];
    page.on('pageerror', (error) => problems.push(`page error: ${error.message}`));
    page.on('console', (message) => {
        const text = message.text();
        if (message.type() === 'error' && !/favicon|Failed to load resource: the server responded with a status of 40[34]/.test(text)) {
            problems.push(`console error: ${text}`);
        }
        if (/Alpine Expression Error|Livewire.*(error|Error)/.test(text)) {
            problems.push(`warning: ${text}`);
        }
    });
    return problems;
}
