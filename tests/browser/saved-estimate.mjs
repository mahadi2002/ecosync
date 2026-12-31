// Browser test of the estimated savings on the dashboard card and on Reports.
// Usage: OWNER_EMAIL=... OWNER_PASSWORD=... node tests/browser/saved-estimate.mjs http://127.0.0.1:8090/ [folder for pictures]
//   The account owns a place that is not the UIU building. The answers of the API are given here, except in step 1.
//   1. the server's own answer reaches both pages;
//   2. the card and the table show the figures, and a name with HTML in it stays text;
//   3. a place where nothing was switched off says so; an error leaves no empty panel;
//   4. on a laptop, a 375 and a 320 px phone, in both themes, nothing is wider than the screen.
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
const problems = [];
const check = (ok, what) => { console.log(`${ok ? 'ok  ' : 'FAIL'} ${what}`); if (!ok) problems.push(what); };
const row = (by, n, kwh, bdt, kg) => ({ by, switch_offs: n, kwh, bdt, co2_kg: kg });
const some = {
  cap_minutes: 60,
  totals: { kwh: 12.4, bdt: 99.2, co2_kg: 6.82, switch_offs: 58 },
  places: [
    { site_id: 2, name: '<b>Mirpur</b> flat', month: '2027-01', kwh: 12.4, bdt: 99.2, co2_kg: 6.82, switch_offs: 58, price_note: 'BDT 8.00 per kWh (average home price)', by: [row('RULE', 40, 9.1, 72.8, 5.005), row('SCHEDULE', 17, 3.0, 24.0, 1.65), row('EVERYONE_LEFT', 1, 0.3, 2.4, 0.165)] },
    { site_id: 3, name: 'Shop', month: '2027-01', kwh: 0, bdt: 0, co2_kg: 0, switch_offs: 0, price_note: 'BDT 13.82 per kWh', by: [] },
  ],
};
const browser = await chromium.launch();
const context = await browser.newContext({ viewport: { width: 1280, height: 900 }, colorScheme: 'light' });
const first = await context.newPage();
await first.goto(`${BASE}login.html`);
await first.fill('#email', process.env.OWNER_EMAIL);
await first.fill('#password', process.env.OWNER_PASSWORD);
await first.click('#login-form button[type=submit]');
await first.waitForURL(/dashboard/);
const session = await context.storageState();

const open = async (path, { width = 1280, height = 900, scheme = 'light', answer = some, status = 200 } = {}) => {
  const page = await (await browser.newContext({ viewport: { width, height }, colorScheme: scheme, storageState: session })).newPage();
  page.on('pageerror', (e) => check(false, `script error: ${e.message}`));
  if (answer) await page.route('**/api/estimated-savings.php*', (r) => r.fulfill({ status, json: status === 200 ? { ok: true, data: answer } : { ok: false, error: 'Broken' } }));
  await page.goto(BASE + path);
  return page;
};
const has = (page, text) => page.waitForFunction(([id, t]) => document.getElementById(id)?.innerText.includes(t), text, { timeout: 15000 }).then(() => true, () => false);

const real = await (await context.request.get(`${BASE}api/estimated-savings.php`)).json();
console.log('     the server says', JSON.stringify(real.data.totals));
let page = await open('dashboard.html', { answer: null });
check(await has(page, ['kpi-saved', `${real.data.totals.kwh.toFixed(2)} kWh`]), 'the card shows the figure of the server');
page = await open('reports.html', { answer: null });
check(await has(page, ['saved-list', real.data.places[0].name]), 'Reports lists the place');
if (process.argv[3]) await page.screenshot({ path: join(process.argv[3], 'saved-real.png'), fullPage: true });

page = await open('dashboard.html');
check(await has(page, ['kpi-saved', '12.40 kWh']) && await has(page, ['kpi-saved-sub', 'About BDT 99.20 and 6.82 kg CO2']), 'the card says kWh, BDT and CO2');
check((await page.locator('#kpi-saved-title').innerText()).includes('estimate'), 'and that it is an estimate');
await page.click('#kpi-saved-sub a');
await page.waitForURL(/reports\.html#saved/);
page = await open('reports.html');
check(await has(page, ['saved-list', '<b>Mirpur</b> flat: about 12.40 kWh, BDT 99.20, 6.82 kg CO2']), 'a name stays text');
check(await has(page, ['saved-list', 'Your rules']) && await has(page, ['saved-list', '40']), 'the table says what switched off and how often');
check(await has(page, ['saved-list', 'Nothing counted yet this month']), 'a place without a switch-off says so');
page = await open('reports.html', { status: 500 });
await page.waitForTimeout(1500);
check(await page.locator('#saved').isHidden(), 'an error leaves no empty panel');

for (const [width, height] of [[1280, 900], [375, 812], [320, 640]]) {
  for (const scheme of ['light', 'dark']) {
    for (const path of ['reports.html', 'dashboard.html']) {
      const p = await open(path, { width, height, scheme });
      await has(p, path === 'reports.html' ? ['saved-list', 'Mirpur'] : ['kpi-saved', '12.40']);
      check(await p.evaluate(() => document.documentElement.scrollWidth - innerWidth) <= 0, `${path} ${width} px ${scheme}: fits`);
      if (path === 'reports.html') check(await p.$$eval('#saved .table-wrap', (all) => all.every((t) => t.scrollWidth <= t.clientWidth)), `${width} px ${scheme}: the whole table shows`);
      if (process.argv[3]) {
        await p.waitForTimeout(1200); // the page fades in
        await p.locator(path === 'reports.html' ? '#saved' : '.kpis').first().screenshot({ path: join(process.argv[3], `saved-${path.slice(0, 4)}-${width}-${scheme}.png`) });
      }
      await p.context().close();
    }
  }
}
await browser.close();
console.log(problems.length ? `${problems.length} FAILED` : 'all passed');
process.exit(problems.length ? 1 : 0);
