// Short how-it-works videos, one per job, plus one client presentation that joins them.
// One fictional booking travels through every step: booked and paid online, license approved,
// agreement signed, pickup with the deposit hold, return with a damage charge. Then a phone booking
// and what the renter sees in Manage My Booking, and a tour of the admin.
//
//   make demo-clips    (server at APP_URL, default http://127.0.0.1:8010, on the throwaway DB named DEMO_DB,
//                       default "testing", seeded; Stripe TEST keys only. Never point it at real data.)
//
// Saves MP4s to "~/Desktop/Destin Rent A Car - videos". The admin login happens off camera.
// All people, licenses and cards on screen are fictional (555 numbers, @example.com, Stripe test card).
import { chromium } from 'playwright';
import ffmpeg from 'ffmpeg-static';
import { execFileSync } from 'node:child_process';
import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';

const BASE = (process.env.APP_URL || 'http://127.0.0.1:8010').replace(/\/$/, '');
const DEMO_DB = process.env.DEMO_DB || 'testing';
const ONLY = (process.env.CLIPS || '').split(',').filter(Boolean); // e.g. CLIPS=01,02 to redo some
const WORK = fs.mkdtempSync(path.join(os.tmpdir(), 'drc-clips-'));
const OUT_DIR = path.join(os.homedir(), 'Desktop', 'Destin Rent A Car - videos');
const W = 1440, H = 900;
const pause = (ms) => new Promise((r) => setTimeout(r, ms));
const stamp = new Date().toISOString().slice(0, 10);
const RENTER = { name: 'Avery K. Coleman', email: 'avery.coleman@example.com', phone: '(555) 555-0187', dob: '1988-06-14' };
const CALLER = { name: 'Riley J. Brooks', email: 'riley.brooks@example.com', phone: '(555) 555-0123' };

if (!String(process.env.STRIPE_KEY || '').startsWith('pk_test_')) {
    console.error('Refusing to record: the videos pay with a test card, so STRIPE_KEY must be a pk_test_ key.');
    process.exit(1);
}
fs.mkdirSync(OUT_DIR, { recursive: true });

// Runs PHP against the demo database (never the local business data). Returns the last printed line.
const php = (code) => execFileSync('php', ['artisan', 'tinker', '--execute', code], {
    env: { ...process.env, DB_DATABASE: DEMO_DB, CACHE_STORE: 'array', APP_URL: BASE }, encoding: 'utf8',
}).trim().split('\n').pop();

// State shared between clips (also saved, so single clips can be re-recorded with CLIPS=…).
const STATE_FILE = path.join(os.tmpdir(), 'drc-clips-state.json');
const state = fs.existsSync(STATE_FILE) && ONLY.length ? JSON.parse(fs.readFileSync(STATE_FILE, 'utf8')) : {};
const save = () => fs.writeFileSync(STATE_FILE, JSON.stringify(state));

// ── On-screen helpers: a visible cursor, a caption strip and title cards ───────────────────────────
const overlay = () => {
    const css = `
      #demo-cursor{position:fixed;z-index:2147483647;width:22px;height:22px;margin:-11px 0 0 -11px;border-radius:50%;
        background:rgba(0,209,168,.35);border:2px solid #0f1a1c;pointer-events:none;transition:transform .12s ease;left:-50px;top:-50px}
      #demo-cursor.down{transform:scale(.7);background:rgba(0,209,168,.7)}
      #demo-caption{position:fixed;z-index:2147483646;left:50%;bottom:28px;transform:translate(-50%,12px);opacity:0;
        transition:opacity .35s ease,transform .35s ease;pointer-events:none;max-width:90vw;
        background:rgba(15,26,28,.92);color:#fff;border-radius:999px;padding:12px 24px;font:600 17px/1.3 Geist,system-ui,sans-serif;
        box-shadow:0 10px 30px rgba(0,0,0,.25);display:flex;gap:10px;align-items:center;white-space:nowrap}
      #demo-caption.on{opacity:1;transform:translate(-50%,0)}
      #demo-caption small{color:#7ee8d2;font-weight:600;letter-spacing:.12em;text-transform:uppercase;font-size:12px}
      #demo-card{position:fixed;inset:0;z-index:2147483645;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:18px;
        background:radial-gradient(1200px 600px at 70% 120%,#007a66 0%,#0f1a1c 60%);color:#fff;font-family:Geist,system-ui,sans-serif;
        transition:opacity .6s ease;text-align:center;padding:0 80px}
      #demo-card h1{font-size:68px;line-height:1.05;letter-spacing:-.04em;margin:0;font-weight:600}
      #demo-card h1 span{color:#00d1a8}
      #demo-card p{margin:0;font-size:23px;line-height:1.4;color:#c9e9e2;max-width:980px}
      #demo-card ol{margin:8px 0 0;padding:0;list-style:none;display:grid;grid-template-columns:repeat(2,minmax(0,420px));gap:10px 36px;text-align:left;font-size:19px;color:#e6f6f2}
      #demo-card ol li b{color:#00d1a8;margin-right:10px}
      #demo-card small{margin-top:22px;font-size:14px;letter-spacing:.14em;text-transform:uppercase;color:#7ee8d2}`;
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
    await pause(600);
}

