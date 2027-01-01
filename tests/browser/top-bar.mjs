// Browser test of the top bar: one row at every width, the wire under the page you are on, the account card with
// Sign out, and the Refresh button's turn and tick.
// Usage: node tests/browser/top-bar.mjs http://127.0.0.1:8090/ [email] [password]
//   BASE serves public/ with the seeded database. Needs Playwright with Chromium.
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
const EMAIL = process.argv[3] ?? 'uiu@ecosync.local';
const PASSWORD = process.argv[4] ?? process.env.QA_PASS ?? '';
const problems = [];
const check = (ok, what) => { if (!ok) problems.push(what); console.log(`${ok ? 'ok  ' : 'FAIL'} ${what}`); };
const browser = await chromium.launch();
const context = await browser.newContext({ viewport: { width: 1440, height: 860 } });
const page = await context.newPage();
page.on('pageerror', (e) => problems.push(`page error: ${e.message}`));
await page.goto(`${BASE}login.html`);
await page.fill('#email', EMAIL);
await page.fill('#password', PASSWORD);
await page.click('#login-form button[type=submit]');
await page.waitForURL((u) => !/login/.test(u.pathname));
await page.goto(`${BASE}setup.html`);
await page.waitForFunction(() => document.getElementById('who').textContent.trim() !== '');

for (const width of [1920, 1440, 1271, 1270, 768, 390, 320]) {
  await page.setViewportSize({ width, height: 860 });
  const bar = await page.evaluate(() => ({ height: document.querySelector('.topbar').offsetHeight, side: document.documentElement.scrollWidth - innerWidth }));
  check(bar.height <= 70 && bar.side <= 0, `${width} px: one row (${bar.height} px high), nothing to the side (${bar.side})`);
}
await page.setViewportSize({ width: 1440, height: 860 });

const wire = await page.evaluate(() => {
  const link = document.querySelector('.nav a[aria-current]');
  const line = getComputedStyle(link, '::after');
  const a = link.getBoundingClientRect();
  return { name: link.textContent.trim(), gap: Math.abs(a.bottom + parseFloat(line.height) - document.querySelector('.topbar').getBoundingClientRect().bottom), run: line.animationName };
});
check(wire.name === 'Rooms' && wire.gap <= 2, `the wire runs along the bar up to ${wire.name}`);
check(wire.run === 'nav-run', 'the current runs');

check(await page.locator('#logout').isHidden(), 'Sign out waits in the account card');
await page.click('#profile');
check(await page.locator('#logout').isVisible() && await page.getByRole('link', { name: 'My account' }).isVisible(), 'the card shows My account and Sign out');
await page.keyboard.press('Escape');
check(await page.locator('#profile-card').isHidden(), 'Escape closes the card');

await page.goto(`${BASE}dashboard.html`);
await page.waitForTimeout(800);
await page.click('#refresh');
check(await page.locator('#refresh.is-loading').count() === 1, 'Refresh turns while it loads');
check(await page.waitForSelector('#refresh.is-done', { timeout: 15000 }).then(() => true, () => false), 'and shows a tick when it is done');
check(await page.getByRole('button', { name: 'Refresh' }).count() === 1, 'its name stays Refresh');

await page.setViewportSize({ width: 390, height: 860 });
await page.click('#menu-toggle');
check(await page.locator('#logout').isVisible(), 'on a phone the open menu shows Sign out at once');
await page.click('#logout');
check(await page.waitForURL(/login|\/$|home/, { timeout: 8000 }).then(() => true, () => false), 'Sign out signs out');

await browser.close();
if (problems.length) { console.error(`\n${problems.length} problem(s):\n- ${problems.join('\n- ')}`); process.exit(1); }
console.log('\nAll checks passed.');
