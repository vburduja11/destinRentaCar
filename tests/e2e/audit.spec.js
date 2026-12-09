// Visual + layout audit of every page: full-page, per-section and per-button screenshots
// (in focus, to show the focus ring) plus automatic checks. Run: make audit (needs a seeded server).
import { test, expect } from '@playwright/test';
import AxeBuilder from '@axe-core/playwright';
import fs from 'node:fs';
import path from 'node:path';

const OUT = process.env.AUDIT_DIR || 'storage/playwright-audit';
const day = (n) => { const d = new Date(Date.now() + n * 864e5); return d.toISOString().slice(0, 10); };

export const PUBLIC_PAGES = [
    ['home', '/'],
    ['book-vehicle', `/book?pickup=${day(40)}T10:00&return=${day(43)}T10:00&pickup_place=office&return_place=office`],
    ['delivery', '/delivery'],
    ['how-it-works', '/how-it-works'],
    ['faq', '/faq'],
    ['my-booking', '/my-booking'],
    ['legal-terms', '/legal/terms'],
    ['legal-privacy', '/legal/privacy'],
    ['legal-cancellation', '/legal/cancellation'],
];

export const ADMIN_PAGES = [
    ['admin-dashboard', '/admin'],
    ['admin-vehicle-classes', '/admin/vehicle-classes'],
    ['admin-vehicle-classes-create', '/admin/vehicle-classes/create'],
    ['admin-vehicles', '/admin/vehicles'],
    ['admin-vehicles-create', '/admin/vehicles/create'],
    ['admin-addons', '/admin/addons'],
    ['admin-addons-create', '/admin/addons/create'],
    ['admin-settings', '/admin/settings'],
    ['admin-business-details', '/admin/settings/business-details'],
    ['admin-business-hours', '/admin/settings/business-hours'],
    ['admin-business-rules', '/admin/settings/business-rules'],
    ['admin-locations', '/admin/settings/locations'],
    ['admin-delivery-zones', '/admin/settings/delivery-zones'],
];

/** Layout problems a person would notice: sideways scroll, clipped or tiny controls, unnamed buttons, broken images. */
export async function layoutProblems(page) {
    return page.evaluate(() => {
        const out = [];
        const vw = document.documentElement.clientWidth;
        if (document.documentElement.scrollWidth > vw + 1) out.push(`page scrolls sideways (${document.documentElement.scrollWidth} > ${vw})`);
        const visible = (el) => { const r = el.getBoundingClientRect(); const s = getComputedStyle(el); return r.width > 0 && r.height > 0 && s.visibility !== 'hidden' && s.display !== 'none' && !el.closest('[aria-hidden="true"], [inert], dialog:not([open])'); };
        const inScroller = (el) => { for (let p = el.parentElement; p; p = p.parentElement) { const o = getComputedStyle(p).overflowX; if (o === 'auto' || o === 'scroll' || o === 'hidden') return true; } return false; };
        // WCAG 2.2 SC 2.5.8 (target size, AA): 24×24, or enough spacing that 24px circles around targets don't overlap.
        // Exempt: visually hidden controls (sr-only skip link, inputs styled through their label), links inside text,
        // and controls whose clickable label/field wrapper is at least 24px.
        const srOnly = (el) => { const r = el.getBoundingClientRect(); return r.width <= 1 && r.height <= 1; };
        const hitArea = (el) => {
            const label = el.closest('label') || (el.labels && el.labels[0]);
            const r = el.getBoundingClientRect();
            if (label) { const l = label.getBoundingClientRect(); if (l.height >= r.height) return l; }
            return r;
        };
        const targets = [...document.querySelectorAll('button, a[href], [role="button"], input:not([type="hidden"]), select, textarea')]
            .filter((el) => visible(el) && !srOnly(el));
        const grow = (r) => { const cx = (r.left + r.right) / 2, cy = (r.top + r.bottom) / 2, w = Math.max(r.width, 24) / 2, h = Math.max(r.height, 24) / 2; return { l: cx - w, r: cx + w, t: cy - h, b: cy + h }; };
        const boxes = targets.map((el) => grow(hitArea(el)));
        const overlaps = (i) => boxes.some((o, j) => j !== i && !targets[j].contains(targets[i]) && !targets[i].contains(targets[j]) && o.l < boxes[i].r - 0.5 && o.r > boxes[i].l + 0.5 && o.t < boxes[i].b - 0.5 && o.b > boxes[i].t + 0.5);
        for (const [i, el] of targets.entries()) {
            const r = el.getBoundingClientRect();
            const name = (el.getAttribute('aria-label') || el.getAttribute('wire:key') && '' || el.getAttribute('aria-label') || el.textContent || el.getAttribute('title') || el.getAttribute('placeholder') || (el.labels && el.labels[0]?.textContent) || el.getAttribute('aria-labelledby') || '').trim();
            const tag = `${el.tagName.toLowerCase()}${el.id ? '#' + el.id : ''} "${name.replace(/\s+/g, ' ').slice(0, 40)}"`;
            if (!inScroller(el) && (r.left < -1 || r.right > vw + 1)) out.push(`off screen: ${tag} (${Math.round(r.left)}–${Math.round(r.right)})`);
            const inline = el.tagName === 'A' && getComputedStyle(el).display === 'inline' && el.parentElement && /\S/.test(el.parentElement.textContent.replace(el.textContent, ''));
            const area = hitArea(el);
            if (!inline && (area.width < 24 || area.height < 24) && overlaps(i)) out.push(`target under 24px and crowded: ${tag} (${Math.round(area.width)}×${Math.round(area.height)})`);
        }
        for (const img of document.querySelectorAll('img')) {
            if (visible(img) && img.complete && img.naturalWidth === 0) out.push(`broken image: ${img.getAttribute('src')}`);
            if (visible(img) && !img.hasAttribute('alt')) out.push(`image without alt: ${img.getAttribute('src')}`);
        }
        return out;
    });
}

