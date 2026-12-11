// Lighthouse check (SEO part 1): Performance, Accessibility, Best Practices and SEO on mobile and desktop for
// the home page, /book, a car type page and a place page. Fails (exit 1) when any score is under the target.
//
//   node scripts/lighthouse-ci.mjs                    (APP_URL, default the :8010 server; LH_MIN=95)
//   LH_OUT=qa-screenshots/lighthouse.json LH_PATHS=/,/faq node scripts/lighthouse-ci.mjs
//   LH_GZIP=1  measure through a local gzip + cache-header proxy, like the production web server (php -S has neither)
//   LH_BUDGET=lighthouse-budget.json  also fail when a mobile LCP, CLS or TBT (lab stand-in for INP) is over budget
import lighthouse from 'lighthouse';
import * as chromeLauncher from 'chrome-launcher';
import { chromium } from 'playwright';
import fs from 'node:fs';
import http from 'node:http';
import zlib from 'node:zlib';
import path from 'node:path';

const ORIGIN = (process.env.APP_URL || 'http://127.0.0.1:8010').replace(/\/$/, '');
let BASE = ORIGIN;
let proxy = null;
if (process.env.LH_GZIP === '1') {
    // Production serves text gzipped and /build files with a long cache; php -S does neither.
    proxy = http.createServer((req, res) => {
        const up = http.request(ORIGIN + req.url, { method: req.method, headers: { ...req.headers, host: new URL(ORIGIN).host, 'accept-encoding': 'identity' } }, (r) => {
            const headers = { ...r.headers };
            if (req.url.startsWith('/build/') || req.url.startsWith('/images/')) headers['cache-control'] = 'public, max-age=31536000, immutable';
            const type = headers['content-type'] || '';
            const text = /text|javascript|json|xml|svg/.test(type);
            if (headers.location) headers.location = headers.location.replace(ORIGIN, BASE);
            if (!text) { res.writeHead(r.statusCode, headers); r.pipe(res); return; }
            // Same-origin like production: the app writes absolute :8010 URLs, point them at this proxy.
            const chunks = [];
            r.on('data', (c) => chunks.push(c));
            r.on('end', () => {
                let body = Buffer.concat(chunks);
                if (/html|css|javascript|json|xml/.test(type)) body = Buffer.from(body.toString('utf8').replaceAll(ORIGIN, BASE).replaceAll(ORIGIN.replaceAll('/', '\\/'), BASE.replaceAll('/', '\\/')));
                delete headers['content-length'];
                if (/gzip/.test(req.headers['accept-encoding'] || '')) { headers['content-encoding'] = 'gzip'; body = zlib.gzipSync(body); }
                headers['content-length'] = body.length;
                res.writeHead(r.statusCode, headers);
                res.end(body);
            });
        });
        req.pipe(up);
    });
    await new Promise((ok) => proxy.listen(0, '127.0.0.1', ok));
    BASE = `http://127.0.0.1:${proxy.address().port}`;
}
const MIN = Number(process.env.LH_MIN || 95);
// Shared CI runners make the performance score noisy: CI may set a lower bar for it alone.
const MIN_PERF = Number(process.env.LH_MIN_PERF || MIN);
const min = (cat) => (cat === 'performance' ? MIN_PERF : MIN);
const PATHS = (process.env.LH_PATHS || '/,/book,/cars/suv-rental,/locations/destin-fort-walton-beach-airport-vps').split(',');
const OUT = path.resolve(process.env.LH_OUT || 'qa-screenshots/lighthouse.json');
const CATS = ['performance', 'accessibility', 'best-practices', 'seo'];
// Core Web Vitals budget (SEO phase 2): mobile only, the numbers Google ranks on.
const BUDGET = process.env.LH_BUDGET ? JSON.parse(fs.readFileSync(path.resolve(process.env.LH_BUDGET), 'utf8')).mobile : null;

const chrome = await chromeLauncher.launch({ chromePath: chromium.executablePath(), chromeFlags: ['--headless=new', '--no-sandbox'] });
const rows = [];
let failed = false;
for (const p of PATHS) {
    for (const formFactor of ['mobile', 'desktop']) {
        const config = formFactor === 'desktop'
            ? { extends: 'lighthouse:default', settings: { formFactor: 'desktop', screenEmulation: { mobile: false, width: 1440, height: 900, deviceScaleFactor: 1, disabled: false }, throttling: { rttMs: 40, throughputKbps: 10240, cpuSlowdownMultiplier: 1 } } }
            : { extends: 'lighthouse:default' };
        const { lhr } = await lighthouse(BASE + p, { port: chrome.port, onlyCategories: CATS, output: 'json', logLevel: 'error' }, config);
        const scores = Object.fromEntries(CATS.map((c) => [c, Math.round((lhr.categories[c]?.score ?? 0) * 100)]));
        const low = Object.entries(scores).filter(([c, s]) => s < min(c));
        const vitals = { lcp: lhr.audits['largest-contentful-paint']?.numericValue ?? 0, cls: lhr.audits['cumulative-layout-shift']?.numericValue ?? 0, tbt: lhr.audits['total-blocking-time']?.numericValue ?? 0 };
        const over = BUDGET && formFactor === 'mobile' ? Object.entries(BUDGET).filter(([k, max]) => vitals[k] > max).map(([k, max]) => `${k.toUpperCase()} ${k === 'cls' ? vitals[k].toFixed(3) : Math.round(vitals[k]) + 'ms'} > ${max}${k === 'cls' ? '' : 'ms'}`) : [];
        if (low.length || over.length) failed = true;
        const audits = low.length ? Object.values(lhr.audits).filter((a) => a.score !== null && a.score < 0.9 && a.scoreDisplayMode !== 'informative').map((a) => a.id).slice(0, 8) : [];
        rows.push({ path: p, formFactor, ...scores, lcp: lhr.audits['largest-contentful-paint']?.displayValue, cls: lhr.audits['cumulative-layout-shift']?.displayValue, tbt: lhr.audits['total-blocking-time']?.displayValue, overBudget: over, weak: audits });
        console.log(`${low.length || over.length ? '✗' : '✓'} ${formFactor.padEnd(7)} ${p.padEnd(48)} perf ${scores.performance} · a11y ${scores.accessibility} · bp ${scores['best-practices']} · seo ${scores.seo} · LCP ${Math.round(vitals.lcp)}ms CLS ${vitals.cls.toFixed(3)} TBT ${Math.round(vitals.tbt)}ms${over.length ? '  ← over budget: ' + over.join(', ') : ''}${audits.length ? '  ← ' + audits.join(', ') : ''}`);
    }
}
await chrome.kill();
proxy?.close();
fs.mkdirSync(path.dirname(OUT), { recursive: true });
fs.writeFileSync(OUT, JSON.stringify({ base: ORIGIN, gzip: !!proxy, min: MIN, minPerformance: MIN_PERF, at: new Date().toISOString(), rows }, null, 2));
console.log(failed ? 'Some scores are under the target or over the Core Web Vitals budget.' : `Every score meets the target (${MIN}${MIN_PERF !== MIN ? `, performance ${MIN_PERF}` : ''})${BUDGET ? ' and the Core Web Vitals budget' : ''}.`);
process.exit(failed ? 1 : 0);
