// Presentation video: the website on desktop and phone, a real booking paid with Stripe's TEST card,
// and a tour of the admin. Saves an MP4 (H.264) to ~/Desktop.
//
//   make demo            (server at APP_URL, seeded, with Stripe TEST keys; never live keys)
//
// The admin login happens in a separate, unrecorded browser: no email or password ever appears on screen.
import { chromium } from 'playwright';
import ffmpeg from 'ffmpeg-static';
import { execFileSync } from 'node:child_process';
import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';

const BASE = (process.env.APP_URL || 'http://localhost:8000').replace(/\/$/, '');
const WORK = fs.mkdtempSync(path.join(os.tmpdir(), 'drc-demo-'));
const stamp = new Date().toISOString().slice(0, 10);
const OUT = path.join(os.homedir(), 'Desktop', `Destin Rent A Car - demo ${stamp}.mp4`);
const W = 1440, H = 900;
const pause = (ms) => new Promise((r) => setTimeout(r, ms));
const day = (n) => new Date(Date.now() + n * 864e5).toISOString().slice(0, 10);

if (!String(process.env.STRIPE_KEY || '').startsWith('pk_test_')) {
    console.error('Refusing to record: the demo pays with a test card, so STRIPE_KEY must be a pk_test_ key.');
    process.exit(1);
}

// ── On-screen helpers: a cursor (videos don't show the real one) and a caption strip ──────────────
const overlay = () => {
    const css = `
      #demo-cursor{position:fixed;z-index:2147483647;width:22px;height:22px;margin:-11px 0 0 -11px;border-radius:50%;
        background:rgba(0,209,168,.35);border:2px solid #0f1a1c;pointer-events:none;transition:transform .12s ease;left:-50px;top:-50px}
      #demo-cursor.down{transform:scale(.7);background:rgba(0,209,168,.7)}
      #demo-caption{position:fixed;z-index:2147483646;left:50%;bottom:28px;transform:translate(-50%,12px);opacity:0;
        transition:opacity .35s ease,transform .35s ease;pointer-events:none;max-width:86vw;
        background:rgba(15,26,28,.92);color:#fff;border-radius:999px;padding:12px 24px;font:600 17px/1.3 Geist,system-ui,sans-serif;
        box-shadow:0 10px 30px rgba(0,0,0,.25);display:flex;gap:10px;align-items:center;white-space:nowrap}
      #demo-caption.on{opacity:1;transform:translate(-50%,0)}
      #demo-caption small{color:#7ee8d2;font-weight:600;letter-spacing:.12em;text-transform:uppercase;font-size:12px}
      #demo-card{position:fixed;inset:0;z-index:2147483645;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:18px;
        background:radial-gradient(1200px 600px at 70% 120%,#007a66 0%,#0f1a1c 60%);color:#fff;font-family:Geist,system-ui,sans-serif;
        transition:opacity .6s ease}
      #demo-card h1{font-size:72px;line-height:1;letter-spacing:-.04em;margin:0;font-weight:600}
      #demo-card h1 span{color:#00d1a8}
      #demo-card p{margin:0;font-size:22px;color:#c9e9e2}
      #demo-card small{margin-top:24px;font-size:14px;letter-spacing:.14em;text-transform:uppercase;color:#7ee8d2}`;
    const install = () => {
        if (document.getElementById('demo-cursor')) return;
        const s = document.createElement('style'); s.textContent = css; document.head.appendChild(s);
        const c = document.createElement('div'); c.id = 'demo-cursor'; document.body.appendChild(c);
        const cap = document.createElement('div'); cap.id = 'demo-caption'; document.body.appendChild(cap);
        addEventListener('mousemove', (e) => { c.style.left = e.clientX + 'px'; c.style.top = e.clientY + 'px'; }, true);
        addEventListener('mousedown', () => c.classList.add('down'), true);
        addEventListener('mouseup', () => c.classList.remove('down'), true);
        const saved = sessionStorage.getItem('demo-caption');
        if (saved) { cap.innerHTML = saved; cap.classList.add('on'); }
    };
    document.readyState === 'loading' ? addEventListener('DOMContentLoaded', install) : install();
};

async function caption(page, kicker, text) {
    await page.evaluate(([k, t]) => {
        const cap = document.getElementById('demo-caption'); if (!cap) return;
        const html = `<small>${k}</small><span>${t}</span>`;
        sessionStorage.setItem('demo-caption', html);
        cap.classList.remove('on');
        setTimeout(() => { cap.innerHTML = html; cap.classList.add('on'); }, 200);
    }, [kicker, text]);
    await pause(500);
}