async function card(page, title, sub, small, ms = 3600, extra = '') {
    await page.evaluate(([t, s, sm, x]) => {
        const d = document.createElement('div'); d.id = 'demo-card';
        d.innerHTML = `<h1>${t}</h1><p>${s}</p>${x}<small>${sm}</small>`;
        document.body.appendChild(d);
    }, [title, sub, small, extra]);
    await pause(ms);
    await page.evaluate(() => { const d = document.getElementById('demo-card'); d.style.opacity = '0'; setTimeout(() => d.remove(), 650); });
    await pause(700);
}

async function point(page, locator, { click = true, steps = 26 } = {}) {
    const target = locator.first();
    await target.waitFor({ state: 'visible', timeout: 15000 });
    await target.scrollIntoViewIfNeeded().catch(() => {});
    await pause(150);
    const box = await target.boundingBox();
    if (!box) return;
    await page.mouse.move(box.x + box.width / 2, box.y + box.height / 2, { steps });
    await pause(250);
    // A real click on the element where it is now (Livewire can move things while the cursor travels).
    if (click) { await target.click(); await pause(450); }
}

async function type(page, locator, text, delay = 40) {
    await point(page, locator);
    await locator.first().fill('');
    await locator.first().pressSequentially(text, { delay });
}

async function glide(page, toY, ms = 2000) {
    await page.evaluate(async ([y, d]) => {
        const from = scrollY, t0 = performance.now();
        await new Promise((res) => { const step = (t) => { const k = Math.min(1, (t - t0) / d); const e = k < .5 ? 2 * k * k : 1 - (-2 * k + 2) ** 2 / 2; scrollTo(0, from + (y - from) * e); k < 1 ? requestAnimationFrame(step) : res(); }; requestAnimationFrame(step); });
    }, [toY, ms]);
    await pause(350);
}
const bottom = (page) => page.evaluate(() => document.documentElement.scrollHeight - innerHeight);
async function tour(page, stops = 3, each = 1800) {
    const end = await bottom(page);
    for (let i = 1; i <= stops; i++) { await glide(page, (end * i) / stops, each); await pause(600); }
}
async function go(page, url) { await page.goto(url.startsWith('http') ? url : BASE + url); await page.waitForLoadState('networkidle'); await pause(400); }

/** Signs a canvas with a real mouse, like a finger would. */
async function sign(page, canvas) {
    const c = canvas.first();
    await c.scrollIntoViewIfNeeded();
    const b = await c.boundingBox();
    const at = (x, y) => [b.x + b.width * x, b.y + b.height * y];
    await page.mouse.move(...at(0.12, 0.62), { steps: 12 });
    await page.mouse.down();
    for (let i = 1; i <= 46; i++) await page.mouse.move(...at(0.12 + i * 0.014, 0.6 - Math.sin(i / 2.6) * 0.22 - (i > 30 ? (i - 30) * 0.004 : 0)), { steps: 2 });
    await page.mouse.up();
    await pause(500);
}

/** Pays in the Stripe Payment Element with the 4242 test card. */
async function payWithTestCard(page, button) {
    const frame = page.frameLocator('iframe[title*="Secure payment input frame"]');
    await frame.locator('[name="number"]').waitFor({ timeout: 30000 });
    await pause(900);
    await frame.locator('[name="number"]').pressSequentially('4242424242424242', { delay: 55 });
    await frame.locator('[name="expiry"]').pressSequentially('1234', { delay: 80 });
    await frame.locator('[name="cvc"]').pressSequentially('123', { delay: 80 });
    const zip = frame.locator('[name="postalCode"]');
    if (await zip.count()) await zip.pressSequentially('32550', { delay: 80 });
    await page.keyboard.press('Tab');
    await pause(900);
    await point(page, button);
}

async function notice(page, text, ms = 2200) {
    // Toasts come and go; the recording goes on if one was missed.
    await page.getByText(text).first().waitFor({ timeout: 10000 }).catch(() => console.warn(`  (no "${text}" seen)`));
    await pause(ms);
}

