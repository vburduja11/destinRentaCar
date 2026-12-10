// Click audit on a THROWAWAY database: follows every link on the website and in the admin (per role),
// then on each admin screen clicks every button once (fresh page each time), opens each modal, submits it
// empty to check validation, and records server errors (HTTP 500, Livewire error popups), JS errors,
// broken links, links a role is shown but may not open, and form fields without a label.
//
//   node scripts/click-audit.mjs   (server at APP_URL, ADMIN_EMAIL / ADMIN_PASSWORD in the environment)
//   CLICK_ROLES=owner,counter  CLICK_MAX_PER_ROUTE=2  CLICK_BUTTONS=0 (links only)
//
// Buttons really run: never point it at a database you care about. Writes qa-screenshots/click-audit.json.
import { chromium } from 'playwright';
import fs from 'node:fs';
import path from 'node:path';

const BASE = (process.env.APP_URL || 'http://127.0.0.1:8010').replace(/\/$/, '');
const ROLES = (process.env.CLICK_ROLES || 'owner,manager,counter').split(',');
const MAX_PER_ROUTE = Number(process.env.CLICK_MAX_PER_ROUTE || 2);
const BUTTONS = process.env.CLICK_BUTTONS !== '0';
const OUT = path.resolve('qa-screenshots');
fs.mkdirSync(OUT, { recursive: true });
if (/:8000\b/.test(BASE)) { console.error('Refusing :8000 (your local data). Use the throwaway :8010 server.'); process.exit(1); }

const EMAILS = { owner: process.env.ADMIN_EMAIL, manager: 'manager@example.com', counter: 'counter@example.com' };
const SKIP_LINK = /\/(logout|livewire|storage\/|_debugbar|telescope)|^mailto:|^tel:|^sms:|^javascript:|\/stripe\/webhook/;
const SKIP_BUTTON = /^(sign out|log out|logout|lock the screen)$/i; // lock = sign out (shared iPad)
const pattern = (u) => {
    const url = new URL(u, BASE);
    const p = url.pathname.replace(/\/(\d+|[0-9a-f-]{36}|DRC-\d+|RA-[\w-]+|[A-Za-z0-9]{32,})(?=\/|$)/g, '/:id');
    const q = [...url.searchParams.keys()].filter((k) => /^(tab|status|activeTab|view)$/.test(k)).map((k) => `${k}=${url.searchParams.get(k)}`).sort().join('&');
    return p + (q ? `?${q}` : '');
};
const results = { started: new Date().toISOString(), base: BASE, roles: {}, problems: [] };
const problem = (role, where, what, detail = '') => {
    results.problems.push({ role, where, what, detail: String(detail).slice(0, 300) });
    console.log(`  ✗ [${role}] ${where} · ${what}${detail ? ' · ' + String(detail).slice(0, 160) : ''}`);
};

function watch(page) {
    const log = { errors: [], http: [] };
    page.on('console', (m) => { if (m.type() === 'error' && !/favicon|Failed to load resource/.test(m.text())) log.errors.push(m.text().slice(0, 300)); });
    page.on('pageerror', (e) => log.errors.push(e.message.slice(0, 300)));
    page.on('response', (r) => { if (r.status() >= 500 && r.url().startsWith(BASE)) log.http.push(`${r.status()} ${r.url().replace(BASE, '')}`); });
    return log;
}
const drain = (log) => { const out = [...log.errors, ...log.http]; log.errors.length = 0; log.http.length = 0; return out; };
const settle = async (p) => { await p.waitForLoadState('networkidle', { timeout: 15000 }).catch(() => {}); await p.waitForTimeout(250); };
// Livewire shows server errors in a full-screen modal with an iframe.
const livewireError = (p) => p.evaluate(() => !!document.querySelector('#livewire-error, dialog#livewire-error, iframe[srcdoc*="Exception"], iframe[srcdoc*="Server Error"]'));

const browser = await chromium.launch();

async function login(role) {
    const c = await browser.newContext({ viewport: { width: 1440, height: 900 } });
    const p = await c.newPage();
    await p.goto(`${BASE}/admin/login`);
    await p.locator('input[type="email"]').fill(EMAILS[role] || '');
    await p.locator('input[type="password"]').fill(process.env.ADMIN_PASSWORD || '');
    await p.locator('form button[type="submit"]').click();
    await p.waitForURL(/\/admin(?!\/login)/, { timeout: 20000 }).catch(() => {});
    const ok = /\/admin(?!\/login)/.test(p.url());
    const state = ok ? await c.storageState() : null;
    await c.close();
    return state;
}

