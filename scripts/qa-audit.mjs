// QA audit in a real browser: page sweep at 1440 and 390 (console errors, broken images, overflow, axe),
// links, places and fees, Stripe test payments (success, decline, 3-D Secure), the full rental lifecycle,
// the airport self-service flow, Manage My Booking, emails and PDFs, admin pages per role, security probes.
//
//   node scripts/qa-audit.mjs   (server at APP_URL on the throwaway DB named DEMO_DB, seeded, Stripe TEST keys)
//
// Writes qa-screenshots/*.png (failures and evidence) and qa-screenshots/results.json. Changes no app code.
import { chromium } from 'playwright';
import AxeBuilder from '@axe-core/playwright';
import { execFileSync } from 'node:child_process';
import fs from 'node:fs';
import path from 'node:path';

const BASE = (process.env.APP_URL || 'http://127.0.0.1:8010').replace(/\/$/, '');
const DB = process.env.DEMO_DB || 'testing';
const OUT = path.resolve('qa-screenshots');
const ONLY = (process.env.QA_ONLY || '').split(',').filter(Boolean);
fs.mkdirSync(OUT, { recursive: true });
if (!String(process.env.STRIPE_KEY || '').startsWith('pk_test_')) { console.error('Needs Stripe TEST keys.'); process.exit(1); }

const results = { started: new Date().toISOString(), checks: [], pages: [], links: [], emails: [], pdfs: [], admin: [], security: [], perf: [] };
const pause = (ms) => new Promise((r) => setTimeout(r, ms));
const day = (n) => new Date(Date.now() + n * 864e5).toISOString().slice(0, 10);
const php = (code) => execFileSync('php', ['artisan', 'tinker', '--execute', code], {
    env: { ...process.env, DB_DATABASE: DB, CACHE_STORE: 'array', APP_URL: BASE }, encoding: 'utf8',
}).trim().split('\n').pop();
const slug = (s) => s.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '').slice(0, 70);

async function check(area, name, fn, page = null) {
    const t0 = Date.now();
    try {
        const detail = await fn();
        results.checks.push({ area, name, ok: true, detail: detail ?? null, ms: Date.now() - t0 });
        console.log(`  ✓ ${area} · ${name}${detail ? ' · ' + String(detail).slice(0, 140) : ''}`);
        return detail;
    } catch (e) {
        let shot = null;
        if (page) { shot = `fail-${slug(area + '-' + name)}.png`; await page.screenshot({ path: path.join(OUT, shot), fullPage: true }).catch(() => {}); }
        results.checks.push({ area, name, ok: false, error: e.message.split('\n')[0].slice(0, 400), shot, ms: Date.now() - t0 });
        console.log(`  ✗ ${area} · ${name} · ${e.message.split('\n')[0].slice(0, 200)}`);
        return null;
    }
}
const expect = (cond, msg) => { if (!cond) throw new Error(msg); };
const want = (s) => !ONLY.length || ONLY.includes(s);

function watch(page) {
    const log = { console: [], page: [], http: [] };
    page.on('console', (m) => { if (m.type() === 'error') log.console.push(m.text().slice(0, 300)); });
    page.on('pageerror', (e) => log.page.push(e.message.slice(0, 300)));
    page.on('response', (r) => { const u = r.url(); if (r.status() >= 400 && u.startsWith(BASE)) log.http.push(`${r.status()} ${u.replace(BASE, '')}`); });
    return log;
}

// ── Sample pictures (fictional) ───────────────────────────────────────────────────────────────────
async function photo(page, label) {
    const b64 = await page.evaluate((text) => {
        const c = Object.assign(document.createElement('canvas'), { width: 800, height: 500 });
        const g = c.getContext('2d'); g.fillStyle = '#cfe3f7'; g.fillRect(0, 0, 800, 500);
        g.fillStyle = '#123'; g.font = 'bold 34px sans-serif'; g.fillText(text, 40, 80); g.fillText('SAMPLE · NOT VALID', 40, 140);
        return c.toDataURL('image/jpeg', 0.9).split(',')[1];
    }, label);
    return { name: `${slug(label)}.jpg`, mimeType: 'image/jpeg', buffer: Buffer.from(b64, 'base64') };
}

// ── Booking helpers ───────────────────────────────────────────────────────────────────────────────
let seq = 0;
const person = () => { seq++; return { name: `Qa Tester${String.fromCharCode(64 + seq)} Reyes`, email: `qa.${Date.now()}.${seq}@example.com`, phone: `(555) 555-01${String(10 + seq).slice(-2)}` }; };

async function toPayment(page, { place = 'office', zip = null, start = null, days = 3, who = person(), extra = true } = {}) {
    const s = start ?? 30 + Math.floor(Math.random() * 250);
    await page.goto(`${BASE}/book?pickup=${day(s)}T10:00&return=${day(s + days)}T10:00&pickup_place=${place === 'custom' ? 'office' : place}&return_place=${place === 'custom' ? 'office' : place}`);
    await page.waitForLoadState('networkidle');
    if (place === 'custom') {
        await page.locator('select[wire\\:model\\.live="pickupPlace"]').first().selectOption('custom');
        await page.locator('input[wire\\:model\\.live\\.debounce\\.500ms="zip"]').first().fill(zip);
        await page.waitForTimeout(1000);
        // BUG-01 fix: a custom address also asks for the street address or hotel.
        await page.locator('input[wire\\:model\\.live\\.debounce\\.500ms="spot"]').first().fill('Example Beach Resort, 100 Example Blvd');
        await page.waitForTimeout(1500);
    }
    await page.locator('button[aria-label^="Select this car: "]').first().click();
    await page.getByText('Enhance your trip').waitFor();
    if (extra) { const add = page.locator('article button[aria-label^="Add "]:not([disabled])'); if (await add.count()) { await add.first().click(); await page.waitForTimeout(700); } }
    await page.click('aside button[wire\\:click="next"]');
    await page.getByText('Who is driving?').waitFor();
    await page.fill('#f-renter-name', who.name);
    await page.fill('#f-renter-dob', '1990-04-18');
    await page.fill('#f-renter-email', who.email);
    await page.fill('#f-renter-phone', who.phone);
    await page.fill('#f-renter-address', '100 Example St, Springfield, IL 62701');
    if (await page.locator('#f-renter-insurer').count()) { await page.fill('#f-renter-insurer', 'Example Mutual'); await page.fill('#f-renter-policy', 'EX-0000-4421'); }
    await page.fill('#f-license-number', 'D000-0000-0000');
    await page.selectOption('#f-license-state', { label: 'Illinois, USA' });
    await page.fill('#f-license-expires', '2035-04-18');
    for (const kind of ['license', 'insurance']) {
        const zone = page.locator(`[data-drop="${kind}"]`);
        await zone.locator('input[type="file"]').first().setInputFiles(await photo(page, `${kind} ${who.name}`));
        await zone.getByText(/Added ·/).waitFor({ timeout: 30000 });
    }
    await page.check('input[wire\\:model="consent"]');
    await page.waitForTimeout(300);
    await page.click('aside button[wire\\:click="next"]');
    await page.getByText('Check everything before you pay').waitFor();
    const review = await page.locator('main').innerText();
    for (const k of ['terms', 'card', 'same']) { const b = page.locator(`input[wire\\:model="agree.${k}"]`); if (await b.count()) await b.check(); }
    await page.waitForTimeout(300);
    await page.click('aside button[wire\\:click="pay"]');
    await page.getByText('Pay for your rental').waitFor();
    return { who, review };
}