// ── Sample pictures: a fictional license, insurance card and dashboard (rendered, never real) ──────
async function samples(browser) {
    const ctx = await browser.newContext({ viewport: { width: 1000, height: 630 } });
    const p = await ctx.newPage();
    const shot = async (name, html) => { await p.setContent(html); const f = path.join(WORK, name); await p.screenshot({ path: f }); return f; };
    const base = 'margin:0;font-family:Helvetica,Arial,sans-serif;width:1000px;height:630px;box-sizing:border-box;';
    const files = {};
    files.license = await shot('license.png', `<body style="${base}background:linear-gradient(135deg,#e8f3ff,#cfe3f7);padding:40px">
      <div style="display:flex;justify-content:space-between;color:#123;font-weight:700;font-size:30px">SAMPLE STATE · DRIVER LICENSE<span style="color:#c00">SAMPLE · NOT VALID</span></div>
      <div style="display:flex;gap:40px;margin-top:40px"><div style="width:240px;height:300px;border-radius:12px;background:#9bb;display:flex;align-items:center;justify-content:center;color:#fff;font-size:22px">PHOTO</div>
      <div style="font-size:26px;line-height:1.7;color:#123">DL <b>D000-0000-0187</b><br>${RENTER.name.toUpperCase()}<br>100 EXAMPLE ST, SPRINGFIELD, IL 62701<br>DOB 06/14/1988 · EXP 06/14/2031<br>CLASS D</div></div></body>`);
    files.insurance = await shot('insurance.png', `<body style="${base}background:#fff;padding:48px;border:14px solid #0b5">
      <div style="font-size:34px;font-weight:700;color:#0b5">Example Mutual Insurance <span style="color:#c00;font-size:24px">· SAMPLE</span></div>
      <div style="font-size:27px;line-height:1.8;margin-top:36px;color:#222">Insured: ${RENTER.name}<br>Policy EX-0000-4421<br>Effective 01/01/2026 – 01/01/2027<br>Vehicle: any private passenger auto</div></body>`);
    files.dashboard = await shot('dashboard.png', `<body style="${base}background:radial-gradient(circle at 50% 60%,#222,#050505);display:flex;align-items:center;justify-content:center;gap:80px;color:#7fe">
      <div style="width:300px;height:300px;border-radius:50%;border:10px solid #2a6;display:flex;flex-direction:column;align-items:center;justify-content:center;font-size:30px">ODO<b style="font-size:54px;color:#fff">12,480</b>mi</div>
      <div style="width:300px;height:300px;border-radius:50%;border:10px solid #2a6;display:flex;flex-direction:column;align-items:center;justify-content:center;font-size:30px">FUEL<b style="font-size:70px;color:#fff">F</b>E · · · · F</div></body>`);
    await ctx.close();
    return files;
}

// ── Recording and encoding ─────────────────────────────────────────────────────────────────────────
const made = [];
async function clip(browser, id, file, { admin = false, viewport = { width: W, height: H } } = {}, body) {
    if (ONLY.length && !ONLY.includes(id)) return;
    const ctx = await browser.newContext({
        viewport, ...(admin ? { storageState: state.admin } : {}),
        recordVideo: { dir: path.join(WORK, id), size: viewport },
    });
    await ctx.addInitScript(overlay);
    const page = await ctx.newPage();
    page.setDefaultTimeout(30000);
    const born = Date.now();
    let started = born;
    const begin = () => { started = Date.now(); };
    try {
        await body(page, begin);
    } catch (e) {
        const shot = path.join(OUT_DIR, `FAILED ${id}.png`);
        await page.screenshot({ path: shot, fullPage: true }).catch(() => {});
        console.error(`Clip ${id} stopped: ${e.message.split('\n')[0]} (screenshot: ${shot})`);
        await ctx.close();
        throw e;
    }
    const video = page.video();
    await ctx.close();
    const out = path.join(OUT_DIR, `${id} ${file}.mp4`);
    execFileSync(ffmpeg, ['-y', '-loglevel', 'error', '-ss', (Math.max(0, started - born) / 1000).toFixed(2), '-i', await video.path(),
        '-vf', `scale=${W}:${H}:force_original_aspect_ratio=decrease,pad=${W}:${H}:(ow-iw)/2:(oh-ih)/2:color=0x0f1a1c,fps=30,format=yuv420p`,
        '-c:v', 'libx264', '-preset', 'medium', '-crf', '20', '-an', '-movflags', '+faststart', out]);
    made.push(out);
    save();
    console.log(`Saved ${out}`);
}

// Fresh booking numbers on every full run: Stripe remembers idempotency keys (made from the number) for 24 h.
if (!ONLY.length) php(`DB::table('sequences')->updateOrInsert(['name' => 'booking'], ['next' => (int) DB::table('sequences')->where('name', 'booking')->value('next') + random_int(1000, 5000), 'updated_at' => now()]); echo 'ok';`);

const browser = await chromium.launch();
const pics = await samples(browser);

// Admin session made off camera: no email or password ever appears on screen.
if (!state.admin || !ONLY.length) {
    const login = await browser.newContext({ viewport: { width: W, height: H } });
    const lp = await login.newPage();
    await lp.goto(`${BASE}/admin/login`);
    await lp.locator('input[type="email"]').fill(process.env.ADMIN_EMAIL || '');
    await lp.locator('input[type="password"]').fill(process.env.ADMIN_PASSWORD || '');
    await lp.locator('form button[type="submit"]').click();
    await lp.waitForURL(/\/admin(?!\/login)/, { timeout: 20000 });
    state.admin = await login.storageState();
    await login.close();
}

// 00 · the presentation's opening card (also saved alone)
await clip(browser, '00', 'Intro', {}, async (p, begin) => {
    await go(p, '/');
    begin();
    await card(p, 'Destin <span>Rent A Car</span>', 'The new website, online booking and the staff admin: how a rental works from the first click to the car coming back.',
        `Client presentation · ${stamp} · Stripe test mode, fictional customers`, 6500,
        `<ol><li><b>01</b>Book and pay online</li><li><b>02</b>Staff check the license</li><li><b>03</b>Sign the agreement online</li><li><b>04</b>Pickup and deposit hold</li>
         <li><b>05</b>Return and damage charge</li><li><b>06</b>Phone and walk-in bookings</li><li><b>07</b>Manage My Booking</li><li><b>08</b>The admin at a glance</li></ol>`);
});

