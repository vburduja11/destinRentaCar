// Standard Playwright config so any Playwright runner (e.g. TideForge QA) can
// smoke-test a running copy of the site at APP_URL. The full browser suite
// lives in tests/Browser and runs through Pest (`make browser`).
import { defineConfig, devices } from '@playwright/test';

const baseURL = process.env.APP_URL || 'http://localhost:8000';

export default defineConfig({
    testDir: './tests/e2e',
    fullyParallel: true,
    forbidOnly: !!process.env.CI,
    retries: process.env.CI ? 1 : 0,
    reporter: [['list'], ['html', { open: 'never', outputFolder: 'storage/playwright-report' }]],
    outputDir: 'storage/playwright-results',
    use: { baseURL, trace: 'retain-on-failure', screenshot: 'only-on-failure' },
    projects: [
        { name: 'desktop-1440', use: { ...devices['Desktop Chrome'], viewport: { width: 1440, height: 900 } } },
        { name: 'phone-390', use: { ...devices['iPhone 13'], browserName: 'chromium', viewport: { width: 390, height: 844 } } },
        { name: 'ipad-1180', use: { ...devices['Desktop Chrome'], viewport: { width: 1180, height: 820 }, hasTouch: true } },
    ],
});
