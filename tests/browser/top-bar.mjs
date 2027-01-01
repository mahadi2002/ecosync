// Browser test of the top bar: one row at every width, the page you are on, the day under the menu, the account card
// with Sign out, and the Refresh button's turn and tick.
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

for (const width of [1920, 1440, 1101, 1100, 768, 390, 320]) {
  await page.setViewportSize({ width, height: 860 });
  const bar = await page.evaluate(() => ({ height: document.querySelector('.topbar').offsetHeight, side: document.documentElement.scrollWidth - innerWidth }));
  check(bar.height <= 64 && bar.side <= 0, `${width} px: one row (${bar.height} px high), nothing to the side (${bar.side})`);
}
await page.setViewportSize({ width: 1440, height: 860 });

const current = page.locator('.nav a[aria-current]');
check((await current.innerText()).trim() === 'Rooms' && await current.evaluate((a) => parseFloat(getComputedStyle(a, '::after').height) === 2), 'Rooms is underlined on a page that belongs to it');
check((await page.locator('.here-bar').innerText()).replace(/\s+/g, ' ').includes('Set up a place') && await page.locator('.here-bar').isVisible(), 'the path to the page stands above its title');
await page.evaluate(() => window.scrollTo(0, 400));
check(await page.evaluate(() => document.querySelector('.topbar').getBoundingClientRect().top) === 0, 'the bar stays while the page scrolls');

check(await page.locator('#logout').isHidden(), 'Sign out waits in the account card');
await page.click('#profile');
check(await page.locator('#logout').isVisible() && await page.getByRole('link', { name: 'My account' }).isVisible(), 'the card shows My account and Sign out');
await page.keyboard.press('Escape');
check(await page.locator('#profile-card').isHidden(), 'Escape closes the card');

await page.goto(`${BASE}dashboard.html`);
await page.waitForFunction(() => document.getElementById('day-kw').textContent !== '');
const ride = page.getByRole('slider', { name: 'Power in use over the day' });
check(/^Now, \d\d:\d\d: [\d.]+ kW/.test(await ride.getAttribute('aria-valuetext')), `the day says ${await ride.getAttribute('aria-valuetext')}`);
const area = await ride.boundingBox();
await page.mouse.move(area.x + 1, area.y + 30);
check((await page.locator('#day-when').innerText()).startsWith('At 00:00'), 'pointing at the left end reads midnight');
await page.mouse.move(area.x + 1, area.y + 300);
check((await page.locator('#day-when').innerText()).startsWith('Now'), 'and now comes back when the pointer leaves');
await ride.focus();
await page.keyboard.press('Home');
await page.keyboard.press('ArrowRight');
check((await ride.getAttribute('aria-valuetext')).startsWith('00:10'), 'the arrow keys go in steps of ten minutes');
await page.waitForFunction(() => document.getElementById('updated').textContent !== '');
await page.waitForLoadState('networkidle'); // before the page has started, Refresh opens it anew instead
await page.click('#refresh');
check(await page.locator('#refresh.is-loading').count() === 1, 'Refresh turns while it loads');
check(await page.waitForSelector('#refresh.is-done', { timeout: 15000 }).then(() => true, () => false), 'and shows a tick when it is done');
check(await page.getByRole('button', { name: 'Refresh' }).count() === 1, 'its name stays Refresh');

for (const time of ['00:00', '23:59']) {
  await page.route('**/api/day.php', async (route) => {
    const answer = await route.fetch();
    const body = await answer.json();
    body.data.time = time;
    await route.fulfill({ response: answer, json: body });
  });
  await page.reload();
  await page.waitForSelector('.day-dot', { state: 'attached' });
  const cut = await page.evaluate(() => {
    const dot = document.querySelector('.day-dot').getBoundingClientRect();
    const box = document.querySelector('#day-ride svg').getBoundingClientRect();
    return Math.max(box.left - dot.left, dot.right - box.right);
  });
  check(cut <= 0.1, `at ${time} the whole white dot is inside the bar`);
  await page.unroute('**/api/day.php');
}

await page.setViewportSize({ width: 390, height: 860 });
check(await page.locator('#page-name').innerText() === 'Dashboard', 'on a phone the bar names the page');
await page.click('#menu-toggle');
check(await page.locator('#logout').isVisible(), 'on a phone the open menu shows Sign out at once');
await page.click('#logout');
check(await page.waitForURL(/login|\/$|home/, { timeout: 8000 }).then(() => true, () => false), 'Sign out signs out');

await browser.close();
if (problems.length) { console.error(`\n${problems.length} problem(s):\n- ${problems.join('\n- ')}`); process.exit(1); }
console.log('\nAll checks passed.');
