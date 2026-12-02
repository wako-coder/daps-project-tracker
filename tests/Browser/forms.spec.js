import { test, expect } from '@playwright/test';
import { login, ids, watchErrors } from './helpers.js';

test('a public form sent without an account becomes a task', async ({ page, browser }) => {
    const problems = watchErrors(page);
    await login(page);
    const { org, project } = await ids(page);

    await page.goto(`/orgs/${org}/projects/${project}/forms`);
    const create = page.locator('form[action$="/forms"]');
    await create.locator('input[name=title]').fill('Report a defect');
    await create.getByRole('button', { name: 'Create form' }).click();
    const link = await page.locator('main input[readonly]').first().inputValue();

    // Someone with no account opens the link.
    const visitor = await browser.newContext();
    const form = await visitor.newPage();
    await form.goto(link);
    await form.fill('input[name=title]', 'Crack near the stairs');
    await form.fill('input[name=name]', 'Visitor');
    await form.getByRole('button', { name: 'Send' }).click();
    await expect(form.locator('.notice')).toContainText('Thank you');
    await visitor.close();

    await page.goto(`/orgs/${org}/projects/${project}`);
    await expect(page.locator('main')).toContainText('Crack near the stairs');
    expect(problems).toEqual([]);
});