async function crawl(role, state, starts) {
    const c = await browser.newContext({ viewport: { width: 1440, height: 900 }, storageState: state ?? undefined });
    const p = await c.newPage();
    p.setDefaultTimeout(15000);
    const log = watch(p);
    const seen = new Set(); const perRoute = {}; const queue = [...starts]; const pages = [];
    while (queue.length) {
        const url = queue.shift();
        const key = url.replace(BASE, '');
        if (seen.has(key)) continue;
        seen.add(key);
        const pat = pattern(url);
        perRoute[pat] = (perRoute[pat] || 0) + 1;
        if (perRoute[pat] > MAX_PER_ROUTE) continue;
        let status = 0;
        try {
            const r = await p.goto(url, { waitUntil: 'domcontentloaded' });
            status = r?.status() ?? 0;
            await settle(p);
        } catch (e) {
            if (/Download is starting/.test(e.message)) {
                const r = await c.request.get(url);
                if (r.status() >= 400) problem(role, key, `download HTTP ${r.status()}`);
                pages.push({ url: key, pat, status: r.status(), file: true });
            } else problem(role, key, 'did not load', e.message.split('\n')[0]);
            continue;
        }
        const final = p.url().replace(BASE, '');
        const ctype = await p.evaluate(() => document.contentType).catch(() => '');
        if (status >= 400) problem(role, key, `HTTP ${status}`, final !== key ? `→ ${final}` : '');
        if (role !== 'guest' && /\/admin\/login/.test(final)) problem(role, key, 'link shown but bounced to login');
        for (const e of drain(log)) problem(role, key, 'error on load', e);
        if (!/html/.test(ctype)) { pages.push({ url: key, pat, status, file: true }); continue; }
        const unlabelled = await p.evaluate(() => [...document.querySelectorAll('input:not([type=hidden]):not([type=submit]):not([type=button]), select, textarea')]
            .filter((el) => el.offsetParent !== null && el.getAttribute('aria-hidden') !== 'true')
            .filter((el) => !(el.labels?.length || el.getAttribute('aria-label') || el.getAttribute('aria-labelledby') || el.getAttribute('title')))
            .map((el) => el.name || el.id || el.getAttribute('wire:model') || el.type).slice(0, 10)).catch(() => []);
        if (unlabelled.length) problem(role, key, 'field without a label', unlabelled.join(', '));
        pages.push({ url: key, pat, status });
        const links = await p.evaluate(() => [...document.querySelectorAll('a[href]')].map((a) => a.href)).catch(() => []);
        for (const h of links) {
            if (!h.startsWith(BASE) || SKIP_LINK.test(h.replace(BASE, ''))) continue;
            const clean = h.split('#')[0];
            if (role === 'guest' && clean.includes('/admin')) continue;
            if (!seen.has(clean.replace(BASE, ''))) queue.push(clean);
        }
    }
    await c.close();
    return pages;
}

async function clickAll(role, state, url) {
    const c = await browser.newContext({ viewport: { width: 1440, height: 900 }, storageState: state });
    const p = await c.newPage();
    p.setDefaultTimeout(8000);
    const log = watch(p);
    const visible = 'button:visible, [role="button"]:visible, a[wire\\:click]:visible';
    const label = (el) => el.evaluate((b) => (b.getAttribute('aria-label') || b.innerText || b.title || '').replace(/\s+/g, ' ').trim().slice(0, 60));
    await p.goto(BASE + url); await settle(p); drain(log);
    if (/\/admin\/login/.test(p.url())) { problem(role, url, 'signed out before clicking'); await c.close(); return 0; }
    const count = await p.locator(visible).count();
    const done = new Set(); let clicked = 0;
    for (let i = 0; i < count; i++) {
        if (i > 0) { await p.goto(BASE + url).catch(() => {}); await settle(p); drain(log); }
        if (/\/admin\/login/.test(p.url())) { problem(role, url, `signed out after clicking "${[...done].pop()}"`); break; }
        const btn = p.locator(visible).nth(i);
        if (!(await btn.count())) break;
        const text = await label(btn).catch(() => '');
        if (!text || SKIP_BUTTON.test(text) || done.has(text)) continue;
        done.add(text);
        const before = p.url();
        try { await btn.click({ timeout: 4000 }); } catch { continue; }
        clicked++;
        await settle(p);
        const where = `${url} › "${text}"`;
        if (await livewireError(p)) problem(role, where, 'server error popup');
        for (const e of drain(log)) problem(role, where, 'error after click', e);
        // A modal opened: check its fields, then submit it empty (validation must answer, not crash).
        const modal = p.locator('.fi-modal-window:visible, [role="dialog"]:visible').last();
        if (await modal.count()) {
            const submit = modal.locator('button[type="submit"]:visible, .fi-modal-footer-actions button:visible').first();
            if (await submit.count()) {
                const s = await label(submit).catch(() => '');
                if (!/^(cancel|close)$/i.test(s)) {
                    await submit.click({ timeout: 4000 }).catch(() => {});
                    await settle(p);
                    if (await livewireError(p)) problem(role, `${where} › "${s}"`, 'server error popup');
                    for (const e of drain(log)) problem(role, `${where} › "${s}"`, 'error after submit', e);
                }
            }
        } else if (p.url() !== before) {
            const r = await p.evaluate(() => document.title).catch(() => '');
            if (/Server Error|404|403|Forbidden|Not Found/i.test(r)) problem(role, where, 'went to an error page', `${p.url().replace(BASE, '')} (${r})`);
        }
    }
    await c.close();
    return clicked;
}

console.log(`Click audit on ${BASE}`);
const guestPages = await crawl('guest', null, [`${BASE}/`]);
results.roles.guest = { pages: guestPages.length };
console.log(`guest: ${guestPages.length} pages`);

for (const role of ROLES) {
    const state = await login(role);
    if (!state) { problem(role, '/admin/login', 'login failed'); continue; }
    const pages = await crawl(role, state, [`${BASE}/admin`]);
    let clicks = 0;
    if (BUTTONS) {
        const firstOfRoute = [...new Map(pages.filter((x) => !x.file && x.url.startsWith('/admin') && x.status < 400).map((x) => [x.pat, x.url])).values()];
        for (const u of firstOfRoute) {
            const n = await clickAll(role, state, u).catch((e) => { problem(role, u, 'click run failed', e.message.split('\n')[0]); return 0; });
            clicks += n;
            console.log(`  ${role} ${u}: ${n} buttons`);
        }
    }
    results.roles[role] = { pages: pages.length, routes: new Set(pages.map((x) => x.pat)).size, clicks };
    console.log(`${role}: ${pages.length} pages, ${clicks} buttons clicked`);
}

results.finished = new Date().toISOString();
fs.writeFileSync(path.join(OUT, 'click-audit.json'), JSON.stringify(results, null, 2));
console.log(`\n${results.problems.length} problems. qa-screenshots/click-audit.json`);
await browser.close();