// 01 · a renter books and pays online
await clip(browser, '01', 'Book and pay online', {}, async (p, begin) => {
    await go(p, '/');
    begin();
    await card(p, '01 · Book and <span>pay online</span>', 'A renter picks dates, a car and extras, sends the license photos and pays in full with Stripe.', 'Website · desktop');
    await caption(p, 'Website', 'The renter starts on the homepage');
    await pause(1500);
    await glide(p, 700, 1800); await glide(p, 0, 1200);
    const start = 3 + Math.floor(Math.random() * 20);
    const day = (n) => new Date(Date.now() + n * 864e5).toISOString().slice(0, 10);
    await go(p, `/book?pickup=${day(start)}T10:00&return=${day(start + 4)}T10:00&pickup_place=office&return_place=office`);
    await caption(p, 'Step 2 · Car', 'Only cars free for these dates, with the real price');
    await pause(1500);
    await glide(p, 450, 1400); await glide(p, 0, 1000);
    await point(p, p.locator('button[aria-label^="Select this car: "]'));
    await p.getByText('Enhance your trip').waitFor();
    await caption(p, 'Step 3 · Extras', 'The car is held for 15 minutes while they check out');
    await pause(1200);
    const add = p.locator('article button[aria-label^="Add "]:not([disabled])');
    if (await add.count()) { await point(p, add); await pause(900); }
    await point(p, p.locator('aside button[wire\\:click="next"]'));
    await p.getByText('Who is driving?').waitFor();
    await caption(p, 'Step 4 · Driver', 'Details as on the license, plus photos of the license and insurance card');
    await type(p, p.locator('#f-renter-name'), RENTER.name);
    await p.fill('#f-renter-dob', RENTER.dob);
    await type(p, p.locator('#f-renter-email'), RENTER.email, 30);
    await type(p, p.locator('#f-renter-phone'), RENTER.phone);
    await type(p, p.locator('#f-renter-address'), '100 Example St, Springfield, IL 62701', 25);
    if (await p.locator('#f-renter-insurer').count()) {
        await type(p, p.locator('#f-renter-insurer'), 'Example Mutual');
        await type(p, p.locator('#f-renter-policy'), 'EX-0000-4421');
    }
    await type(p, p.locator('#f-license-number'), 'D000-0000-0187');
    await p.selectOption('#f-license-state', { label: 'Illinois, USA' });
    await p.fill('#f-license-expires', '2031-06-14');
    for (const kind of ['license', 'insurance']) {
        const zone = p.locator(`[data-drop="${kind}"]`);
        await point(p, zone, { click: false });
        await zone.locator('input[type="file"]').first().setInputFiles(pics[kind]);
        await zone.getByText(/Added ·/).waitFor({ timeout: 30000 });
        await pause(900);
    }
    await caption(p, 'Step 4 · Driver', 'Any photo works: it is turned into WebP and the original deleted');
    await pause(1500);
    await point(p, p.locator('input[wire\\:model="consent"]'));
    await point(p, p.locator('aside button[wire\\:click="next"]'));
    await p.getByText('Check everything before you pay').waitFor();
    await caption(p, 'Step 5 · Review', 'Every fee line by line before paying');
    await pause(1400);
    await tour(p, 2, 1600);
    for (const k of ['terms', 'card', 'same']) {
        const box = p.locator(`input[wire\\:model="agree.${k}"]`);
        if (await box.count()) await point(p, box);
    }
    await point(p, p.locator('aside button[wire\\:click="pay"]'));
    await p.getByText('Pay for your rental').waitFor();
    await caption(p, 'Step 6 · Pay', 'Stripe card form inside our design · test card 4242');
    await payWithTestCard(p, p.locator('[data-pay]'));
    await p.waitForURL(/\/booking\/DRC-\d+\/(confirmed|agreement)/, { timeout: 60000 });
    await p.waitForLoadState('networkidle');
    state.number = p.url().match(/DRC-\d+/)[0];
    state.afterPay = p.url();
    await caption(p, 'Paid', `Booking ${state.number} confirmed by Stripe · email sent to the renter`);
    await pause(3500);
});

if (!state.number) state.number = php('echo App\\Models\\Reservation::whereHas("customer", fn ($q) => $q->where("email", "' + RENTER.email + '"))->latest("id")->value("number");');
const N = state.number;

