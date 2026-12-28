// Browser test of the changing text beside the sign-in card (auth-story.js).
// Usage: node tests/browser/auth-story.mjs http://127.0.0.1:8090/
//   BASE serves public/. The Eco Board figures are answered by this test, so no database content matters.
import { createRequire } from 'node:module';
import { execSync } from 'node:child_process';
import { join } from 'node:path';

let chromium;
try {
  ({ chromium } = await import('playwright'));
} catch {
  ({ chromium } = createRequire(join(execSync('npm root -g').toString().trim(), 'x.js'))('playwright'));
}

const BASE = (process.argv[2] ?? 'http://127.0.0.1:8090/').replace(/\/?$/, '/');
const SHOTS = process.env.SHOTS; // a folder for pictures, optional
const FULL = { saved_kwh: 43.208, saved_co2_kg: 25.73, saved_bdt: 615.65, held_back_kwh: 20.4, devices_total: 1312, zones_total: 173,
  air: { status: 'LIVE', us_aqi: 195, pm2_5: 105.7, category: { label: 'Unhealthy' } }, weather: { status: 'LIVE', temperature_c: 24.1, solar_w_m2: 512 } };
const problems = [];
const check = (ok, what) => { if (!ok) problems.push(what); console.log(`${ok ? 'ok  ' : 'FAIL'} ${what}`); };
const browser = await chromium.launch();

async function open(board, { size = { width: 1280, height: 800 }, file = 'login.html', ...options } = {}) {
  const page = await (await browser.newContext({ viewport: size, ...options })).newPage();
  page.setDefaultTimeout(12000);
  page.on('pageerror', (e) => problems.push(`page error: ${e.message}`));
  await page.route('**/api/public/ecoboard.php', (route) => (board ? route.fulfill({ json: { ok: true, data: board } }) : route.abort()));
  await page.goto(BASE + file);
  await page.locator('.story-dots').waitFor({ state: 'attached' });
  return page;
}
const headline = (page) => page.locator('.story.is-on .auth-headline').textContent();
const headlines = (page) => page.locator('.story .auth-headline').allTextContents();

await Promise.all([
  (async () => {
    const page = await open(FULL);
    const all = await headlines(page);
    check(all.length === 6 && all.includes('43.21 kWh saved in a single day.') && all.includes('The air outside: AQI 195, unhealthy.'), 'six messages, with the figures of the Eco Board');
    const first = await headline(page);
    await page.waitForTimeout(1000); // the card's own entrance
    const top = (await page.locator('#login').boundingBox()).y;
    const stage = await page.locator('.story-stage').boundingBox();
    await page.waitForFunction((old) => document.querySelector('.story.is-on .auth-headline').textContent !== old, first);
    const seconds = await page.evaluate(() => parseFloat(getComputedStyle(document.querySelector('.story-dot[aria-current] span'), '::after').animationDuration));
    check(seconds === 5, `the text changes by itself, every ${seconds} seconds`);
    check((await page.locator('.story-stage').boundingBox()).height === stage.height && (await page.locator('#login').boundingBox()).y === top, 'nothing moves when it changes');
    check(await page.locator('.as-note text').textContent() !== 'Watching every room', 'the note in the scene follows the text');
    await page.hover('.story-stage');
    const held = await headline(page);
    await page.waitForTimeout(6500);
    check(await headline(page) !== held, 'it goes on while the pointer rests on the text');
  })(),
  (async () => {
    const page = await open(FULL);
    for (let i = 0; i < 6; i += 1) {
      await page.locator('.story-dot').nth(i).click();
      await page.waitForTimeout(700);
      if (SHOTS) await page.screenshot({ path: `${SHOTS}/st${i}.png` });
    }
    const picked = await headline(page);
    await page.waitForTimeout(6500);
    check(await headline(page) !== picked, 'after a dot is pressed, the text goes on by itself');
    await page.keyboard.press('Shift+Tab');
    const reading = await headline(page);
    await page.waitForTimeout(6500);
    check(await headline(page) === reading, 'it waits while the keyboard is on the dots');
    check(await page.locator('.story:not(.is-on)').first().isHidden(), 'the other messages are hidden from everybody, also screen readers');
  })(),
  (async () => {
    const page = await open(FULL, { reducedMotion: 'reduce' });
    const first = await headline(page);
    await page.waitForTimeout(6500);
    check(await headline(page) === first, 'with less motion asked for, nothing changes by itself');
    await page.locator('.story-dot').nth(2).click();
    check(await headline(page) !== first, '... but the dots still work');
  })(),
  (async () => {
    const offline = await open(null);
    const texts = await headlines(offline);
    check(texts.length === 3 && !texts.some((t) => /\d/.test(t)), 'without the figures, only messages without figures are shown');
    const stale = await open({ ...FULL, saved_kwh: null, air: { ...FULL.air, status: 'STALE' } });
    check((await headlines(stale)).length === 4, 'an old air reading or a missing saving leaves its message out');
  })(),
  (async () => {
    for (const [width, height] of [[1920, 1080], [1366, 650], [1024, 768], [820, 1180], [390, 844], [360, 640], [320, 568]]) {
      for (const file of ['login.html', 'signup.html']) {
        const page = await open(FULL, { size: { width, height }, file });
        const [high, wide] = await page.evaluate(() => [document.documentElement.scrollHeight - innerHeight, document.documentElement.scrollWidth - innerWidth]);
        const plain = await page.evaluate(() => { document.querySelector('.auth-intro').replaceChildren(); return document.documentElement.scrollHeight - innerHeight; });
        check(wide <= 0 && high <= Math.max(0, plain), `${width}x${height} ${file}: no scrolling because of the text (${high}, ${plain} without it)`);
        await page.context().close();
      }
    }
  })(),
]);

await browser.close();
if (problems.length) { console.error(`\n${problems.length} problem(s):\n- ${problems.join('\n- ')}`); process.exit(1); }
console.log('\nAll checks passed.');
