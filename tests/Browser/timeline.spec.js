import { test, expect } from '@playwright/test';
import { login, ids, watchErrors } from './helpers.js';

test('dragging a bar on the timeline opens the dates panel and moves the task', async ({ page }) => {
    const problems = watchErrors(page);
    await login(page);
    const { org, project } = await ids(page);
    await page.goto(`/orgs/${org}/projects/${project}/timeline`);

    const bar = page.locator('tbody tr', { hasText: 'Foundation' }).locator('span.cursor-grab').first();
    await bar.scrollIntoViewIfNeeded();
    const box = await bar.boundingBox();
    const track = await bar.locator('xpath=..').boundingBox();
    const days = Number((await page.locator('[x-data^="timelineDrag"]').getAttribute('x-data')).match(/\((\d+)/)[1]);
    const dayWidth = track.width / days;

    await page.mouse.move(box.x + box.width / 2, box.y + box.height / 2);
    await page.mouse.down();
    await page.mouse.move(box.x + box.width / 2 + dayWidth * 3 + 1, box.y + box.height / 2, { steps: 10 });
    await page.mouse.up();

    const panel = page.getByRole('dialog');
    await expect(panel).toBeVisible();
    await expect(panel).toContainText('BOL-2');
    await expect(panel.locator('input[name=shift_dependents]')).toBeVisible();
    await panel.getByRole('button', { name: 'Save' }).click();

    await expect(page.locator('.notice')).toContainText('BOL-2 moved');
    expect(problems).toEqual([]);
});