// 02 · staff check the license
await clip(browser, '02', 'Staff approve the driver license', { admin: true }, async (p, begin) => {
    await go(p, '/admin');
    begin();
    await card(p, '02 · Staff check <span>the license</span>', 'New licenses wait in one queue. Staff look at the photos, tick the checklist and approve. Every look at a photo is logged.', 'Admin · Driver approval');
    await caption(p, 'Dashboard', 'Today at a glance: pickups, returns and what needs a decision');
    await pause(2000);
    await glide(p, 500, 1600); await glide(p, 0, 1200);
    await caption(p, 'Dashboard', 'Licenses to review: one click opens the next one');
    await point(p, p.getByRole('link', { name: /Driver approval/ }), { click: false });
    await pause(800);
    const driver = php(`echo App\\Models\\Reservation::firstWhere("number","${N}")->drivers()->first()?->id;`);
    await go(p, `/admin/driver-approval?driver=${driver}`);
    await caption(p, 'Driver approval', `${RENTER.name} · booking ${N}`);
    await pause(1800);
    const zoom = p.locator('button[aria-label^="Zoom: "]');
    if (await zoom.count()) {
        await point(p, zoom);
        await pause(2200);
        await point(p, p.getByRole('button', { name: 'Close' }).filter({ visible: true }));
    }
    const ends = p.locator('input[wire\\:model="insuranceExpires"]');
    if (await ends.count()) {
        await caption(p, 'Driver approval', 'Staff note when the insurance ends, for any later claim');
        await point(p, ends);
        await ends.fill('2027-01-01');
        await point(p, p.getByRole('button', { name: 'Save date' }));
        await pause(1500);
    }
    await caption(p, 'Driver approval', 'The checklist, then one click');
    const checks = p.locator('input[wire\\:model^="checks."]');
    for (let i = 0; i < await checks.count(); i++) await point(p, checks.nth(i));
    await point(p, p.getByRole('button', { name: /Approve driver/ }));
    await notice(p, 'Driver approved');
    await caption(p, 'Booking', 'The booking now shows License OK');
    await go(p, `/admin/reservations/${N}`);
    await pause(3000);
});

// 03 · the renter signs online
await clip(browser, '03', 'Sign the rental agreement online', {}, async (p, begin) => {
    const url = php(`echo App\\Http\\Controllers\\Payments\\BookingController::agreementUrl(App\\Models\\Reservation::firstWhere("number","${N}"));`);
    await go(p, url);
    begin();
    await card(p, '03 · Sign the <span>agreement online</span>', 'Right after paying, or later from the email: the renter initials the key terms and signs with a finger or mouse.', 'Website · rental agreement');
    await caption(p, 'Agreement', 'The full agreement, in plain words');
    await pause(1500);
    await tour(p, 2, 1700); await glide(p, 0, 1200);
    await caption(p, 'Agreement', 'Initial each key term');
    const initials = p.locator('button[aria-label^="Initial: "]');
    // Each tapped term changes its label to "Initialed …", so always take the first one still open.
    for (let left = await initials.count(); left > 0; left--) {
        await point(p, initials.first());
        await p.waitForFunction((n) => document.querySelectorAll('button[aria-label^="Initial: "]').length < n, left);
        await pause(300);
    }
    await caption(p, 'Agreement', 'Sign in the box');
    await sign(p, p.locator('canvas'));
    await point(p, p.getByText('I agree to sign electronically'));
    await point(p, p.getByRole('button', { name: 'Sign and finish' }));
    await notice(p, 'Agreement signed', 1500);
    await caption(p, 'Signed', 'A signed PDF is saved on the booking and emailed (no license images in it)');
    await pause(3000);
    await tour(p, 2, 1500);
});

// 04 · pickup day: inspection on the iPad and the deposit hold
await clip(browser, '04', 'Pickup inspection and deposit', { admin: true }, async (p, begin) => {
    // Demo only: move the trip to today so it shows on today's lists.
    php(`$r = App\\Models\\Reservation::firstWhere("number","${N}"); $r->update(["pickup_at" => now()->addMinutes(20), "return_at" => now()->addDays(4)]); echo "ok";`);
    await go(p, '/admin/counter');
    begin();
    await card(p, '04 · Pickup <span>and deposit</span>', 'At the counter or the airport: staff check the car on the iPad with the renter, then place the deposit hold on the card.', 'Admin · Counter, Inspection, Payments');
    await caption(p, 'Counter', 'Today’s pickups and returns, one tap each');
    await pause(2200);
    await go(p, '/admin/payments');
    await caption(p, 'Payments', 'Deposit hold on the card used to book: nothing is charged');
    await pause(1500);
    const place = p.locator('li').filter({ hasText: N }).getByRole('button', { name: 'Place deposit' });
    if (await place.count()) { await point(p, place); await notice(p, 'Deposit on hold', 2500); }
    await go(p, `/admin/reservations/${N}`);
    await caption(p, 'Booking', 'Paid, license OK, agreement signed, deposit held: ready for pickup');
    await pause(2200);
    await point(p, p.getByRole('button', { name: 'Start pickup' }));
    await p.waitForURL(/\/admin\/inspections\/\d+/);
    await p.waitForLoadState('networkidle');
    await caption(p, 'Pickup · 1', 'Which car, the miles and fuel, and a photo of the dashboard');
    await point(p, p.locator("button[wire\\:click^=\"$set('vehicleId'\"]:not([disabled])"));
    const miles = p.locator('input[wire\\:model="odometer"]');
    await point(p, miles); await miles.fill(''); await miles.pressSequentially('12480', { delay: 80 });
    await point(p, p.locator("button[wire\\:click=\"$set('fuel', 'F')\"]"));
    await p.locator('input[wire\\:model="dashboardPhoto"]').setInputFiles(pics.dashboard);
    await p.locator('img[alt="New dashboard photo"]').waitFor({ timeout: 30000 });
    await pause(1200);
    await point(p, p.locator('button[wire\\:click="saveCarAndMiles"]'));
    await p.getByText('Is everything working?').waitFor();
    await caption(p, 'Pickup · 2', 'Lights, tires, A/C: all good in one tap');
    await point(p, p.locator('button[wire\\:click="allGood"]'));
    await pause(700);
    const quick = p.locator('button[wire\\:click="saveQuickCheck"]');
    if (await quick.isVisible().catch(() => false)) await point(p, quick);
    await p.getByText('Tap any side where you see damage').waitFor();
    await caption(p, 'Pickup · 3', 'Tap the car where there is a scratch: it is marked with a number');
    await point(p, p.locator('[aria-label="Mark damage on the left side"]'));
    await point(p, p.getByRole('button', { name: 'Scratch' }));
    await type(p, p.locator('[placeholder="Left rear bumper"]'), 'Left rear bumper');
    await point(p, p.getByRole('button', { name: 'Mark damage', exact: true }));
    await p.getByText('Scratch · Left rear bumper').waitFor();
    await pause(1200);
    await point(p, p.locator('button[wire\\:click="saveDamage"]'));
    await caption(p, 'Pickup · 4', 'Inside, outside, smell: everything is Good unless staff change it');
    await point(p, p.locator('button[wire\\:click="saveCondition"]'));
    await p.getByText('Check with the renter').waitFor();
    await caption(p, 'Pickup · 5', 'The renter checks it with staff and signs on the iPad');
    await pause(1200);
    await sign(p, p.locator('canvas'));
    await point(p, p.getByRole('button', { name: 'Finish inspection' }));
    await notice(p, 'Pickup inspection done', 2000);
    await pause(1500);
});

