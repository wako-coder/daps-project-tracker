import { test, expect } from '@playwright/test';
import { login, ids, watchErrors } from './helpers.js';

// Every main page opens and runs its scripts without a JavaScript error. A page
// whose Alpine component points at something missing (the timeline drag panel
// once did) fails here.
test('the main pages load without JavaScript errors', async ({ page }) => {
    test.setTimeout(180_000); // two dozen pages, one after another
    const problems = watchErrors(page);
    await login(page);
    const { org, project } = await ids(page);

    const pages = [
        `/orgs/${org}`, `/orgs/${org}/dashboard`, `/orgs/${org}/projects`, `/orgs/${org}/projects/${project}`,
        `/orgs/${org}/projects/${project}/board`, `/orgs/${org}/projects/${project}/settings`, `/orgs/${org}/projects/${project}/calendar`, `/orgs/${org}/projects/${project}/timeline`,
        `/orgs/${org}/projects/${project}/budget`, `/orgs/${org}/projects/${project}/risks`, `/orgs/${org}/projects/${project}/time`,
        `/orgs/${org}/projects/${project}/fields`, `/orgs/${org}/projects/${project}/automations`, `/orgs/${org}/projects/${project}/docs`,
        `/orgs/${org}/my-tasks`, `/orgs/${org}/workload`, `/orgs/${org}/portfolio`, `/orgs/${org}/goals`, `/orgs/${org}/expenses`,
        `/orgs/${org}/reports`, `/orgs/${org}/settings`, `/orgs/${org}/settings/billing`, `/orgs/${org}/search?q=Foundation`, '/profile',
    ];

    for (const path of pages) {
        const response = await page.goto(path);
        expect(response.status(), path).toBe(200);
        await page.waitForLoadState('networkidle');
    }

    expect(problems).toEqual([]);
});
