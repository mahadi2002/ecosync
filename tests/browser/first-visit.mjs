// Browser test of what a new visitor meets first: the start page's header and the Eco Board after a quiet time.
// Usage: node tests/browser/first-visit.mjs http://127.0.0.1:8090/ [folder for pictures]
//   BASE serves public/. No database needed: the Eco Board's answer is made here. Needs Playwright with Chromium.
//   1. from 320 to 1280 px the start page has no sideways scroll, and Menu (or the section links) is on the screen;
//   2. the first answer has no air and weather (the server asks for them after it): the board says they are on their way
//      and shows them within a few seconds, not after the 15 s refresh;
//   3. a source that is slow is waited for, and one that is down ends in "No ... right now" without endless asking.
import { createRequire } from 'node:module';
import { execSync } from 'node:child_process';
import { mkdirSync } from 'node:fs';
import { join } from 'node:path';

let chromium;
try {
  ({ chromium } = await import('playwright'));
} catch {
  ({ chromium } = createRequire(join(execSync('npm root -g').toString().trim(), 'x.js'))('playwright'));
}

const BASE = (process.argv[2] ?? 'http://127.0.0.1:8090/').replace(/\/?$/, '/');
const PICTURES = process.argv[3] ?? null;
if (PICTURES) mkdirSync(PICTURES, { recursive: true });
const problems = [];
const check = (ok, what) => { if (!ok) problems.push(what); console.log(`${ok ? 'ok  ' : 'FAIL'} ${what}`); };
const picture = (page, name) => (PICTURES ? page.screenshot({ path: join(PICTURES, `${name}.png`) }) : null);
const browser = await chromium.launch();

async function header() {
  const page = await browser.newPage();
  page.on('pageerror', (e) => problems.push(`page error: ${e.message}`));
  await page.goto(`${BASE}home.html`);
  await page.evaluate(() => document.fonts.ready);
  for (const width of [320, 360, 379, 380, 390, 412, 420, 421, 430, 480, 500, 540, 600, 620, 621, 640, 700, 768, 820, 900, 901, 1024, 1280]) {
    await page.setViewportSize({ width, height: 800 });
    const seen = await page.evaluate(() => {
      const shown = [...document.querySelectorAll('.home-head a, .home-head button, .home-head summary')].filter((e) => e.checkVisibility() && !e.closest('.home-menu nav'));
      return {
        wide: document.documentElement.scrollWidth - document.documentElement.clientWidth,
        off: shown.filter((e) => { const r = e.getBoundingClientRect(); return r.left < 0 || r.right > document.documentElement.clientWidth + 0.5; }).map((e) => e.textContent.trim() || e.getAttribute('aria-label')),
        ways: shown.some((e) => e.tagName === 'SUMMARY') || shown.some((e) => e.textContent === 'How it works'),
      };
    });
    check(seen.wide <= 0 && seen.off.length === 0 && seen.ways, `start page at ${width} px: nothing off the screen${seen.off.length ? ` (${seen.off.join(', ')}; ${seen.wide} px too wide)` : ''}`);
    if ([390, 430, 500, 768].includes(width)) await picture(page, `home-${width}`);
  }
  await page.setViewportSize({ width: 500, height: 800 });
  await page.locator('.home-menu summary').click();
  const link = page.locator('.home-menu nav a', { hasText: 'Create account' });
  const box = await link.boundingBox();
  check(box !== null && box.x >= 0 && box.x + box.width <= 500, 'start page at 500 px: Menu opens on the screen and has Create account');
  await picture(page, 'home-500-menu');
  await page.close();
}

const NONE = { status: 'NO_DATA' };
const OLD = { air: { status: 'STALE', us_aqi: null, pm2_5: null, pm10: null, hourly: [], fetched_at: '2026-12-29 09:48:00' }, weather: { status: 'STALE', solar_w_m2: null, temperature_c: null, cloud_cover_pct: null, forecast: [], fetched_at: '2026-12-29 09:48:00' } };
const NEW = {
  air: { status: 'LIVE', us_aqi: 196, category: { key: 'unhealthy', label: 'Unhealthy' }, pm2_5: 93, pm10: 94, hourly: [], observed_at: '2026-12-29T21:00', fetched_at: '2026-12-29 21:07:00' },
  weather: { status: 'LIVE', solar_w_m2: 0, temperature_c: 20.4, cloud_cover_pct: 0, forecast: [], fetched_at: '2026-12-29 21:07:00' },
};
const answer = (outside) => JSON.stringify({ ok: true, data: {
  mode: 'simulation', generated_at: '2026-12-29 21:07:00', building_time: '2026-12-17 23:59:59', active_load_kw: 6.98, devices_on: 182, devices_total: 1312,
  load_now: [], load_today: [], zones_occupied: 0, zones_total: 173, leaderboard: [], indoor_pm2_5: null, carbon: NONE,
  saved_kwh: null, saved_co2_kg: null, saved_bdt: null, saved_at: null, held_back_kwh: 0, ...outside,
} });

/** The board with a source whose readings arrive after `readyMs` (never: Infinity), counted from the first ask. */
async function board(name, before, readyMs, look) {
  const page = await browser.newPage({ viewport: { width: 1280, height: 800 } });
  page.on('pageerror', (e) => problems.push(`page error: ${e.message}`));
  const asks = [];
  await page.route(/api\/public\/ecoboard\.php/, (route) => {
    asks.push(Date.now());
    const ready = Date.now() - asks[0] >= readyMs;
    return route.fulfill({ contentType: 'application/json', headers: { 'Cache-Control': 'public, max-age=15' }, body: answer(ready ? NEW : before) });
  });
  await page.goto(`${BASE}ecoboard.html`);
  await page.locator('#air-advice', { hasText: 'Getting the latest outdoor air reading.' }).waitFor({ timeout: 3000 });
  check((await page.locator('#sun-sub').textContent()) === 'Getting the latest weather.', `${name}: the board says air and weather are on their way`);
  check(!(await page.locator('#air-meta').textContent()).includes('failing'), `${name}: it does not call that a failure`);
  await picture(page, `board-${name}-first`);
  await look(page, asks);
  await picture(page, `board-${name}-then`);
  await page.close();
}
const arrives = (name, limit) => async (page, asks) => {
  await page.waitForFunction(() => document.getElementById('aqi-chip').textContent === 'Unhealthy', null, { timeout: 14000 }).catch(() => {});
  const took = Date.now() - asks[0];
  check(took < limit && (await page.locator('#sun-sub').textContent()).startsWith('20.4 °C'), `${name}: both are shown after ${(took / 1000).toFixed(1)} s`);
  const count = asks.length;
  await page.waitForTimeout(3500);
  check(asks.length === count, `${name}: no more quick asking after that`);
};
const givesUp = async (page, asks) => {
  await page.locator('#air-advice', { hasText: 'No outdoor air reading right now.' }).waitFor({ timeout: 13000 });
  check((await page.locator('#sun-sub').textContent()) === 'No weather reading right now.', 'down: the board says there is no reading');
  await page.waitForTimeout(3000);
  check(asks.length <= 5, `down: it asked ${asks.length} times`);
};

await Promise.all([
  header(),
  board('empty', { air: NONE, weather: NONE }, 1500, arrives('empty', 3500)),
  board('old', OLD, 1500, arrives('old', 3500)),
  board('slow', OLD, 6000, arrives('slow', 12000)),
  board('down', OLD, Infinity, givesUp),
]);

await browser.close();
if (problems.length) { console.error(`\n${problems.length} problem(s):\n- ${problems.join('\n- ')}`); process.exit(1); }
console.log('\nAll checks passed.');
