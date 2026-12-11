// End to end: a renter books and pays with Stripe's test Visa in the real Payment Element, and lands on
// the signed confirmation. Needs a seeded server with Stripe TEST keys (make e2e-booking). Never live keys.
import { test, expect } from '@playwright/test';

const day = (n) => new Date(Date.now() + n * 864e5).toISOString().slice(0, 10);
// Stripe re-lays out its form when the last field loses focus; click once it is still, as a person would.
// A small real JPEG (1×1 px is too small to be useful, so draw one in the browser and hand it over).
async function photo(page, name) {
    const base64 = await page.evaluate(async () => {
        const c = Object.assign(document.createElement('canvas'), { width: 640, height: 400 });
        const g = c.getContext('2d'); g.fillStyle = '#1d6b62'; g.fillRect(0, 0, 640, 400);
        g.fillStyle = '#fff'; g.font = '28px sans-serif'; g.fillText('SAMPLE LICENSE', 40, 80);
        return c.toDataURL('image/jpeg', 0.9).split(',')[1];
    });
    return { name, mimeType: 'image/jpeg', buffer: Buffer.from(base64, 'base64') };
}

// License and insurance card: real uploads through Livewire to the server (stored as encrypted WebP).
async function addPhotos(page) {
    await page.setInputFiles('input[aria-label="Choose a photo of your driver’s license"]', await photo(page, 'license.jpg'));
    await expect(page.getByText('Added · license.jpg')).toBeVisible({ timeout: 15000 });
    await page.setInputFiles('input[aria-label="Choose a photo of your insurance card"]', await photo(page, 'insurance.jpg'));
    await expect(page.getByText('Added · insurance.jpg')).toBeVisible({ timeout: 15000 });
}

async function settle(page) {
    await page.keyboard.press('Tab');
    await page.waitForTimeout(600);
}

// A 3-day trip on a random future date, so repeated runs don't fill up the fleet.
const trip = () => { const p = 40 + Math.floor(Math.random() * 250); return `pickup=${day(p)}T10:00&return=${day(p + 3)}T10:00&pickup_place=office&return_place=office`; };

test.describe('booking with Stripe test mode', () => {
    test.skip(!String(process.env.STRIPE_KEY || '').startsWith('pk_test_'), 'Needs a Stripe test publishable key (pk_test_…).');
    test.setTimeout(120_000);

    test('book, pay with the test Visa, see the confirmation', async ({ page }, info) => {
        test.skip(info.project.name !== 'desktop-1440', 'One paid booking per run is enough.');
        const errors = [];
        page.on('pageerror', (e) => errors.push(e.message));

        await page.goto(`/book?${trip()}`);
        await page.locator('button[aria-label^="Select this car: "]').first().click();
        await expect(page.getByText('Enhance your trip')).toBeVisible();
        await expect(page.getByText('Held for you').first()).toBeVisible();
        await page.click('aside button[wire\\:click="next"]');

        await expect(page.getByText('Who is driving?')).toBeVisible();
        await page.fill('#f-renter-name', 'Jordan A. Reyes');
        await page.fill('#f-renter-dob', '1990-04-18');
        await page.fill('#f-renter-email', 'jordan.reyes@example.com');
        await page.fill('#f-renter-phone', '(850) 555-0142');
        await page.fill('#f-renter-address', '100 Example St, Springfield, IL 62701');
        await page.fill('#f-license-number', 'D000-0000-0000');
        await page.selectOption('#f-license-state', { label: 'Illinois, USA' });
        await page.fill('#f-license-expires', '2035-04-18');
        await addPhotos(page);
        await page.check('input[wire\\:model="consent"]');
        await page.waitForTimeout(300);
        await page.click('aside button[wire\\:click="next"]');

        await expect(page.getByText('Check everything before you pay')).toBeVisible();
        for (const k of ['terms', 'card', 'same']) await page.check(`input[wire\\:model="agree.${k}"]`);
        await page.waitForTimeout(300);
        await page.click('aside button[wire\\:click="pay"]');

        await expect(page.getByText('Pay for your rental')).toBeVisible();
        const card = page.frameLocator('iframe[title*="Secure payment input frame"]');
        await card.locator('[name="number"]').fill('4242424242424242');
        await card.locator('[name="expiry"]').fill('12 / 34');
        await card.locator('[name="cvc"]').fill('123');
        const zip = card.locator('[name="postalCode"]');
        if (await zip.count()) await zip.fill('32550');
        await expect(card.getByText(/Link/)).toHaveCount(0); // Link is off
        await settle(page);
        await page.click('[data-pay]');

        await page.waitForURL(/\/booking\/DRC-\d+\/confirmed\?/, { timeout: 45_000 });
        await expect(page.getByText('See you on the Emerald Coast')).toBeVisible();
        await expect(page.getByText('Visa ending 4242').first()).toBeVisible();
        await expect(page.getByText('Confirmed', { exact: true })).toBeVisible();
        expect(errors).toEqual([]);
    });

    test('a declined test card keeps the renter on the payment step', async ({ page }, info) => {
        test.skip(info.project.name !== 'desktop-1440');
        await page.goto(`/book?${trip()}`);
        await page.locator('button[aria-label^="Select this car: "]').first().click();
        await page.click('aside button[wire\\:click="next"]');
        await page.fill('#f-renter-name', 'Sam R. Ortiz');
        await page.fill('#f-renter-dob', '1988-02-11');
        await page.fill('#f-renter-email', 'sam.ortiz@example.com');
        await page.fill('#f-renter-phone', '(850) 555-0199');
        await page.fill('#f-renter-address', '200 Example Ave, Destin, FL 32541');
        await page.fill('#f-license-number', 'D000-0000-0001');
        await page.selectOption('#f-license-state', { label: 'Florida, USA' });
        await page.fill('#f-license-expires', '2035-02-11');
        await addPhotos(page);
        await page.check('input[wire\\:model="consent"]');
        await page.waitForTimeout(300);
        await page.click('aside button[wire\\:click="next"]');
        for (const k of ['terms', 'card', 'same']) await page.check(`input[wire\\:model="agree.${k}"]`);
        await page.waitForTimeout(300);
        await page.click('aside button[wire\\:click="pay"]');
        const card = page.frameLocator('iframe[title*="Secure payment input frame"]');
        await card.locator('[name="number"]').fill('4000000000000002'); // Stripe test: generic decline
        await card.locator('[name="expiry"]').fill('12 / 34');
        await card.locator('[name="cvc"]').fill('123');
        const zip = card.locator('[name="postalCode"]');
        if (await zip.count()) await zip.fill('32541');
        await settle(page);
        await page.click('[data-pay]');
        await expect(page.getByText('Your card was not charged')).toBeVisible({ timeout: 30_000 });
        await expect(page).toHaveURL(/\/book/);
    });
});