async function card(page, title, sub, small, ms = 3200) {
    await page.evaluate(([t, s, sm]) => {
        const d = document.createElement('div'); d.id = 'demo-card';
        d.innerHTML = `<h1>${t}</h1><p>${s}</p><small>${sm}</small>`;
        document.body.appendChild(d);
    }, [title, sub, small]);
    await pause(ms);
    await page.evaluate(() => { const d = document.getElementById('demo-card'); d.style.opacity = '0'; setTimeout(() => d.remove(), 650); });
    await pause(700);
}

async function point(page, locator, { click = true, steps = 28 } = {}) {
    const target = locator.first();
    await target.scrollIntoViewIfNeeded().catch(() => {});
    const box = await target.boundingBox();
    if (!box) return;
    await page.mouse.move(box.x + box.width / 2, box.y + box.height / 2, { steps });
    await pause(250);
    if (click) { await page.mouse.down(); await pause(90); await page.mouse.up(); await pause(450); }
}

async function glide(page, toY, ms = 2400) {
    await page.evaluate(async ([y, d]) => {
        const from = scrollY, t0 = performance.now();
        await new Promise((res) => { const step = (t) => { const k = Math.min(1, (t - t0) / d); const e = k < .5 ? 2 * k * k : 1 - (-2 * k + 2) ** 2 / 2; scrollTo(0, from + (y - from) * e); k < 1 ? requestAnimationFrame(step) : res(); }; requestAnimationFrame(step); });
    }, [toY, ms]);
    await pause(400);
}

const bottom = (page) => page.evaluate(() => document.documentElement.scrollHeight - innerHeight);
async function tour(page, stops = 4, each = 2000) {
    const end = await bottom(page);
    for (let i = 1; i <= stops; i++) { await glide(page, (end * i) / stops, each); await pause(700); }
}

async function newRecorded(browser, name, options) {
    const ctx = await browser.newContext({ ...options, recordVideo: { dir: path.join(WORK, name), size: options.viewport } });
    await ctx.addInitScript(overlay);
    const page = await ctx.newPage();
    return { ctx, page, born: Date.now() };
}

async function finish({ ctx, page, born }, firstFrameAt) {
    const video = page.video();
    await ctx.close();
    return { file: await video.path(), trim: Math.max(0, (firstFrameAt - born) / 1000) };
}

// ── Recording ──────────────────────────────────────────────────────────────────────────────────────
const browser = await chromium.launch();

// Admin session made off camera (credentials never on screen).
const login = await browser.newContext({ viewport: { width: W, height: H } });
const lp = await login.newPage();
await lp.goto(`${BASE}/admin/login`);
await lp.locator('input[type="email"]').fill(process.env.ADMIN_EMAIL || '');
await lp.locator('input[type="password"]').fill(process.env.ADMIN_PASSWORD || '');
await lp.locator('form button[type="submit"]').click();
await lp.waitForURL(/\/admin(?!\/login)/, { timeout: 20000 });
const adminState = await login.storageState();
await login.close();

// Part 1 · desktop website and a paid booking
const a = await newRecorded(browser, 'a', { viewport: { width: W, height: H } });
let p = a.page;
await p.goto(`${BASE}/`);
await p.waitForLoadState('networkidle');
const aStart = Date.now();
await card(p, 'Destin <span>Rent A Car</span>', 'New website, online booking with Stripe, and the staff admin', `Demo · ${stamp} · Stripe test mode`);
await caption(p, 'Website', 'Homepage: book a car on the Emerald Coast');
await pause(2500);
await tour(p, 5, 2200);
await glide(p, 0, 1800);

await p.goto(`${BASE}/delivery`); await p.waitForLoadState('networkidle');
await caption(p, 'Delivery', 'Free at our Miramar Beach office, airports and addresses for a fee');
await pause(1800);
const map = p.locator('.drc-coast');
if (await map.count()) {
    await glide(p, (await map.boundingBox()).y + (await p.evaluate(() => scrollY)) - 120, 1600);
    await caption(p, 'Delivery', 'Animated map: every place we meet you');
    for (const label of ['VPS', 'DTS', 'ECP', 'Our office']) {
        const btn = p.getByRole('button', { name: new RegExp(label) });
        if (await btn.count()) await point(p, btn, { click: false });
        await pause(1300);
    }
}
await caption(p, 'Delivery', 'Airport pickup is self-service: paperwork online, keys waiting');
await tour(p, 3, 2000);

