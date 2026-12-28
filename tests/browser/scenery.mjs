// Browser test of the pictures in the empty sides of the signed-in pages (scenery.js).
// Usage: node tests/browser/scenery.mjs http://127.0.0.1:8090/
//   BASE serves public/ on a seeded database. Needs Playwright with Chromium. It changes no data.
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
const PASS = process.env.SA_PASSWORD ?? 'EcoSync@2026';
const problems = [];
const check = (ok, what) => { if (!ok) problems.push(what); console.log(`${ok ? 'ok  ' : 'FAIL'} ${what}`); };
const browser = await chromium.launch();

async function signIn(email, options = {}) {
  const page = await (await browser.newContext({ viewport: { width: 1590, height: 725 }, ...options })).newPage();
  page.setDefaultTimeout(12000);
  // A page left before its view transition ended says so; that is the test's own speed.
  page.on('pageerror', (e) => { if (!/ViewTransition|Transition was/.test(e.message)) problems.push(`page error: ${e.message}`); });
  await page.goto(`${BASE}login.html`);
  await page.fill('#email', email);
  await page.fill('#password', PASS);
  await page.click('#login-form button[type=submit]');
  await page.waitForURL(/dashboard|users/);
  return page;
}
// The near drawings stay in the empty sides, the far ones cover the whole width, and nothing takes clicks or scrolls the page.
const look = (page) => page.evaluate(() => {
  const main = document.querySelector('main').getBoundingClientRect();
  const layer = document.querySelector('.scenery');
  const [left, right, road] = ['.sc-source', '.sc-building', '.sc-road'].map((s) => document.querySelector(s)?.getBoundingClientRect());
  const wide = document.documentElement.clientWidth;
  return { shown: !!layer && getComputedStyle(layer).display !== 'none', near: !!left,
    clear: !left || ([...document.querySelectorAll('.sc-source > :not(.sc-sun, .sc-moon, .sc-run)')].every((e) => e.getBoundingClientRect().right <= main.left + 25) && right.left >= main.right - 45),
    full: !!road && road.width >= wide - 1 && layer.getBoundingClientRect().height >= innerHeight - 1,
    line: document.querySelector('.sc-grid .sc-wire')?.getBoundingClientRect().width ?? 0, sideways: document.documentElement.scrollWidth - innerWidth,
    hidden: layer?.getAttribute('aria-hidden') === 'true' && getComputedStyle(layer).pointerEvents === 'none',
    filled: document.documentElement.getBoundingClientRect().height >= innerHeight };
});

await Promise.all([
  (async () => {
    const page = await signIn('uiu@ecosync.local');
    for (const file of ['dashboard', 'zones', 'reports', 'weekly', 'monthly', 'yearly', 'planner', 'alerts', 'rules', 'problems', 'account', 'setup']) {
      await page.goto(`${BASE}${file}.html`);
      await page.locator('.scenery').waitFor({ state: 'attached' });
      const o = await look(page);
      check(o.shown && o.near && o.clear && o.full && o.hidden && o.filled && o.sideways <= 0, `${file}: the picture fills the display, the near part is clear of the content`);
    }
    for (const [width, height] of [[1920, 950], [1440, 800], [1400, 700]]) {
      await page.setViewportSize({ width, height });
      await page.waitForTimeout(500);
      const o = await look(page);
      check(o.near && o.clear && o.full && o.line > width * 0.7 && o.sideways <= 0, `${width}x${height}: drawn again for the new size, the power line crosses the screen`);
    }
    await page.setViewportSize({ width: 1366, height: 700 });
    await page.waitForTimeout(500);
    const small = await look(page);
    check(small.full && !small.near && small.line >= 1366, '1366 px: only the far part, from edge to edge');
    await page.setViewportSize({ width: 1590, height: 725 });
    await page.emulateMedia({ media: 'print' });
    check(!(await look(page)).shown, 'not printed');
  })(),
  (async () => {
    const page = await signIn('superadmin@ecosync.local', { colorScheme: 'dark', viewport: { width: 1590, height: 725 } });
    await page.goto(`${BASE}users.html`);
    await page.locator('.scenery').waitFor({ state: 'attached' });
    const o = await look(page);
    check(o.near && o.clear && o.full && o.sideways <= 0, 'users (wider page): clear of the content');
    check(await page.locator('.sc-moon').isVisible() && !(await page.locator('.sc-sun').isVisible()), 'the dark theme has a moon instead of the sun');
  })(),
  (async () => {
    const page = await signIn('uiu@ecosync.local', { viewport: { width: 390, height: 844 } });
    await page.locator('.scenery').waitFor({ state: 'attached' });
    const phone = await look(page);
    check(phone.full && !phone.near && phone.sideways <= 0 && await page.evaluate(() => document.querySelector('.scenery svg').getAnimations({ subtree: true }).length) === 0, 'a phone shows the far part, standing still');
    const calm = await signIn('uiu@ecosync.local', { reducedMotion: 'reduce' });
    await calm.locator('.scenery').waitFor({ state: 'attached' });
    check(await calm.evaluate(() => document.querySelector('.scenery').getAnimations({ subtree: true }).length) === 0, 'with less motion asked for, the picture stands still');
  })(),
]);

await browser.close();
if (problems.length) { console.error(`\n${problems.length} problem(s):\n- ${problems.join('\n- ')}`); process.exit(1); }
console.log('\nAll checks passed.');