async function fillCard(page, number) {
    const f = page.frameLocator('iframe[title*="Secure payment input frame"]');
    await f.locator('[name="number"]').waitFor({ timeout: 30000 });
    await f.locator('[name="number"]').fill(number);
    await f.locator('[name="expiry"]').fill('12 / 34');
    await f.locator('[name="cvc"]').fill('123');
    const zip = f.locator('[name="postalCode"]'); if (await zip.count()) await zip.fill('32550');
    await page.keyboard.press('Tab'); await page.waitForTimeout(700);
    await page.click('[data-pay]');
}
const numberFromUrl = (u) => (u.match(/DRC-\d+/) || [])[0];
const byEmail = (email) => php(`echo App\\Models\\Reservation::whereHas("customer", fn ($q) => $q->where("email","${email}"))->latest("id")->value("number");`);

// ── Run ───────────────────────────────────────────────────────────────────────────────────────────
const browser = await chromium.launch();
const ctxDesk = { viewport: { width: 1440, height: 900 } };
const ctxPhone = { viewport: { width: 390, height: 844 }, isMobile: true, hasTouch: true, deviceScaleFactor: 2 };

// Staff sessions made off camera, one per role (demo staff share ADMIN_PASSWORD, local only).
const sessions = {};
for (const [role, email] of [['owner', process.env.ADMIN_EMAIL], ['manager', 'manager@example.com'], ['counter', 'counter@example.com']]) {
    const c = await browser.newContext(ctxDesk); const p = await c.newPage();
    await p.goto(`${BASE}/admin/login`);
    await p.locator('input[type="email"]').fill(email || '');
    await p.locator('input[type="password"]').fill(process.env.ADMIN_PASSWORD || '');
    await p.locator('form button[type="submit"]').click();
    await p.waitForURL(/\/admin(?!\/login)/, { timeout: 20000 }).catch(() => {});
    sessions[role] = /\/admin(?!\/login)/.test(p.url()) ? await c.storageState() : null;
    await c.close();
}
results.sessions = Object.fromEntries(Object.entries(sessions).map(([k, v]) => [k, !!v]));
const admin = async (role = 'owner', vp = ctxDesk) => { const c = await browser.newContext({ ...vp, storageState: sessions[role] }); const p = await c.newPage(); p.setDefaultTimeout(30000); return { c, p, log: watch(p) }; };

