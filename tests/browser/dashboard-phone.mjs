// Browser test of the dashboard on a phone (D-12) and after a failed load (AD-08).
// Usage: node tests/browser/dashboard-phone.mjs http://127.0.0.1:8090/
//   BASE serves public/ on a database with the UIU building (schema.sql, seed.sql, uiu-building.sql). Needs Playwright.
//   1. at 375 px the building opens with its floors closed and no room drawn; a floor opens its rooms, a room its switches;
//   2. pressing the open floor closes it again; at 1280 px a floor's rooms are drawn from the start;
//   3. when the figures cannot be loaded, the badge says so and "Try again" brings the page back.
// It changes nothing in the database.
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

const page = await (await browser.newContext({ viewport: { width: 375, height: 800 } })).newPage();
page.setDefaultTimeout(30000);
await page.goto(`${BASE}login.html`);
await page.fill('#email', UIU.email);
await page.fill('#password', UIU.password);
await page.click('#login-form button[type=submit]');
await page.waitForURL(/dashboard/);
await page.locator('#floors .floor').first().waitFor();
const switches = page.getByRole('switch');
const closed = await page.evaluate(() => document.documentElement.scrollHeight);
check(await switches.count() === 0 && closed < 5000, `phone: floors closed, no switch drawn, page ${closed} px high`);

const floor = page.locator('#floors .floor', { hasText: 'Floor 3' }).first();
await floor.click();
const room = page.locator('.room-toggle', { hasText: 'Room 302' });
await room.click();
await page.getByRole('switch', { name: 'AC-302 power', exact: true }).waitFor();
check(true, 'phone: a floor opens its rooms and a room its switches');
await floor.click();
check(await switches.count() === 0, 'phone: the floor closes again');

await page.setViewportSize({ width: 1280, height: 800 });
await page.reload();
await page.getByRole('switch').first().waitFor();
check(true, 'desktop: switches are there from the start');

const dashboardApi = /api\/dashboard\.php/;
await page.route(dashboardApi, (route) => route.fulfill({ status: 500, contentType: 'application/json', body: '{"ok":false,"error":"Test"}' }));
await page.reload();
await page.locator('#message.error').waitFor();
check(!/loading/i.test(await page.locator('main').innerText()), 'failed load: nothing still says "loading"');
const again = page.getByRole('button', { name: 'Try again' });
check(await again.count() === 1, 'failed load: Try again is offered');
await page.unroute(dashboardApi);
if (await again.count() === 1) {
  await again.click();
  await page.getByRole('switch').first().waitFor();
  check(!await again.isVisible(), 'Try again brings the page back');
}

await browser.close();
if (problems.length > 0) process.exit(1);
