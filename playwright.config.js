// Browser tests (tests/Browser): real Chromium against a running copy of the app,
// seeded with database/seeders/BrowserTestSeeder.php. They catch what the PHP
// tests cannot see: JavaScript errors, Content-Security-Policy blocks, dragging,
// the service worker. In CI the app is started by the workflow; locally set
// BROWSER_BASE_URL to wherever it runs.
import { defineConfig, devices } from '@playwright/test';

export default defineConfig({
    testDir: 'tests/Browser',
    timeout: 60_000,
    expect: { timeout: 10_000 },
    fullyParallel: false,
    workers: 1,
    retries: process.env.CI ? 1 : 0,
    reporter: process.env.CI ? [['list'], ['html', { open: 'never' }]] : 'list',
    use: {
        baseURL: process.env.BROWSER_BASE_URL || 'http://127.0.0.1:8000',
        trace: 'retain-on-failure',
        screenshot: 'only-on-failure',
        // Locally, the Edge already installed; in CI, Playwright's own Chromium.
        ...(process.env.CI ? {} : { channel: 'msedge' }),
    },
    projects: [{ name: 'chromium', use: { ...devices['Desktop Chrome'], ...(process.env.CI ? {} : { channel: 'msedge' }) } }],
});