/** WCAG 2.2 A/AA rules from axe-core: names, labels, contrast, alt text, ARIA. */
export async function axeProblems(page) {
    const { violations } = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa']).analyze();
    return violations.flatMap((v) => v.nodes.map((n) => `${v.id}: ${n.target.join(' ')}`.slice(0, 160)));
}

export async function shootPage(page, project, name) {
    const dir = path.join(OUT, project, name);
    fs.mkdirSync(path.join(dir, 'sections'), { recursive: true });
    fs.mkdirSync(path.join(dir, 'buttons'), { recursive: true });
    await page.evaluate(async () => { // let lazy content and scroll-in animations settle
        for (let y = 0; y < document.body.scrollHeight; y += 600) { window.scrollTo(0, y); await new Promise((r) => setTimeout(r, 60)); }
        window.scrollTo(0, 0);
    });
    await page.waitForTimeout(500);
    await page.screenshot({ path: path.join(dir, 'page.png'), fullPage: true });

    const sections = page.locator('header, main section, main > div > section, main article, footer');
    const n = Math.min(await sections.count(), 30);
    for (let i = 0; i < n; i++) {
        const s = sections.nth(i);
        if (!(await s.isVisible())) continue;
        await s.screenshot({ path: path.join(dir, 'sections', `${String(i + 1).padStart(2, '0')}.png`) }).catch(() => {});
    }

    const buttons = page.locator('button:visible, a[href]:visible, [role="button"]:visible');
    const b = Math.min(await buttons.count(), 80);
    for (let i = 0; i < b; i++) {
        const btn = buttons.nth(i);
        await btn.focus().catch(() => {});
        await btn.screenshot({ path: path.join(dir, 'buttons', `${String(i + 1).padStart(2, '0')}.png`), timeout: 2000 }).catch(() => {});
    }
}

function watch(page) {
    const errors = [];
    page.on('console', (m) => m.type() === 'error' && errors.push(m.text()));
    page.on('pageerror', (e) => errors.push(e.message));
    return errors;
}

for (const [name, url] of PUBLIC_PAGES) {
    test(`audit ${name}`, async ({ page }, info) => {
        const errors = watch(page);
        // Final state of every scroll-in animation, so full-page shots show every section (motion is checked in tests/Browser).
        await page.emulateMedia({ reducedMotion: 'reduce' });
        const res = await page.goto(url);
        expect(res.status()).toBe(200);
        await page.waitForLoadState('networkidle');
        await shootPage(page, info.project.name, name);
        expect(await layoutProblems(page), `${name} layout`).toEqual([]);
        expect(await axeProblems(page), `${name} accessibility`).toEqual([]);
        expect(errors, `${name} console`).toEqual([]);
    });
}

test.describe('admin', () => {
    test.skip(!process.env.ADMIN_EMAIL || !process.env.ADMIN_PASSWORD, 'Needs ADMIN_EMAIL and ADMIN_PASSWORD in the environment.');

    for (const [name, url] of ADMIN_PAGES) {
        test(`audit ${name}`, async ({ page }, info) => {
            test.skip(info.project.name === 'phone-390', 'The admin is built for desktop and iPad.');
            const errors = watch(page);
            await page.goto('/admin/login');
            await page.locator('input[type="email"]').fill(process.env.ADMIN_EMAIL);
            await page.locator('input[type="password"]').fill(process.env.ADMIN_PASSWORD);
            await page.locator('form button[type="submit"]').click();
            await page.waitForURL(/\/admin(?!\/login)/, { timeout: 15000 });
            const res = await page.goto(url);
            expect(res.status()).toBe(200);
            await page.waitForLoadState('networkidle');
            await shootPage(page, info.project.name, name);
            expect(await layoutProblems(page), `${name} layout`).toEqual([]);
            expect(await axeProblems(page), `${name} accessibility`).toEqual([]);
            expect(errors, `${name} console`).toEqual([]);
        });
    }
});