// 05 · return day: check-in, compare and the damage charge
await clip(browser, '05', 'Return, damage compare and charge', { admin: true }, async (p, begin) => {
    php(`$r = App\\Models\\Reservation::firstWhere("number","${N}"); $r->update(["return_at" => now()->addMinutes(15)]); echo "ok";`);
    await go(p, `/admin/reservations/${N}`);
    begin();
    await card(p, '05 · Return <span>and compare</span>', 'When the car comes back staff do the same check. The system compares it with pickup and adds any charge in one click.', 'Admin · Return inspection, compare, deposit');
    await caption(p, 'Booking', 'The car is out: start the return');
    await pause(1800);
    await point(p, p.getByRole('button', { name: 'Start return' }).first());
    await p.waitForURL(/\/admin\/inspections\/\d+/);
    await p.waitForLoadState('networkidle');
    await caption(p, 'Return · 1', 'Same car, new miles and fuel');
    const miles = p.locator('input[wire\\:model="odometer"]');
    await point(p, miles); await miles.fill(''); await miles.pressSequentially('12912', { delay: 80 });
    await point(p, p.locator("button[wire\\:click=\"$set('fuel', 'F')\"]"));
    await p.locator('input[wire\\:model="dashboardPhoto"]').setInputFiles(pics.dashboard);
    await p.locator('img[alt="New dashboard photo"]').waitFor({ timeout: 30000 });
    await pause(800);
    await point(p, p.locator('button[wire\\:click="saveCarAndMiles"]'));
    await p.getByText('Is everything working?').waitFor();
    await point(p, p.locator('button[wire\\:click="allGood"]'));
    await pause(600);
    const quick = p.locator('button[wire\\:click="saveQuickCheck"]');
    if (await quick.isVisible().catch(() => false)) await point(p, quick);
    await p.getByText('Tap any side with new damage').waitFor();
    await caption(p, 'Return · 3', 'The pickup marks are already there; staff add only what is new');
    await pause(1500);
    await point(p, p.locator('[aria-label^="Mark damage on the front"]'));
    await point(p, p.getByRole('button', { name: 'Dent' }).or(p.getByRole('button', { name: 'Scratch' })).first());
    const part = p.locator('input[placeholder="Left rear bumper"]');
    await type(p, part, 'Front bumper');
    const cost = p.locator('input[placeholder*="$"]').filter({ visible: true });
    if (await cost.count()) await type(p, cost, '180');
    await point(p, p.getByRole('button', { name: 'Mark damage', exact: true }));
    await pause(1500);
    await point(p, p.locator('button[wire\\:click="saveDamage"]'));
    await point(p, p.locator('button[wire\\:click="saveCondition"]'));
    await p.getByText('Check with the renter').waitFor();
    await sign(p, p.locator('canvas'));
    await point(p, p.getByRole('button', { name: 'Finish inspection' }));
    await p.waitForLoadState('networkidle');
    await pause(1500);
    const compare = p.getByRole('link', { name: /Compare/ });
    if (!/compare/.test(p.url()) && await compare.count()) { await point(p, compare); await p.waitForLoadState('networkidle'); }
    if (!/compare/.test(p.url())) {
        const id = php(`echo App\\Models\\Inspection::whereHas("reservation", fn ($q) => $q->where("number","${N}"))->where("kind","return")->latest("id")->value("id");`);
        await go(p, `/admin/inspections/${id}/compare`);
    }
    await caption(p, 'Compare', 'Pickup and return side by side: new damage, miles driven, fuel');
    await pause(2200);
    await tour(p, 2, 1500); await glide(p, 0, 1000);
    const charge = p.getByRole('button', { name: /^Add \d+ charge/ });
    if (await charge.count()) { await point(p, charge); await notice(p, 'Charges added', 2000); }
    await go(p, '/admin/payments');
    await caption(p, 'Payments', 'Keep part of the deposit for the damage, release the rest');
    await pause(1500);
    const cap = p.locator('tr').filter({ hasText: N }).getByRole('button', { name: 'Capture', exact: true });
    if (await cap.count()) {
        await point(p, cap);
        await p.getByText(/Capture deposit ·/).waitFor();
        const amount = p.locator('[placeholder="$0.00"]');
        if (await amount.count() && !(await amount.inputValue())) await type(p, amount, '180.00');
        const why = p.locator('[placeholder="New scratch, front bumper · return inspection"]');
        if (await why.count() && !(await why.inputValue())) await type(p, why, 'New dent, front bumper · return inspection', 25);
        await pause(1200);
        await point(p, p.getByRole('button', { name: /^Capture \$/ }));
        await notice(p, 'Kept', 2500);
    }
    await go(p, `/admin/reservations/${N}`);
    await caption(p, 'Booking', 'Everything on the booking: payments, inspections, documents, emails, history');
    await pause(2000);
    for (const tab of ['Payments', 'Inspections', 'Documents', 'History']) {
        const t = p.getByRole('button', { name: tab, exact: true });
        if (await t.count()) { await point(p, t); await pause(1700); }
    }
});

