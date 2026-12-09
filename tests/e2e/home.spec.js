import { test, expect } from '@playwright/test';

test('home page loads with no console errors', async ({ page }) => {
    const problems = [];
    page.on('console', (msg) => ['error', 'warning'].includes(msg.type()) && problems.push(msg.text()));
    page.on('pageerror', (err) => problems.push(err.message));

    const response = await page.goto('/');
    expect(response.status()).toBe(200);
    await expect(page.getByRole('heading', { level: 1, name: /Drive the Emerald Coast/ }).first()).toBeVisible();
    expect(problems).toEqual([]);
});

test('fonts are self-hosted', async ({ page }) => {
    const outside = [];
    page.on('request', (req) => /fonts\.(googleapis|gstatic|bunny)/.test(req.url()) && outside.push(req.url()));
    await page.goto('/');
    await page.evaluate(() => document.fonts.ready);
    expect(outside).toEqual([]);
    expect(await page.evaluate(() => document.fonts.check('16px Geist'))).toBe(true);
});