await p.goto(`${BASE}/how-it-works`); await p.waitForLoadState('networkidle');
await caption(p, 'How it works', 'From booking to beach in four steps');
await pause(1500);
await tour(p, 5, 2200);

await p.goto(`${BASE}/faq`); await p.waitForLoadState('networkidle');
await caption(p, 'FAQ', 'Search every answer instantly');
await pause(1200);
await point(p, p.locator('#faq-search'));
await p.locator('#faq-search').pressSequentially('deposit', { delay: 140 });
await pause(2200);
await p.locator('#faq-search').fill('');
await pause(800);
await glide(p, 900, 1800);
await pause(800);

const start = 60 + Math.floor(Math.random() * 200);
await p.goto(`${BASE}/book?pickup=${day(start)}T10:00&return=${day(start + 3)}T10:00&pickup_place=office&return_place=office`);
await p.waitForLoadState('networkidle');
await caption(p, 'Booking · step 2', 'Real availability and prices for the dates');
await pause(1800);
await glide(p, 500, 1600); await glide(p, 0, 1200);
await point(p, p.locator('button[aria-label^="Select this car: "]'));
await p.getByText('Enhance your trip').waitFor();
await caption(p, 'Booking · step 3', 'The car is held for 15 minutes while you check out');
await pause(1600);
// Extras still waiting for an owner-approved price can't be sold online, so the demo only shows them.
const add = p.locator('article button[aria-label^="Add "]');
if (await add.count()) { await point(p, add, { click: false }); await pause(1200); }
await point(p, p.locator('aside button[wire\\:click="next"]'));
await p.getByText('Who is driving?').waitFor();
await caption(p, 'Booking · step 4', 'Driver details and license, checked by staff by hand');
const type = async (sel, text) => { await point(p, p.locator(sel)); await p.locator(sel).pressSequentially(text, { delay: 45 }); };
await type('#f-renter-name', 'Jordan A. Reyes');
await p.fill('#f-renter-dob', '1990-04-18');
await type('#f-renter-email', 'jordan.reyes@example.com');
await type('#f-renter-phone', '(555) 555-0142');
await type('#f-renter-address', '100 Example St, Springfield, IL 62701');
await type('#f-license-number', 'D000-0000-0000');
await p.selectOption('#f-license-state', { label: 'Illinois, USA' });
await p.fill('#f-license-expires', '2035-04-18');
await point(p, p.locator('input[wire\\:model="consent"]'));
await pause(500);
await point(p, p.locator('aside button[wire\\:click="next"]'));
await p.getByText('Check everything before you pay').waitFor();
await caption(p, 'Booking · step 5', 'Every fee line by line before paying');
await pause(1500);
await tour(p, 2, 1800);
for (const k of ['terms', 'card', 'same']) await point(p, p.locator(`input[wire\\:model="agree.${k}"]`));
await pause(600);
await point(p, p.locator('aside button[wire\\:click="pay"]'));
await p.getByText('Pay for your rental').waitFor().catch(async (e) => {
    await p.screenshot({ path: path.join(os.tmpdir(), 'drc-demo-fail.png'), fullPage: true });
    console.error('Stopped before payment; screenshot:', path.join(os.tmpdir(), 'drc-demo-fail.png'));
    throw e;
});
await caption(p, 'Booking · step 6', 'Stripe card form inside our design (test card)');
const cardFrame = p.frameLocator('iframe[title*="Secure payment input frame"]');
await cardFrame.locator('[name="number"]').waitFor({ timeout: 30000 });
await pause(1200);
await cardFrame.locator('[name="number"]').pressSequentially('4242424242424242', { delay: 60 });
await cardFrame.locator('[name="expiry"]').pressSequentially('1234', { delay: 90 });
await cardFrame.locator('[name="cvc"]').pressSequentially('123', { delay: 90 });
const zip = cardFrame.locator('[name="postalCode"]');
if (await zip.count()) await zip.pressSequentially('32550', { delay: 90 });
await p.keyboard.press('Tab');
await pause(1200);
await point(p, p.locator('[data-pay]'));
await p.waitForURL(/\/booking\/DRC-\d+\/confirmed/, { timeout: 60000 });
await p.waitForLoadState('networkidle');
await caption(p, 'Booking · done', 'Confirmed by Stripe on the server, never by the browser alone');
await pause(3500);
await tour(p, 2, 1800);
await pause(1500);
const partA = await finish(a, aStart);