// 1 · Public page sweep at 1440 and 390 ───────────────────────────────────────────────────────────
const PUBLIC = ['/', `/book?pickup=${day(40)}T10:00&return=${day(43)}T10:00&pickup_place=office&return_place=office`, '/delivery', '/how-it-works', '/faq', '/my-booking', '/legal/terms', '/legal/privacy', '/legal/cancellation'];
const hrefs = new Set();
if (want('sweep')) {
    console.log('Page sweep');
    for (const [label, vp] of [['1440', ctxDesk], ['390', ctxPhone]]) {
        const c = await browser.newContext(vp); const p = await c.newPage(); const log = watch(p);
        for (const url of PUBLIC) {
            log.console.length = 0; log.page.length = 0; log.http.length = 0;
            const t0 = Date.now();
            const res = await p.goto(BASE + url, { waitUntil: 'networkidle' }).catch((e) => ({ status: () => 0, e }));
            const loadMs = Date.now() - t0;
            await p.evaluate(async () => { for (let y = 0; y < document.body.scrollHeight; y += 600) { scrollTo(0, y); await new Promise((r) => setTimeout(r, 60)); } scrollTo(0, 0); });
            await p.waitForTimeout(600);
            const facts = await p.evaluate(() => ({
                title: document.title, h1: [...document.querySelectorAll('h1')].map((h) => h.innerText.trim()).slice(0, 3),
                desc: document.querySelector('meta[name="description"]')?.content ?? null, canonical: document.querySelector('link[rel="canonical"]')?.href ?? null,
                lang: document.documentElement.lang, overflow: document.documentElement.scrollWidth - innerWidth,
                wide: [...document.querySelectorAll('body *')].filter((el) => { const r = el.getBoundingClientRect(); return r.right > innerWidth + 2 && r.width > 0 && getComputedStyle(el).position !== 'fixed'; }).slice(0, 5).map((el) => el.tagName + '.' + String(el.className).slice(0, 60)),
                brokenImgs: [...document.images].filter((i) => i.complete && i.naturalWidth === 0 && i.getAttribute('src')).map((i) => i.getAttribute('src')),
                noAlt: [...document.images].filter((i) => !i.hasAttribute('alt')).length,
                links: [...document.querySelectorAll('a[href]')].map((a) => a.getAttribute('href')),
                contact: [...document.querySelectorAll('a[href^="tel:"],a[href^="sms:"],a[href*="wa.me"],a[href*="whatsapp"],a[href^="mailto:"]')].map((a) => a.getAttribute('href')),
                ldjson: document.querySelectorAll('script[type="application/ld+json"]').length,
                text: document.body.innerText,
            }));
            facts.links.forEach((h) => hrefs.add(h));
            let axe = [];
            try { const r = await new AxeBuilder({ page: p }).withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa']).analyze(); axe = r.violations.map((v) => ({ id: v.id, impact: v.impact, nodes: v.nodes.length, sample: v.nodes[0]?.target?.join(' ') })); } catch (e) { axe = [{ id: 'axe-error', impact: 'n/a', nodes: 0, sample: e.message.slice(0, 100) }]; }
            const perf = await p.evaluate(() => { const n = performance.getEntriesByType('navigation')[0]; const res = performance.getEntriesByType('resource'); return { domContentLoaded: Math.round(n?.domContentLoadedEventEnd ?? 0), load: Math.round(n?.loadEventEnd ?? 0), transferKB: Math.round((res.reduce((s, r) => s + (r.transferSize || 0), 0) + (n?.transferSize || 0)) / 1024), requests: res.length + 1 }; });
            const leftovers = ['Coastal Ride', 'Emerald Coast Rent', 'Emerald Coast Rentals', 'Lorem', 'TODO', 'undefined', 'NaN'].filter((w) => facts.text.includes(w));
            const row = { width: label, url, status: res.status(), loadMs, ...facts, text: undefined, links: undefined, axe, console: [...log.console], pageErrors: [...log.page], http: [...log.http], leftovers, perf };
            results.pages.push(row);
            const issues = row.console.length + row.pageErrors.length + row.http.length + row.brokenImgs.length + (row.overflow > 1 ? 1 : 0) + axe.filter((v) => ['serious', 'critical'].includes(v.impact)).length + leftovers.length;
            if (issues) await p.screenshot({ path: path.join(OUT, `page-${label}-${slug(url.split('?')[0]) || 'home'}.png`), fullPage: true });
            console.log(`  ${label} ${url.split('?')[0]} → ${row.status} · ${loadMs} ms · console ${row.console.length} · js ${row.pageErrors.length} · http ${row.http.length} · img ${row.brokenImgs.length} · overflow ${row.overflow} · axe ${axe.map((v) => v.id + ':' + v.impact).join(',') || 'clean'} ${leftovers.length ? '· LEFTOVER ' + leftovers : ''}`);
        }
        await c.close();
    }

    console.log('Links');
    const ctx = await browser.newContext(); const req = ctx.request;
    for (const h of [...hrefs]) {
        if (!h || h.startsWith('#') || /^(tel|sms|mailto|javascript):/.test(h)) continue;
        const url = h.startsWith('http') ? h : BASE + (h.startsWith('/') ? h : '/' + h);
        if (!url.startsWith(BASE)) { results.links.push({ url, status: 'external (not fetched)' }); continue; }
        const r = await req.get(url, { maxRedirects: 3 }).catch(() => null);
        results.links.push({ url: url.replace(BASE, ''), status: r ? r.status() : 'error' });
    }
    const bad = results.links.filter((l) => typeof l.status === 'number' && l.status >= 400);
    console.log(`  ${results.links.length} links, ${bad.length} broken ${bad.map((b) => b.url + ' ' + b.status).join(', ')}`);
    await check('Links', 'no broken internal links', () => { expect(!bad.length, bad.map((b) => `${b.url} → ${b.status}`).join('; ')); return `${results.links.length} checked`; });
    await ctx.close();
}

// 2 · Places and fees ───────────────────────────────────────────────────────────────────────────
if (want('places')) {
    console.log('Places and fees');
    const c = await browser.newContext(ctxDesk); const p = await c.newPage();
    for (const [place, zip, expectText] of [['office', null, /Free|\$0\.00/], ['vps', null, /\$\d/], ['ecp', null, /\$\d/], ['dts', null, /\$\d/], ['custom', '32541', /\$\d/], ['custom', '32501', /call|quote|outside|office/i], ['custom', '30301', /Florida|outside|only/i]]) {
        await check('Places', `${place}${zip ? ' ' + zip : ''} shows its fee or message`, async () => {
            const s = 60 + Math.floor(Math.random() * 200);
            await p.goto(`${BASE}/book?pickup=${day(s)}T10:00&return=${day(s + 3)}T10:00&pickup_place=${place === 'custom' ? 'office' : place}&return_place=${place === 'custom' ? 'office' : place}`);
            await p.waitForLoadState('networkidle');
            if (place === 'custom') {
                await p.locator('select[wire\\:model\\.live="pickupPlace"]').first().selectOption('custom');
                await p.waitForTimeout(800);
                await p.locator('input[wire\\:model\\.live\\.debounce\\.500ms="zip"]').first().fill(zip);
                await p.waitForTimeout(1000);
                const spot = p.locator('input[wire\\:model\\.live\\.debounce\\.500ms="spot"]');
                if (await spot.count()) await spot.first().fill('Example Beach Resort, 100 Example Blvd');
                await p.waitForTimeout(2000);
            }
            const sel = p.locator('button[aria-label^="Select this car: "]');
            let summary;
            if (await sel.count()) {
                await sel.first().click();
                await p.getByText('Enhance your trip').waitFor({ timeout: 15000 }).catch(() => {});
                summary = await p.locator('aside').first().innerText();
            } else summary = await p.locator('main').innerText();
            const lines = summary.split('\n').filter((l) => /pickup|return|deliver|collect|airport|zone|office|fee|call|florida|outside/i.test(l)).slice(0, 8).join(' | ');
            await p.screenshot({ path: path.join(OUT, `evidence-place-${place}${zip ? '-' + zip : ''}.png`) });
            expect(expectText.test(summary), `expected ${expectText} in: ${lines}`);
            return lines;
        }, p);
    }
    await c.close();
}

// 3 · Stripe: decline, 3-D Secure, success (desktop) ─────────────────────────────────────────────
const S = {};
if (want('stripe')) {
    console.log('Stripe test payments');
    {
        const c = await browser.newContext(ctxDesk); const p = await c.newPage(); const log = watch(p);
        await check('Stripe', 'declined card (4000 0000 0000 0002) keeps renter on payment with a message', async () => {
            await toPayment(p);
            await fillCard(p, '4000000000000002');
            await p.getByText(/not charged|declined/i).first().waitFor({ timeout: 30000 });
            expect(/\/book/.test(p.url()), 'left the payment page');
            return (await p.getByText(/not charged|declined/i).first().innerText()).slice(0, 120);
        }, p);
        await c.close();
    }
    {
        const c = await browser.newContext(ctxDesk); const p = await c.newPage(); const log = watch(p);
        await check('Stripe', '3-D Secure card (4000 0027 6000 3184) completes the challenge and confirms', async () => {
            const { who } = await toPayment(p);
            await fillCard(p, '4000002760003184');
            const challenge = p.frameLocator('iframe[name^="__privateStripeFrame"][src*="three-ds"], iframe[src*="authorize"], iframe[name*="challenge"]').first();
            let done = false;
            for (let i = 0; i < 30 && !done; i++) {
                for (const f of p.frames()) {
                    const btn = f.locator('#test-source-authorize-3ds, button:has-text("Complete"), button:has-text("COMPLETE")');
                    if (await btn.count().catch(() => 0)) { await btn.first().click().catch(() => {}); done = true; break; }
                }
                if (!done) await p.waitForTimeout(1000);
            }
            expect(done, 'no 3-D Secure challenge appeared');
            await p.waitForURL(/\/booking\/DRC-\d+\/(confirmed|agreement)/, { timeout: 60000 });
            S.threeDs = { number: numberFromUrl(p.url()), who };
            return S.threeDs.number;
        }, p);
        await c.close();
    }
    {
        const c = await browser.newContext(ctxDesk); const p = await c.newPage(); const log = watch(p);
        await check('Stripe', 'success card (4242) confirms server-side; confirmation page + .ics', async () => {
            const { who, review } = await toPayment(p);
            await fillCard(p, '4242424242424242');
            await p.waitForURL(/\/booking\/DRC-\d+\/(confirmed|agreement)/, { timeout: 60000 });
            S.office = { number: numberFromUrl(p.url()), who, agreementUrl: p.url().includes('/agreement') ? p.url() : null };
            const status = php(`echo App\\Models\\Reservation::firstWhere("number","${S.office.number}")->status->value;`);
            expect(status === 'confirmed', `status ${status}`);
            const confirmed = php(`echo App\\Http\\Controllers\\Payments\\BookingController::confirmationUrl(App\\Models\\Reservation::firstWhere("number","${S.office.number}"));`);
            await p.goto(confirmed); await p.waitForLoadState('networkidle');
            const text = await p.locator('main').innerText();
            expect(/DRC-\d+/.test(text), 'no booking number on confirmation');
            const ics = p.locator('a[href*="calendar.ics"]');
            expect(await ics.count(), 'no add-to-calendar link');
            const r = await p.request.get(await ics.first().getAttribute('href'));
            expect(r.status() === 200 && (await r.text()).includes('BEGIN:VCALENDAR'), '.ics did not download');
            S.office.review = review;
            return `${S.office.number} · status confirmed · console errors ${log.console.length + log.page.length}`;
        }, p);
        await c.close();
    }
}
if (!S.office && ONLY.length) { const n = php('echo App\\Models\\Reservation::where("source","web")->latest("id")->value("number");'); S.office = { number: n }; }

// 4 · Office lifecycle: approval → sign → deposit → pickup → return → release ──────────────────────
async function approve(number) {
    const { c, p, log } = await admin();
    const id = php(`echo App\\Models\\Reservation::firstWhere("number","${number}")->drivers()->first()?->id;`);
    await p.goto(`${BASE}/admin/driver-approval?driver=${id}`); await p.waitForLoadState('networkidle');
    const insEnd = p.locator('input[wire\\:model="insuranceExpires"]');
    if (await insEnd.count()) { await insEnd.fill('2027-12-31'); await p.getByRole('button', { name: 'Save date' }).click(); await p.waitForTimeout(800); }
    const boxes = p.locator('input[wire\\:model^="checks."]');
    for (let i = 0; i < await boxes.count(); i++) await boxes.nth(i).check();
    await p.getByRole('button', { name: /Approve driver/ }).click();
    await p.waitForTimeout(2000);
    const st = php(`echo App\\Models\\Driver::find(${id})->status->value;`);
    await c.close();
    return { st, errs: log.console.length + log.page.length };
}
async function signOnline(number) {
    const c = await browser.newContext(ctxDesk); const p = await c.newPage(); const log = watch(p);
    const url = php(`echo App\\Http\\Controllers\\Payments\\BookingController::agreementUrl(App\\Models\\Reservation::firstWhere("number","${number}"));`);
    await p.goto(url); await p.waitForLoadState('networkidle');
    const left = p.locator('button[aria-label^="Initial: "]');
    for (let n = await left.count(); n > 0; n--) { await left.first().click(); await p.waitForFunction((k) => document.querySelectorAll('button[aria-label^="Initial: "]').length < k, n); }
    const cv = p.locator('canvas').first(); await cv.scrollIntoViewIfNeeded(); const b = await cv.boundingBox();
    await p.mouse.move(b.x + 40, b.y + 100); await p.mouse.down(); for (let i = 1; i < 40; i++) await p.mouse.move(b.x + 40 + i * 9, b.y + 100 - Math.sin(i / 3) * 40); await p.mouse.up();
    await p.getByText('I agree to sign electronically').click();
    await p.getByRole('button', { name: 'Sign and finish' }).click();
    await p.waitForTimeout(3000);
    const st = php(`echo App\\Models\\Reservation::firstWhere("number","${number}")->agreements()->latest("id")->first()?->status->value;`);
    await c.close();
    return { st, errs: log.console.length + log.page.length };
}
async function inspection(p, kind, number, { miles, damage = false } = {}) {
    await p.goto(`${BASE}/admin/reservations/${number}`); await p.waitForLoadState('networkidle');
    await p.getByRole('button', { name: kind === 'pickup' ? 'Start pickup' : 'Start return' }).first().click();
    await p.waitForURL(/\/admin\/inspections\/\d+/); await p.waitForLoadState('networkidle');
    const car = p.locator("button[wire\\:click^=\"$set('vehicleId'\"]:not([disabled])");
    if (kind === 'pickup') await car.first().click();
    await p.locator('input[wire\\:model="odometer"]').fill(String(miles));
    await p.locator("button[wire\\:click=\"$set('fuel', 'F')\"]").click();
    const pic = await photo(p, `dashboard ${miles}`);
    await p.locator('input[wire\\:model="dashboardPhoto"]').setInputFiles(pic);
    await p.locator('img[alt="New dashboard photo"]').waitFor({ timeout: 30000 });
    await p.locator('button[wire\\:click="saveCarAndMiles"]').click();
    await p.getByText('Is everything working?').waitFor();
    await p.locator('button[wire\\:click="allGood"]').click(); await p.waitForTimeout(600);
    const q = p.locator('button[wire\\:click="saveQuickCheck"]'); if (await q.isVisible().catch(() => false)) await q.click();
    await p.locator('button[wire\\:click="saveDamage"]').waitFor();
    if (damage) {
        await p.locator('[aria-label^="Mark damage on the front"]').click();
        await p.getByRole('button', { name: 'Scratch' }).click();
        await p.locator('[placeholder="Left rear bumper"]').fill('Front bumper');
        const cost = p.locator('input[placeholder*="$"]').filter({ visible: true }); if (await cost.count()) await cost.first().fill('80');
        await p.getByRole('button', { name: 'Mark damage', exact: true }).click(); await p.waitForTimeout(1200);
    }
    await p.locator('button[wire\\:click="saveDamage"]').click();
    await p.locator('button[wire\\:click="saveCondition"]').click();
    await p.getByText('Check with the renter').waitFor();
    const cv = p.locator('canvas').first(); const b = await cv.boundingBox();
    await p.mouse.move(b.x + 30, b.y + 60); await p.mouse.down(); for (let i = 1; i < 30; i++) await p.mouse.move(b.x + 30 + i * 8, b.y + 60 - Math.sin(i / 3) * 25); await p.mouse.up();
    await p.getByRole('button', { name: 'Finish inspection' }).click();
    await p.waitForTimeout(2500);
    return php(`echo App\\Models\\Inspection::whereHas("reservation", fn ($q) => $q->where("number","${number}"))->where("kind","${kind}")->latest("id")->first()?->status->value;`);
}
async function placeDeposit(p, number) {
    await p.goto(`${BASE}/admin/payments`); await p.waitForLoadState('networkidle');
    const btn = p.locator('li').filter({ hasText: number }).getByRole('button', { name: 'Place deposit' });
    expect(await btn.count(), `no "Place deposit" for ${number}`);
    await btn.click(); await p.waitForTimeout(6000);
    return php(`echo App\\Models\\Reservation::firstWhere("number","${number}")->deposits()->latest("id")->first()?->status->value;`);
}

if (want('lifecycle') && S.office?.number) {
    console.log(`Office lifecycle ${S.office.number}`);
    const N = S.office.number;
    await check('Drivers', 'staff approve the uploaded license', async () => { const r = await approve(N); expect(r.st === 'approved', `driver ${r.st}`); return `approved · console errors ${r.errs}`; });
    await check('Agreement', 'renter signs online (initials + signature + consent)', async () => { const r = await signOnline(N); expect(r.st === 'signed', `agreement ${r.st}`); return `signed · console errors ${r.errs}`; });
    php(`App\\Models\\Reservation::firstWhere("number","${N}")->update(["pickup_at" => now()->addMinutes(20), "return_at" => now()->addDays(3)]); echo 1;`);
    const { c, p, log } = await admin();
    await check('Deposits', 'deposit hold placed on the saved card', async () => { const st = await placeDeposit(p, N); expect(st === 'held', `deposit ${st}`); return st; }, p);
    await check('Inspections', 'pickup inspection (5 steps) completes', async () => { const st = await inspection(p, 'pickup', N, { miles: 12480 }); expect(st === 'completed', `inspection ${st}`); return st; }, p);
    php(`App\\Models\\Reservation::firstWhere("number","${N}")->update(["return_at" => now()->addMinutes(10)]); echo 1;`);
    await check('Inspections', 'return inspection (no damage) completes', async () => { const st = await inspection(p, 'return', N, { miles: 12700 }); expect(st === 'completed', `inspection ${st}`); return st; }, p);
    await check('Deposits', 'deposit released after the return inspection', async () => {
        await p.goto(`${BASE}/admin/payments`); await p.waitForLoadState('networkidle');
        const row = p.locator('tr').filter({ hasText: N });
        const rel = row.getByRole('button', { name: 'Release', exact: true });
        if (await rel.count()) { p.once('dialog', (d) => d.accept()); await rel.click(); await p.waitForTimeout(1500); const ok = p.getByRole('button', { name: /^(Confirm|Release|Yes)/ }).filter({ visible: true }); if (await ok.count()) await ok.first().click(); await p.waitForTimeout(5000); }
        const st = php(`echo App\\Models\\Reservation::firstWhere("number","${N}")->deposits()->latest("id")->first()?->status->value;`);
        expect(st === 'released', `deposit ${st}`);
        return st;
    }, p);
    results.lifecycleConsole = [...log.console, ...log.page];
    await c.close();
}

// 5 · Refund: cancel the 3-D Secure booking from Manage My Booking ─────────────────────────────
async function manage(number, to = 'dashboard', vp = ctxDesk) {
    const link = php(`echo app(App\\Domain\\Manage\\ManageAccess::class)->link(App\\Models\\Reservation::firstWhere("number","${number}"), 60, "${to}");`);
    const c = await browser.newContext(vp); const p = await c.newPage(); const log = watch(p);
    await p.goto(link); await p.waitForLoadState('networkidle');
    return { c, p, log };
}
if (want('manage') && S.threeDs?.number) {
    console.log(`Manage My Booking ${S.threeDs.number}`);
    const N = S.threeDs.number;
    for (const [w, vp] of [['1440', ctxDesk], ['390', ctxPhone]]) {
        const { c, p, log } = await manage(N, 'dashboard', vp);
        await check('Manage', `dashboard at ${w}: trip, drivers, payments, deposit, documents`, async () => {
            const t = await p.locator('main').innerText();
            for (const s of ['Trip', 'Drivers', 'Payments', 'Security deposit', 'Documents']) expect(t.includes(s), `missing "${s}"`);
            const over = await p.evaluate(() => document.documentElement.scrollWidth - innerWidth);
            expect(over <= 1, `horizontal overflow ${over}px`);
            expect(!log.console.length && !log.page.length, `console: ${[...log.console, ...log.page].join(' | ')}`);
            return 'ok';
        }, p);
        await c.close();
    }
    {
        const { c, p, log } = await manage(N, 'dates');
        await check('Manage', 'change dates: re-prices and saves (pay or refund the difference)', async () => {
            const inputs = p.locator('input[type="datetime-local"], input[type="date"]');
            expect(await inputs.count(), 'no date inputs');
            const ret = inputs.last(); const v = await ret.inputValue();
            const later = v.replace(/(\d{4}-\d{2}-)(\d{2})/, (m, a, d) => a + String(Math.min(28, Number(d) + 1)).padStart(2, '0'));
            await ret.fill(later); await p.waitForTimeout(2500);
            const t = await p.locator('main').innerText();
            await p.screenshot({ path: path.join(OUT, 'evidence-manage-change-dates.png'), fullPage: true });
            expect(/\$\d/.test(t), 'no price shown for the change');
            return t.split('\n').filter((l) => /\$|difference|pay|refund|extra/i.test(l)).slice(0, 4).join(' | ');
        }, p);
        await c.close();
    }
    {
        const { c, p, log } = await manage(N, 'cancel');
        await check('Manage', 'cancel shows the refund from policy, then refunds through Stripe', async () => {
            const t = await p.locator('main').innerText();
            const line = t.split('\n').filter((l) => /refund|\$/i.test(l)).slice(0, 3).join(' | ');
            const confirm = p.getByRole('button', { name: /Cancel (my )?booking|Yes, cancel/ }).last();
            expect(await confirm.count(), 'no cancel button');
            const reason = p.locator('textarea, select').first(); if (await reason.count()) { const tag = await reason.evaluate((e) => e.tagName); if (tag === 'SELECT') await reason.selectOption({ index: 1 }).catch(() => {}); else await reason.fill('Plans changed (QA)'); }
            const tick = p.locator('input[type="checkbox"]'); for (let i = 0; i < await tick.count(); i++) await tick.nth(i).check().catch(() => {});
            p.once('dialog', (d) => d.accept()); // wire:confirm opens a browser confirm
            await confirm.click(); await p.waitForTimeout(6000);
            const st = php(`$r = App\\Models\\Reservation::firstWhere("number","${N}"); echo $r->status->value." refunds:".$r->refunds()->count()." ".($r->refunds()->latest("id")->first()?->status?->value ?? "");`);
            await p.screenshot({ path: path.join(OUT, 'evidence-manage-cancelled.png'), fullPage: true });
            expect(st.startsWith('cancelled'), `after cancel: ${st}`);
            return `${line} → ${st}`;
        }, p);
        await c.close();
    }
}

// 6 · Airport self-service (VPS) ───────────────────────────────────────────────────────────────────
const sentKinds = (n) => php(`echo App\\Models\\EmailLog::whereHas("reservation", fn ($q) => $q->where("number","${n}"))->pluck("kind")->map(fn ($k) => $k instanceof BackedEnum ? $k->value : $k)->implode(",");`);
if (want('airport')) {
    console.log('Airport self-service (VPS)');
    const c = await browser.newContext(ctxDesk); const p = await c.newPage();
    let N = null;
    await check('Airport', 'book and pay a VPS pickup', async () => {
        const { who } = await toPayment(p, { place: 'vps', start: 5 + Math.floor(Math.random() * 20) });
        await fillCard(p, '4242424242424242');
        await p.waitForURL(/\/booking\/DRC-\d+\/(confirmed|agreement)/, { timeout: 60000 });
        N = numberFromUrl(p.url()); S.airport = { number: N, who };
        return N;
    }, p);
    await c.close();
    if (N) {
        await check('Airport', 'no "Good to go" after payment only', async () => { const k = sentKinds(N); expect(!k.includes('c13'), `sent: ${k}`); return k; });
        await approve(N);
        await check('Airport', 'no "Good to go" after license approved (agreement unsigned)', async () => { const k = sentKinds(N); expect(!k.includes('c13'), `sent: ${k}`); return k; });
        await signOnline(N);
        await check('Airport', 'staff get "Ready to deliver" once approved + signed + paid', async () => { const k = sentKinds(N); expect(k.includes('s06'), `sent: ${k}`); return k; });
        await check('Airport', 'still no "Good to go" until staff record the spot', async () => { const k = sentKinds(N); expect(!k.includes('c13'), `sent: ${k}`); return 'not sent yet'; });
        const { c: ac, p: ap } = await admin();
        await check('Airport', 'staff record parking + keys on the Delivery tab → "Good to go" sent with lot/row/spot, make, color, plate, keys, code, contact', async () => {
            await ap.goto(`${BASE}/admin/reservations/${N}`); await ap.waitForLoadState('networkidle');
            await ap.getByRole('button', { name: 'Delivery', exact: true }).click(); await ap.waitForTimeout(800);
            // A car must be assigned first (staff do it from the Vehicle tab or the calendar): assign a free unit of the booked class.
            php(`$r = App\\Models\\Reservation::firstWhere("number","${N}"); if (! $r->vehicle_id) { $v = App\\Models\\Vehicle::where("vehicle_class_id", $r->vehicle_class_id)->get()->first(fn ($v) => ! App\\Models\\Reservation::where("vehicle_id", $v->id)->where("id", "!=", $r->id)->whereIn("status", ["confirmed","checked_out"])->where("pickup_at", "<", $r->return_at)->where("return_at", ">", $r->pickup_at)->exists()); app(App\\Domain\\Fleet\\UnitAssignment::class)->assign($r, $v, App\\Models\\User::first()); } echo "ok";`);
            await ap.reload(); await ap.waitForLoadState('networkidle');
            await ap.getByRole('button', { name: 'Delivery', exact: true }).click(); await ap.waitForTimeout(800);
            const f = (k) => ap.locator(`[wire\\:model="handoff.${k}"]`);
            expect(await f('parking').count(), 'no handoff form on the Delivery tab (car not assigned yet?)');
            await f('parking').fill('Short-term lot · row C, spot 14'); await f('color').fill('Silver');
            await f('key_spot').fill('Lockbox on the driver-side rear wheel'); await f('key_code').fill('4826');
            await ap.locator('form[wire\\:submit="recordHandoff"] button[type="submit"]').click(); await ap.waitForTimeout(4000);
            const k = sentKinds(N);
            expect(k.includes('c13'), `sent: ${k}`);
            const html = php(`echo base64_encode(App\\Models\\EmailLog::whereHas("reservation", fn ($q) => $q->where("number","${N}"))->where("kind","c13")->latest("id")->value("html"));`);
            const body = Buffer.from(html, 'base64').toString('utf8').replace(/<[^>]+>/g, ' ').replace(/\s+/g, ' ');
            const need = { lot: /row C, spot 14/, color: /Silver/, keys: /Lockbox/, code: /4826/, plate: /FL [A-Z0-9]+|plate/i, contact: /\(850\)|629-9209|info@/ };
            const miss = Object.entries(need).filter(([, r]) => !r.test(body)).map(([k]) => k);
            fs.writeFileSync(path.join(OUT, 'evidence-good-to-go.html'), Buffer.from(html, 'base64'));
            expect(!miss.length, `Good to go email lacks: ${miss.join(', ')}`);
            return 'all parts present';
        }, ap);
        await ac.close();
        await check('Airport', 'drop-off instructions email the day before return', async () => {
            php(`App\\Models\\Reservation::firstWhere("number","${N}")->update(["pickup_at" => now()->subDay(), "return_at" => now()->addHours(20), "status" => "checked_out"]); echo 1;`);
            execFileSync('php', ['artisan', 'emails:reminders'], { env: { ...process.env, DB_DATABASE: DB, CACHE_STORE: 'array', APP_URL: BASE, QUEUE_CONNECTION: 'sync' } });
            const k = sentKinds(N); expect(k.includes('c14'), `sent: ${k}`); return k;
        });
        const { c: mc, p: mp } = await manage(N);
        await check('Airport', '"Car dropped off" in Manage My Booking', async () => {
            const btn = mp.getByRole('button', { name: /Car dropped off/ });
            expect(await btn.count(), 'no "Car dropped off" button');
            await btn.click(); await mp.waitForTimeout(2500);
            const t = await mp.locator('main').innerText();
            await mp.screenshot({ path: path.join(OUT, 'evidence-airport-dropped-off.png'), fullPage: true });
            return t.split('\n').find((l) => /Thank you|dropped/i.test(l)) || 'clicked';
        }, mp);
        await mc.close();
    }
}

// 7 · Emails and PDFs: content and branding ─────────────────────────────────────────────────────
if (want('docs')) {
    console.log('Emails and PDFs');
    const dump = php(`echo base64_encode(json_encode(App\\Models\\EmailLog::latest("id")->take(400)->get()->map(fn ($l) => ["id" => $l->id, "kind" => $l->kind instanceof BackedEnum ? $l->kind->value : $l->kind, "subject" => $l->subject, "html" => (string) $l->html, "text" => (string) ($l->text ?? "")])));`);
    const logs = JSON.parse(Buffer.from(dump, 'base64').toString('utf8'));
    const seen = new Map();
    for (const l of logs) if (!seen.has(l.kind)) seen.set(l.kind, l);
    for (const [kind, l] of [...seen.entries()].sort()) {
        const plain = l.html.replace(/<style[\s\S]*?<\/style>/g, ' ').replace(/<[^>]+>/g, ' ').replace(/&[a-z#0-9]+;/g, ' ').replace(/\s+/g, ' ');
        const problems = [];
        if (!/Destin Rent A Car/i.test(plain)) problems.push('no "Destin Rent A Car"');
        if (/Emerald Coast Rent|Coastal Ride/i.test(plain)) problems.push('old business name');
        if (/license\.(jpe?g|png|webp)|\/admin\/licenses\//i.test(l.html)) problems.push('license image reference');
        if (/\b\d{13,16}\b/.test(plain)) problems.push('long card-like number');
        if (/<img[^>]+(1x1|pixel|track)/i.test(l.html)) problems.push('tracking pixel');
        if (!/DRC-\d+/.test(plain) && !/^s0/.test(kind)) problems.push('no DRC- number');
        results.emails.push({ kind, subject: l.subject, problems, width600: /600/.test(l.html) });
        fs.writeFileSync(path.join(OUT, `email-${kind}.html`), l.html);
    }
    const all = ['c01', 'c02', 'c03', 'c04', 'c05', 'c06', 'c07', 'c08', 'c09', 'c10', 'c11', 'c12', 'c13', 'c14', 's01', 's02', 's03', 's04', 's05', 's06'];
    results.emailsNotSeen = all.filter((k) => !seen.has(k));
    console.log(`  emails rendered: ${[...seen.keys()].sort().join(',')} · not produced in this run: ${results.emailsNotSeen.join(',')}`);
    for (const e of results.emails) await check('Emails', `${e.kind} ${e.subject}`, () => { expect(!e.problems.length, e.problems.join('; ')); return 'branding ok'; });

    const N = S.office?.number || php('echo App\\Models\\Reservation::where("status","returned")->latest("id")->value("number");');
    const kinds = ['confirmation', 'invoice', 'agreement', 'inspection', 'deposit_hold', 'additional_charges', 'deposit_release', 'refund'];
    for (const k of kinds) {
        await check('PDF', `${k} renders with branding`, () => {
            const out = php(`$r = App\\Models\\Reservation::where("number","${N}")->first() ?? App\\Models\\Reservation::latest("id")->first(); $d = app(App\\Domain\\Documents\\Documents::class); try { $h = $d->html(App\\Domain\\Documents\\DocumentKind::from("${k}"), $r); $p = $d->pdf(App\\Domain\\Documents\\DocumentKind::from("${k}"), $r); echo base64_encode(json_encode(["html" => $h, "pdf" => strlen($p), "head" => substr($p, 0, 5)])); } catch (Throwable $e) { echo base64_encode(json_encode(["error" => get_class($e).": ".$e->getMessage()])); }`);
            const j = JSON.parse(Buffer.from(out, 'base64').toString('utf8'));
            expect(!j.error, j.error);
            const plain = j.html.replace(/<style[\s\S]*?<\/style>/g, ' ').replace(/<[^>]+>/g, ' ').replace(/\s+/g, ' ');
            const problems = [];
            if (j.head !== '%PDF-') problems.push('not a PDF');
            if (!/Destin Rent A Car/i.test(plain)) problems.push('no "Destin Rent A Car"');
            if (/Emerald Coast Rent|Coastal Ride/i.test(plain)) problems.push('old business name');
            if (!/(DRC|RA|INV|DEP|REF|ADC|INS)-?[\dA-Z-]+/.test(plain)) problems.push('no document number');
            if (/\/admin\/licenses\/|data:image\/webp/i.test(j.html) && k !== 'inspection') problems.push('license image in PDF');
            fs.writeFileSync(path.join(OUT, `pdf-${k}.html`), j.html);
            results.pdfs.push({ kind: k, bytes: j.pdf, problems });
            expect(!problems.length, problems.join('; '));
            return `${Math.round(j.pdf / 1024)} KB`;
        });
    }
}

// 8 · Admin pages per role, and customers kept out ─────────────────────────────────────────────
if (want('admin')) {
    console.log('Admin pages per role');
    const PAGES = ['/admin', '/admin/counter', '/admin/reservations', '/admin/new-booking', '/admin/calendar', '/admin/inspections', '/admin/agreements', '/admin/documents', '/admin/vehicles', '/admin/vehicle-classes', '/admin/customers', '/admin/driver-approval', '/admin/addons', '/admin/payments', '/admin/reports', '/admin/vehicle-performance', '/admin/settings/business-details', '/admin/settings/business-rules', '/admin/settings/business-hours', '/admin/settings/rental-terms', '/admin/settings/locations', '/admin/settings/delivery-zones', '/admin/settings/staff'];
    for (const role of ['owner', 'manager', 'counter']) {
        if (!sessions[role]) { results.admin.push({ role, error: 'login failed' }); continue; }
        for (const [w, vp] of [['1440', ctxDesk], ['1180', { viewport: { width: 1180, height: 820 }, hasTouch: true }]]) {
            if (w === '1180' && role !== 'counter') continue;
            const { c, p, log } = await admin(role, vp);
            for (const u of PAGES) {
                log.console.length = 0; log.page.length = 0; log.http.length = 0;
                const r = await p.goto(BASE + u, { waitUntil: 'networkidle' }).catch(() => null);
                const status = r ? r.status() : 0;
                const over = await p.evaluate(() => document.documentElement.scrollWidth - innerWidth).catch(() => 0);
                let axe = [];
                if (status === 200 && role === 'owner') { try { const a = await new AxeBuilder({ page: p }).withTags(['wcag2a', 'wcag2aa', 'wcag21aa']).analyze(); axe = a.violations.filter((v) => ['serious', 'critical'].includes(v.impact)).map((v) => `${v.id}(${v.nodes.length})`); } catch { /* ignore */ } }
                const row = { role, width: w, url: u, status, console: [...log.console, ...log.page].slice(0, 3), overflow: over, axe };
                results.admin.push(row);
                if (status >= 500 || row.console.length || over > 1) await p.screenshot({ path: path.join(OUT, `admin-${role}-${w}-${slug(u)}.png`), fullPage: true });
            }
            await c.close();
        }
        console.log(`  ${role}: ${results.admin.filter((a) => a.role === role).map((a) => `${a.url.replace('/admin', '') || '/'}=${a.status}${a.console?.length ? '!' : ''}`).join(' ')}`);
    }
    const c = await browser.newContext(ctxDesk); const p = await c.newPage();
    await check('Security', 'a visitor or renter cannot open the admin', async () => {
        const N = S.office?.number;
        if (N) { const link = php(`echo app(App\\Domain\\Manage\\ManageAccess::class)->link(App\\Models\\Reservation::firstWhere("number","${N}"), 60);`); await p.goto(link); }
        const bad = [];
        for (const u of ['/admin', '/admin/reservations', '/admin/payments', '/admin/reports/bookings.csv', '/admin/customers/1/export', '/admin/emails/1', '/admin/documents/1']) {
            const r = await p.goto(BASE + u); const final = p.url();
            if (!/\/admin\/login/.test(final) && r.status() < 400) bad.push(`${u} → ${r.status()} ${final.replace(BASE, '')}`);
        }
        expect(!bad.length, bad.join('; '));
        return 'all redirect to login or refuse';
    }, p);
    await c.close();
}

// 9 · Security probes ───────────────────────────────────────────────────────────────────────────
if (want('security')) {
    console.log('Security probes');
    const ctx = await browser.newContext(); const r = ctx.request;
    const probe = async (name, fn) => check('Security', name, fn);
    await probe('security headers on /', async () => {
        const res = await r.get(BASE + '/'); const h = res.headers();
        const want = ['content-security-policy', 'x-frame-options', 'x-content-type-options', 'referrer-policy'];
        const missing = want.filter((k) => !h[k]);
        results.security.push({ headers: Object.fromEntries(want.concat(['strict-transport-security', 'permissions-policy']).map((k) => [k, h[k] ?? null])) });
        expect(!missing.length, `missing: ${missing.join(', ')}`);
        return `CSP ${String(h['content-security-policy']).slice(0, 90)}… · HSTS ${h['strict-transport-security'] ? 'yes' : 'not on http (expected only over https)'}`;
    });
    await probe('Stripe webhook rejects a missing/invalid signature', async () => {
        const a = await r.post(BASE + '/stripe/webhook', { data: '{"id":"evt_qa","type":"payment_intent.succeeded"}', headers: { 'content-type': 'application/json' } });
        const b = await r.post(BASE + '/stripe/webhook', { data: '{"id":"evt_qa"}', headers: { 'content-type': 'application/json', 'stripe-signature': 't=1,v1=deadbeef' } });
        expect(a.status() >= 400 && b.status() >= 400, `got ${a.status()} / ${b.status()}`);
        return `${a.status()} / ${b.status()}`;
    });
    await probe('POST without CSRF token is refused', async () => {
        const res = await r.post(BASE + '/admin/logout', { maxRedirects: 0 });
        expect(res.status() === 419, `got ${res.status()}`); return '419';
    });
    await probe('signed routes refuse unsigned or tampered links', async () => {
        const N = S.office?.number || 'DRC-10001';
        const out = [];
        for (const u of [`/booking/${N}/confirmed`, `/booking/${N}/agreement`, `/booking/${N}/calendar.ics`, `/my-booking/${N}/open?to=dashboard`, '/admin/licenses/abc?signature=x', `/my-booking/${N}`]) {
            const res = await r.get(BASE + u, { maxRedirects: 0 }); out.push(`${u.split('?')[0]}=${res.status()}`);
            expect([302, 401, 403, 404].includes(res.status()), `${u} → ${res.status()}`);
        }
        return out.join(' ');
    });
    await probe('storage/{path} does not serve private files without a signature', async () => {
        const out = [];
        for (const u of ['/storage/licenses/x.webp', '/storage/documents/x.pdf', '/storage/.gitignore']) { const res = await r.get(BASE + u, { maxRedirects: 0 }); out.push(`${u}=${res.status()}`); expect(res.status() >= 400, `${u} → ${res.status()}`); }
        return out.join(' ');
    });
    await probe('Find my booking is rate-limited', async () => {
        const c = await browser.newContext(ctxDesk); const p = await c.newPage();
        await p.goto(BASE + '/my-booking'); await p.waitForLoadState('networkidle');
        const num = p.locator('input').first(); const mail = p.locator('input[type="email"]').first();
        let msg = '';
        for (let i = 0; i < 12; i++) {
            await p.goto(BASE + '/my-booking'); await p.waitForLoadState('networkidle');
            await p.locator('form[wire\\:submit="sendLink"] input:visible').first().fill(`DRC-9${String(i).padStart(4, '0')}`); await p.locator('form[wire\\:submit="sendLink"] input[type="email"]').first().fill(`nobody${i}@example.com`);
            await p.locator('form button[type="submit"]').first().click(); await p.waitForTimeout(700);
            const t = await p.locator('main').innerText();
            if (/too many|try again in|wait/i.test(t)) { msg = t.split('\n').find((l) => /too many|try again|wait/i.test(l)); break; }
        }
        await c.close();
        expect(msg, 'no limit after 12 wrong tries');
        return msg;
    });
    await probe('no renter PII in laravel.log (emails, phones, license numbers)', async () => {
        const f = 'storage/logs/laravel.log'; if (!fs.existsSync(f)) return 'no log file';
        const txt = fs.readFileSync(f, 'utf8').slice(-3_000_000);
        const hits = { emails: (txt.match(/[a-z0-9._-]+@example\.com/gi) || []).length, phones: (txt.match(/\(555\) ?555-\d{4}/g) || []).length, license: (txt.match(/D000-0000-\d{4}/g) || []).length };
        results.security.push({ logPII: hits });
        expect(!hits.license && !hits.phones, JSON.stringify(hits));
        return JSON.stringify(hits);
    });
    await ctx.close();
}

// 10 · Edge cases in the browser ──────────────────────────────────────────────────────────────────
if (want('edge')) {
    console.log('Edge cases');
    const c = await browser.newContext(ctxDesk); const p = await c.newPage();
    await check('Edge', 'pickup in the past is refused', async () => {
        await p.goto(`${BASE}/book?pickup=${day(-3)}T10:00&return=${day(2)}T10:00&pickup_place=office&return_place=office`); await p.waitForLoadState('networkidle');
        const t = await p.locator('main').innerText();
        const cars = await p.locator('button[aria-label^="Select this car: "]').count();
        expect(cars === 0 || /past|earliest|future|already/i.test(t), `${cars} cars offered for a past pickup`);
        return (t.split('\n').find((l) => /past|earliest|future|already|pick/i.test(l)) || '').slice(0, 120);
    }, p);
    await check('Edge', 'return before pickup is refused', async () => {
        await p.goto(`${BASE}/book?pickup=${day(30)}T10:00&return=${day(28)}T10:00&pickup_place=office&return_place=office`); await p.waitForLoadState('networkidle');
        const cars = await p.locator('button[aria-label^="Select this car: "]').count(); const t = await p.locator('main').innerText();
        expect(cars === 0, `${cars} cars offered`);
        return (t.split('\n').find((l) => /after|before|return/i.test(l)) || '').slice(0, 120);
    }, p);
    await check('Edge', 'times are shown in Central Time (America/Chicago)', async () => {
        await p.goto(`${BASE}/book?pickup=${day(30)}T10:00&return=${day(33)}T10:00&pickup_place=office&return_place=office`); await p.waitForLoadState('networkidle');
        await p.locator('button[aria-label^="Select this car: "]').first().click(); await p.getByText('Enhance your trip').waitFor();
        const t = await p.locator('aside').first().innerText();
        expect(/10:00 AM/.test(t), `summary shows: ${t.split('\n').filter((l) => /AM|PM/.test(l)).join(' | ')}`);
        const stored = php('echo App\\Models\\ReservationHold::latest("id")->value("pickup_at");');
        return `summary 10:00 AM · stored UTC ${stored}`;
    }, p);
    await check('Edge', 'leaving the payment step and coming back does not double-charge or double-book', async () => {
        const { who } = await toPayment(p);
        await p.goto(BASE + '/'); await p.goBack(); await p.waitForLoadState('networkidle');
        const n = php(`echo App\\Models\\Reservation::whereHas("customer", fn ($q) => $q->where("email","${who.email}"))->count();`);
        expect(n === '0', `${n} reservations created without payment`);
        return `0 reservations, hold only`;
    }, p);
    await c.close();

    // Server-side guard: can staff start a pickup for an unpaid booking with no license by calling the action directly?
    const { c: sc, p: sp } = await admin('counter');
    await check('Edge', 'server refuses a pickup for an unpaid booking with no license (direct Livewire call)', async () => {
        const id = php(`$o = App\\Models\\Location::firstWhere("code","office"); $o = App\\Domain\\Delivery\\Place::location($o); $r = null; foreach (App\\Models\\VehicleClass::all() as $c) { try { $t = App\\Domain\\Reservations\\TripRequest::fromLocal($c, now("America/Chicago")->addMinutes(90)->format("Y-m-d H:i"), now("America/Chicago")->addDays(2)->format("Y-m-d H:i"), $o, $o); $r = app(App\\Domain\\Reservations\\PhoneBookings::class)->book($t, new App\\Domain\\Payments\\Renter("Qa Unpaid Walker", "qa.unpaid.${Date.now()}@example.com", "(555) 555-0177"), App\\Models\\User::first()); break; } catch (Throwable $e) { continue; } } echo $r?->id ?? "none";`);
        expect(id !== 'none', 'no class had a free car today');
        await sp.goto(`${BASE}/admin/counter`); await sp.waitForLoadState('networkidle');
        const shown = await sp.locator('main').innerText();
        await sp.evaluate(async (rid) => { const el = [...document.querySelectorAll('a,button')].find((e) => /Take payment|Start pickup|Check license/.test(e.textContent)).closest('[wire\\:id]'); try { await window.Livewire.find(el.getAttribute('wire:id')).$wire.call('start', Number(rid), 'pickup'); } catch (e) { /* a refusal may surface as an error */ } }, id);
        await sp.waitForTimeout(2500);
        const made = php(`echo App\\Models\\Inspection::where("reservation_id", ${id})->count()." ".App\\Models\\Reservation::find(${id})->status->value;`);
        await sp.screenshot({ path: path.join(OUT, 'fail-edge-unpaid-pickup-started.png'), fullPage: true });
        expect(made.startsWith('0'), `a pickup inspection was started for an unpaid booking without a license (inspections, status: ${made}); counter shows "${/Take payment/.test(shown) ? 'Take payment' : '?'}"`);
        return made;
    }, sp);
    await sc.close();
}

results.finished = new Date().toISOString();
fs.writeFileSync(path.join(OUT, 'results.json'), JSON.stringify(results, null, 2));
await browser.close();
const failed = results.checks.filter((c) => !c.ok);
console.log(`\n${results.checks.length} checks, ${failed.length} failed`);
