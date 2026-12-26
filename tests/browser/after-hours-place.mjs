// Browser test: the working hours on the page belong to the place that is selected.
// Usage: node tests/browser/after-hours-place.mjs http://127.0.0.1:8090/
//   BASE serves public/ on a seeded database (schema.sql, seed.sql). Needs Playwright.
//   A second place is added to the answers in the browser only, and the first place answers late: its hours must
//   not appear under the name of the second. It changes nothing in the database.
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
const browser = await chromium.launch();
const page = await (await browser.newContext()).newPage();
page.setDefaultTimeout(30000);
await page.goto(`${BASE}login.html`);
await page.fill('#email', 'uiu@ecosync.local');
await page.fill('#password', process.env.UIU_PASSWORD ?? 'EcoSync@2026');
await page.click('#login-form button[type=submit]');
await page.waitForURL(/dashboard/);

const answer = async (path) => (await page.request.get(BASE + path)).json();
const sites = await answer('api/sites.php');
const own = sites.data[0].id;
const hours = await answer(`api/after-hours.php?site_id=${own}`);
const other = 999999;
let late = 0;
await page.route('**/api/sites.php', (r) => r.fulfill({ json: { ...sites, data: [sites.data[0], { ...sites.data[0], id: other, name: 'Second place' }] } }));
await page.route('**/api/after-hours.php?site_id=*', async (r) => {
  const id = Number(new URL(r.request().url()).searchParams.get('site_id'));
  if (id === own) await new Promise((done) => setTimeout(done, late));
  await r.fulfill({ json: { ...hours, data: { ...hours.data, site_id: id, work_start: id === own ? '08:00' : '11:00' } } });
});
await page.goto(`${BASE}zones.html#times`);
await page.locator('#work-start').waitFor();
await page.waitForFunction(() => document.getElementById('work-start').value === '08:00');
late = 1500;
await page.selectOption('#after-hours-site', String(other));
await page.selectOption('#after-hours-site', String(own)); // answers after 1.5 seconds
await page.selectOption('#after-hours-site', String(other)); // answers at once
await page.waitForTimeout(2500);
const shown = await page.inputValue('#work-start');
await browser.close();
if (shown !== '11:00') {
  console.error(`FAIL the second place is selected, but the page shows the first place's hours (${shown})`);
  process.exit(1);
}
console.log('ok   the page shows the hours of the selected place');