// 06 · phone and walk-in bookings by staff
await clip(browser, '06', 'Phone and walk-in booking', { admin: true }, async (p, begin) => {
    await go(p, '/admin/new-booking');
    begin();
    await card(p, '06 · Phone <span>and walk-in</span>', 'Staff book for a caller with the same prices and rules as the website, then email a pay link. No SMS, no pay-at-counter.', 'Admin · New booking');
    await caption(p, 'New booking', 'Phone or walk-in');
    await point(p, p.getByRole('radio', { name: 'Phone' }));
    const day = (n) => new Date(Date.now() + n * 864e5).toISOString().slice(0, 10);
    const s = 25 + Math.floor(Math.random() * 30);
    await point(p, p.locator('#nb-pick')); await p.fill('#nb-pick', `${day(s)}T10:00`);
    await point(p, p.locator('#nb-ret')); await p.fill('#nb-ret', `${day(s + 3)}T10:00`);
    await pause(800);
    await point(p, p.getByRole('button', { name: 'Continue' }));
    await caption(p, 'New booking · Car', 'Live availability for those dates');
    await pause(1200);
    await point(p, p.locator('button[role="radio"][wire\\:click^="$set(\'classId\'"]:not([disabled])'));
    await point(p, p.getByRole('button', { name: 'Continue' }));
    await caption(p, 'New booking · Extras', 'Same extras as online');
    const more = p.locator('button[aria-label^="One more "]');
    if (await more.count()) await point(p, more);
    await point(p, p.getByRole('button', { name: 'Continue' }));
    await caption(p, 'New booking · Driver', 'Name, email and phone of the caller');
    await type(p, p.locator('#nb-name'), CALLER.name);
    await type(p, p.locator('#nb-email'), CALLER.email, 30);
    await type(p, p.locator('#nb-phone'), CALLER.phone);
    await point(p, p.getByRole('button', { name: 'Continue' }));
    await caption(p, 'New booking · Price', 'Every line checked with the same rules as the website');
    await pause(1800);
    await point(p, p.getByRole('radio', { name: /Send pay link/ }));
    await point(p, p.getByRole('button', { name: /Book and send link/ }));
    await p.waitForURL(/\/admin\/reservations\/DRC-\d+/, { timeout: 30000 });
    await p.waitForLoadState('networkidle');
    state.phone = p.url().match(/DRC-\d+/)[0];
    await caption(p, 'Booking', `${state.phone} is Awaiting payment until the caller pays the emailed link`);
    await pause(2500);
    const drivers = p.getByRole('button', { name: 'Drivers', exact: true });
    if (await drivers.count()) {
        await point(p, drivers);
        await caption(p, 'Walk-in', 'At the counter staff can add the license here, with the iPad camera');
        await pause(2000);
        await glide(p, 400, 1500);
        await pause(1500);
    }
});