// Part 2 · the same site on a phone
const b = await newRecorded(browser, 'b', { viewport: { width: 390, height: 844 }, isMobile: true, hasTouch: true, deviceScaleFactor: 1 });
p = b.page;
await p.goto(`${BASE}/`); await p.waitForLoadState('networkidle');
const bStart = Date.now();
await caption(p, 'Phone', 'App-like on mobile');
await pause(2200);
await tour(p, 6, 1800);
await glide(p, 0, 1500);
await p.goto(`${BASE}/delivery`); await p.waitForLoadState('networkidle');
await caption(p, 'Phone', 'Delivery map on mobile');
await pause(1500);
await tour(p, 3, 1800);
await p.goto(`${BASE}/faq`); await p.waitForLoadState('networkidle');
await caption(p, 'Phone', 'FAQ by topic');
await pause(1200);
await tour(p, 3, 1600);
const partB = await finish(b, bStart);

// Part 3 · the admin
const c = await browser.newContext({ viewport: { width: W, height: H }, storageState: adminState, recordVideo: { dir: path.join(WORK, 'c'), size: { width: W, height: H } } });
await c.addInitScript(overlay);
p = await c.newPage();
const cBorn = Date.now();
await p.goto(`${BASE}/admin`); await p.waitForLoadState('networkidle');
const cStart = Date.now();
await caption(p, 'Admin', 'Staff workbench, built on Filament, in the Destin design');
await pause(2500);
const nav = async (name, kicker, text, scroll = true) => {
    const link = p.locator('aside, nav').getByRole('link', { name }).first();
    if (await link.count()) { await point(p, link); await p.waitForLoadState('networkidle'); }
    await caption(p, kicker, text);
    await pause(2000);
    if (scroll) { await tour(p, 2, 1500); await glide(p, 0, 1000); }
};
await nav(/^Fleet$/, 'Admin · Fleet', 'Every car, its status, photos and costs');
await nav(/Vehicle classes/, 'Admin · Vehicle classes', 'The 10 classes from destinrentacar.com, with prices');
await nav(/Extras/, 'Admin · Extras', 'Seats, beach gear and units in stock');
await nav(/Settings/, 'Admin · Settings', 'Business details, hours, places and delivery zones', false);
const rules = p.getByRole('link', { name: /Business rules/ }).first();
if (await rules.count()) { await point(p, rules); await p.waitForLoadState('networkidle'); }
await caption(p, 'Admin · Business rules', 'The 27 rules the owner approves, one plain question at a time');
await pause(2500);
for (const n of [/Under-25/, /Deposit per class/, /When the hold is placed/]) {
    const item = p.getByRole('button', { name: n }).first();
    if (await item.count()) { await point(p, item); await pause(1800); }
}
await card(p, 'Thank <span>you</span>', 'Next: driver license checks, online signing, deposits and the airport “good to go” email', 'Destin Rent A Car · Miramar Beach, FL', 4200);
const partC = { file: await (async () => { const v = p.video(); await c.close(); return v.path(); })(), trim: Math.max(0, (cStart - cBorn) / 1000) };
await browser.close();

// ── Edit: trim the blank start of each part, put the phone on a branded backdrop, join, encode MP4 ──
const parts = [];
for (const [i, part] of [partA, partB, partC].entries()) {
    const out = path.join(WORK, `part${i}.mp4`);
    const vf = i === 1
        ? `scale=-2:${H - 60},pad=${W}:${H}:(ow-iw)/2:(oh-ih)/2:color=0x0f1a1c,fps=30,format=yuv420p`
        : `scale=${W}:${H},fps=30,format=yuv420p`;
    execFileSync(ffmpeg, ['-y', '-loglevel', 'error', '-ss', part.trim.toFixed(2), '-i', part.file, '-vf', vf, '-c:v', 'libx264', '-preset', 'medium', '-crf', '18', '-an', out]);
    parts.push(out);
}
const list = path.join(WORK, 'list.txt');
fs.writeFileSync(list, parts.map((f) => `file '${f}'`).join('\n'));
execFileSync(ffmpeg, ['-y', '-loglevel', 'error', '-f', 'concat', '-safe', '0', '-i', list, '-c:v', 'libx264', '-preset', 'medium', '-crf', '18', '-pix_fmt', 'yuv420p', '-movflags', '+faststart', OUT]);
fs.rmSync(WORK, { recursive: true, force: true });
console.log(`Saved ${OUT}`);
