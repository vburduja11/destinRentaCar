// Share cards (Open Graph / Twitter, 1200×630) for every public page: screenshots /_share/{key} from a local
// server and writes public/images/og/{key}.jpg. Re-run after changing prices, places or titles.
//   node scripts/share-images.mjs   (APP_URL, default the :8010 server)
import { chromium } from 'playwright';
import fs from 'node:fs';
import path from 'node:path';

const BASE = (process.env.APP_URL || 'http://127.0.0.1:8010').replace(/\/$/, '');
const OUT = path.resolve('public/images/og');
fs.mkdirSync(OUT, { recursive: true });

const keys = await (await fetch(`${BASE}/_share`)).json();
const browser = await chromium.launch();
const page = await browser.newPage({ viewport: { width: 1200, height: 630 }, deviceScaleFactor: 1 });
for (const key of keys) {
    await page.goto(`${BASE}/_share/${key}`, { waitUntil: 'networkidle' });
    await page.evaluate(() => document.fonts.ready);
    await page.screenshot({ path: path.join(OUT, `${key}.jpg`), type: 'jpeg', quality: 82, clip: { x: 0, y: 0, width: 1200, height: 630 } });
    console.log(`  ${key}.jpg`);
}
await browser.close();
console.log(`${keys.length} share cards in public/images/og`);
