// Browser test of the power-cut drill in the dashboard's Energy flow card.
// Usage: node tests/browser/power-cut.mjs http://127.0.0.1:8090/
//   BASE serves public/ on a database with the UIU building (schema.sql, seed.sql, uiu-building.sql). Needs Playwright.
//   1. before a cut the card compares "everything stays on" with "only what matters", and offers to start one;
//   2. a cut turns the card red, the drawing says "power cut", and the server rack is among what stays on;
//   3. a device can be kept on for the next cut, and the grid comes back;
//   4. on a phone, in both themes, nothing is wider than the screen.
// It starts and ends a power cut and sets one device's choice back again.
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
const UIU = { email: 'uiu@ecosync.local', password: process.env.UIU_PASSWORD ?? 'EcoSync@2026' };
const problems = [];
const check = (ok, what) => { console.log(`${ok ? 'ok  ' : 'FAIL'} ${what}`); if (!ok) problems.push(what); };
const browser = await chromium.launch();

const signIn = async (options) => {
  const page = await (await browser.newContext(options)).newPage();
  page.setDefaultTimeout(30000);
  await page.goto(`${BASE}login.html`);
  await page.fill('#email', UIU.email);
  await page.fill('#password', UIU.password);
  await page.click('#login-form button[type=submit]');
  await page.waitForURL(/dashboard/);
  await page.locator('#power-cut').waitFor();
  return page;
};

const page = await signIn({ viewport: { width: 1280, height: 900 } });
const button = page.locator('#power-cut-button');
check(await page.locator('#power-cut-times dt').count() === 2, 'before a cut: two times to compare');
check(await button.innerText() === 'Start a power cut', 'the button offers a cut');

await page.locator('#power-cut-summary').click();
const keep = page.locator('#power-cut-off button').first();
const name = (await keep.getAttribute('aria-label')).replace('Keep it on: ', '');
await keep.click();
const letGo = page.getByRole('button', { name: `Let it go off: ${name}` });
await letGo.waitFor();
check(true, `${name} is now kept on`);
await letGo.click();
await page.getByRole('button', { name: `Keep it on: ${name}` }).waitFor();
check(true, 'and may go off again');

await button.click();
await page.locator('#power-cut.down').waitFor();
check(/^Power cut since \d\d:\d\d/.test(await page.locator('#power-cut-line').innerText()), 'the cut says since when');
await page.waitForFunction(() => document.getElementById('ev-grid').textContent === 'power cut');
check(true, 'the drawing shows the grid is gone');
check((await page.locator('#power-cut-on').innerText()).includes('Server Rack'), 'the server rack stays on');
check(/^Power cut in .+ since \d\d:\d\d/.test(await page.locator('#power-cut-top').innerText()) && await page.locator('#banner').isHidden(), 'the top of the page says it too, instead of the grid carbon');
for (const [what, answer] of [['a lost request', (r) => r.abort()], ['an error page of the server', (r) => r.fulfill({ status: 500, contentType: 'text/html', body: '<h1>500</h1>' })]]) {
  await page.route(/api\/(energy|power-cut)\.php/, answer);
  const failed = page.waitForEvent('requestfinished', { predicate: (r) => /api\/energy/.test(r.url()), timeout: 8000 }).catch(() => {});
  await page.click('#refresh');
  await Promise.race([failed, page.waitForEvent('requestfailed', (r) => /api\/energy/.test(r.url())).catch(() => {})]);
  await page.waitForTimeout(2500);
  check(await page.locator('#energy').isVisible() && await page.locator('#power-cut.down').isVisible(), `${what} does not take the cards away`);
  await page.unroute(/api\/(energy|power-cut)\.php/);
}

for (const theme of ['light', 'dark']) {
  const phone = await signIn({ viewport: { width: 375, height: 800 }, colorScheme: theme });
  const wider = await phone.evaluate(() => document.documentElement.scrollWidth - innerWidth);
  check(wider <= 0, `phone, ${theme}: nothing is wider than the screen`);
  await phone.close();
}

await button.click();
await page.locator('#power-cut:not(.down)').waitFor();
check(await button.innerText() === 'Start a power cut', 'the grid is back');

await browser.close();
if (problems.length) { console.log(`${problems.length} problem(s)`); process.exit(1); }
console.log('all passed');