// 07 · Manage My Booking (the caller from 06)
await clip(browser, '07', 'Manage My Booking', { viewport: { width: 1280, height: 860 } }, async (p, begin) => {
    const link = php(`echo app(App\\Domain\\Manage\\ManageAccess::class)->link(App\\Models\\Reservation::firstWhere("number","${state.phone}"), 60);`);
    await go(p, link);
    begin();
    await card(p, '07 · Manage <span>My Booking</span>', 'The link in every email. Anything still needed before pickup is shown first, in red. The renter pays, sends the license, changes dates or cancels.', 'Website · Manage My Booking');
    await caption(p, 'Manage My Booking', 'Needed before pickup: shown first, in red');
    await pause(2500);
    await glide(p, 300, 1400); await glide(p, 0, 1000);
    await point(p, p.getByRole('link', { name: /Send your license/ }));
    await p.waitForLoadState('networkidle');
    await caption(p, 'Send your license', 'Same as online: details, then the photos');
    const f = (m) => p.locator(`#f-driver-${m}`);
    await type(p, f('name'), CALLER.name);
    await p.fill('#f-driver-dob', '1991-03-09');
    await type(p, f('number'), 'D000-0000-0123');
    await p.selectOption('#f-driver-state', { label: 'Florida, USA' });
    await p.fill('#f-driver-expires', '2030-03-09');
    await type(p, f('address'), '200 Sample Ave, Destin, FL 32541', 25);
    if (await f('insurer').count()) { await type(p, f('insurer'), 'Example Mutual'); await type(p, f('policy'), 'EX-0000-7710'); }
    for (const kind of ['license', 'insurance']) {
        const zone = p.locator(`[data-drop="${kind}"]`);
        if (!(await zone.count())) continue;
        await point(p, zone, { click: false });
        await zone.locator('input[type="file"]').first().setInputFiles(pics[kind]);
        await pause(1800);
    }
    const consent = p.locator('input[wire\\:model="consent"]');
    if (await consent.count()) await point(p, consent);
    await point(p, p.getByRole('button', { name: 'Send for checking' }));
    await p.waitForURL(/\/my-booking\/DRC-\d+$/, { timeout: 30000 });
    await p.waitForLoadState('networkidle');
    await caption(p, 'Manage My Booking', 'License sent: staff see it in Driver approval. Paying is the last red step');
    await pause(2200);
    await point(p, p.getByRole('link', { name: /Pay the balance/ }).first());
    await p.waitForLoadState('networkidle');
    await caption(p, 'Pay', 'Pay in full with the Stripe form · test card 4242');
    await payWithTestCard(p, p.locator('[data-pay]'));
    await p.waitForURL(/\/my-booking\/DRC-\d+$/, { timeout: 60000 });
    await p.waitForLoadState('networkidle');
    await caption(p, 'Manage My Booking', 'Paid: the booking is confirmed');
    await pause(3000);
    await tour(p, 2, 1500);
});

// 08 · the admin at a glance
await clip(browser, '08', 'Admin tour', { admin: true }, async (p, begin) => {
    await go(p, '/admin');
    begin();
    await card(p, '08 · The admin <span>at a glance</span>', 'Everything the team needs, in the Destin design: calendar, bookings, fleet, customers, documents, reports and settings.', 'Admin · tour');
    const stops = [
        ['/admin', 'Dashboard', 'Today: pickups, returns, money and what needs attention'],
        ['/admin/calendar', 'Calendar', 'Every car on a timeline'],
        ['/admin/reservations', 'Bookings', 'Search and filter every booking'],
        ['/admin/vehicles', 'Fleet', 'Each car by model and plate, with its status'],
        ['/admin/customers', 'Customers', 'Profiles with every booking, masked to the last 4'],
        ['/admin/documents', 'Documents', 'Agreements, receipts and inspection PDFs'],
        ['/admin/reports', 'Reports', 'Revenue, utilisation and CSV export'],
        ['/admin/vehicle-performance', 'Vehicle performance', 'What each car earns and costs'],
        ['/admin/settings/business-rules', 'Business rules', 'The 27 rules the owner approves, one plain question at a time'],
    ];
    for (const [url, k, t] of stops) {
        await go(p, url);
        await caption(p, k, t);
        await pause(1800);
        await tour(p, 2, 1300);
        await glide(p, 0, 900);
    }
});

// 99 · closing card
await clip(browser, '99', 'Outro', {}, async (p, begin) => {
    await go(p, '/');
    begin();
    await card(p, 'Thank <span>you</span>', 'Prices and policy texts shown are samples that wait for the owner’s approval. The insurance and damage wording needs the attorney.', 'Destin Rent A Car · 80 Seascape Dr, Miramar Beach, FL', 6000);
});

await browser.close();

// ── The client presentation: every clip in order ───────────────────────────────────────────────────
const all = fs.readdirSync(OUT_DIR).filter((f) => /^\d\d .*\.mp4$/.test(f)).sort().map((f) => path.join(OUT_DIR, f));
if (all.length > 2) {
    const list = path.join(WORK, 'list.txt');
    fs.writeFileSync(list, all.map((f) => `file '${f.replace(/'/g, "'\\''")}'`).join('\n'));
    const deck = path.join(OUT_DIR, `Client presentation - how it works (${stamp}).mp4`);
    execFileSync(ffmpeg, ['-y', '-loglevel', 'error', '-f', 'concat', '-safe', '0', '-i', list, '-c', 'copy', '-movflags', '+faststart', deck]);
    console.log(`Saved ${deck}`);
}
fs.rmSync(WORK, { recursive: true, force: true });
