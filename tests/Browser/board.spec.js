import { test, expect } from '@playwright/test';
import { login, ids, watchErrors } from './helpers.js';

test('dragging a card to another column on the board changes its status', async ({ page }) => {
    const problems = watchErrors(page);
    await login(page);
    const { org, project } = await ids(page);
    await page.goto(`/orgs/${org}/projects/${project}/board`);

    const column = (status) => page.locator(`[data-board-column="${status}"]`);
    const card = (status) => column(status).locator('[data-task-id]', { hasText: 'Columns and slabs' });

    // Put the card back in To do first, so the test can run more than once on the same data.
    if (await card('todo').count() === 0) {
        await page.locator('[data-task-id]', { hasText: 'Columns and slabs' }).locator('select').selectOption('todo');
        await expect(card('todo')).toBeVisible();
    }

    // A drag cannot scroll, so the card and the column must both be on the screen, however long To do is.
    await page.setViewportSize({ width: 1280, height: 2400 });
    await card('todo').locator('.badge').dragTo(column('done'), { targetPosition: { x: 40, y: 12 } });

    await expect(card('done')).toBeVisible();
    await expect(card('todo')).toHaveCount(0);

    // Saved, not only moved on the screen.
    await page.reload();
    await expect(card('done')).toBeVisible();
    await expect(card('done').locator('select')).toHaveValue('done');

    // The "Move to" menu moves it back without dragging.
    await card('done').locator('select').selectOption('todo');
    await expect(card('todo')).toBeVisible();
    expect(problems).toEqual([]);
});
