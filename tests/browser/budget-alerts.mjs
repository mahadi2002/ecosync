// Browser test of the monthly budget: the forecast on the monthly page, the warning in the bell, the email switch.
// Usage: OWNER_EMAIL=... OWNER_PASSWORD=... node tests/browser/budget-alerts.mjs http://127.0.0.1:8090/ [folder for pictures]
//   The account owns a place. Its budget is set and removed again; the forecasts and the warning are given here.
//   1. the server's own answer reaches the page, and a saved budget shows at once;
//   2. within, near and over the budget, each in words and in the bar; a past month has no forecast;
//   3. the bell counts the warning, lists it, and sends "seen" once;
//   4. My account switches the emails off and on;
//   5. on a laptop, a 375 and a 320 px phone, in both themes, nothing is wider than the screen.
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
const browser = await chromium.launch();
const context = await browser.newContext({ viewport: { width: 1280, height: 900 }, colorScheme: 'light' });
const page = await context.newPage();
page.on('pageerror', (e) => check(false, `script error: ${e.message}`));
await page.goto(`${BASE}login.html`);
await page.fill('#email', process.env.OWNER_EMAIL);
await page.fill('#password', process.env.OWNER_PASSWORD);
await page.click('#login-form button[type=submit]');
await page.waitForURL(/dashboard/);
const session = await context.storageState();
const line = (p = page) => p.locator('#budget-line').innerText();
const ready = (p = page) => p.waitForFunction(() => document.getElementById('budget').getAttribute('aria-busy') === 'false');

// 1
await page.goto(`${BASE}monthly.html`);
await ready();
const real = (await (await page.request.get(`${BASE}api/budget.php`)).json()).data;
check(/warns you at 80% and at 100%/.test(await line()), 'without a budget the panel says what it does');
await page.fill('#budget-input', '1000000');
await page.click('#budget-form button[type=submit]');
await page.waitForFunction(() => /used \(/.test(document.getElementById('budget-line').textContent));
check((await line()).includes(real.used_bdt.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })), 'a saved budget shows what the server counted');
check((await page.locator('#budget-forecast').isVisible()) === (real.forecast !== null), 'the forecast shows when there is one');

// 2
const answer = (over) => ({ month: real.month, budget_bdt: 2000, used_bdt: 900, share: 45, has_data: true, places: [{ name: 'Flat', used_bdt: 900, basis: 'steps' }], forecast: { bdt: 1800, days: 15, budget_on: null, per_day_bdt: 60, stay_under_per_day_bdt: 73.33 }, ...over });
const states = {
  within: answer({}),
  near: answer({ used_bdt: 1640, share: 82, forecast: { bdt: 2733, days: 18, budget_on: `${real.month}-22`, per_day_bdt: 91.1, stay_under_per_day_bdt: 30 } }),
  over: answer({ used_bdt: 2150.5, share: 107, forecast: { bdt: 2900, days: 2, budget_on: null, per_day_bdt: 75, stay_under_per_day_bdt: null } }),
  past: answer({ forecast: null }),
};
const show = async (p, state) => {
  await p.route('**/api/budget.php*', (r) => r.fulfill({ json: { ok: true, data: states[state] } }));
  await p.route('**/api/auth/me.php', async (r) => { const res = await r.fetch(); const j = await res.json(); if (j.data.user) j.data.user.monthly_budget_bdt = 2000; await r.fulfill({ json: j }); });
  await p.goto(`${BASE}monthly.html`);
  await ready(p);
  await p.waitForFunction(() => /used \(/.test(document.getElementById('budget-line').textContent));
};
const bar = () => page.locator('#budget-bar').getAttribute('class');
await show(page, 'within');
check(/within your budget/.test(await page.locator('#budget-forecast').innerText()) && !/near|over/.test(await bar()), 'within the budget');
check(/official price steps/.test(await line()), 'a home says that the price steps count');
await show(page, 'near');
const near = await page.locator('#budget-forecast').innerText();
check(/BDT 733 over your budget/.test(near) && /used up on 22/.test(near) && /at most BDT 30 a day \(now BDT 91\)/.test(near) && /near/.test(await bar()), 'near the budget: when it ends and what would keep it');
await show(page, 'over');
check(/BDT 150.50 over/.test(await line()) && /over/.test(await bar()) && /early guess, from 2 days/.test(await page.locator('#budget-forecast').innerText()), 'over the budget, and an early guess is called one');
await show(page, 'past');
check(await page.locator('#budget-forecast').isHidden(), 'a past month has no forecast');
await page.unrouteAll({ behavior: 'ignoreErrors' });

// 3
const seen = [];
const bellRoute = async (p) => p.route('**/api/notifications.php', async (r) => {
  if (r.request().method() === 'PATCH') seen.push(r.request().postDataJSON());
  await r.fulfill({ json: { ok: true, data: { reports: [], announcements: [], budget: { month: real.month, level: 80, budget_bdt: 2000, unread: seen.length === 0 } } } });
});
await bellRoute(page);
await page.goto(`${BASE}dashboard.html`);
await page.waitForFunction(() => !document.getElementById('bell-count').hidden);
const before = Number(await page.locator('#bell-count').innerText());
await page.click('#bell');
const item = page.locator('#bell-list a[href="monthly.html#budget"]');
check(/80% of your monthly budget is used/.test(await item.innerText()) && /BDT 2,000/.test(await item.innerText()), 'the bell lists the warning');
await page.waitForTimeout(300);
check(seen.length === 1 && seen[0].budget_seen === 80, 'opening the bell marks it as seen');
const after = (await page.locator('#bell-count').isVisible()) ? Number(await page.locator('#bell-count').innerText()) : 0;
check(after === before - 1, 'and the count goes down by one');
if (process.argv[3]) await page.screenshot({ path: join(process.argv[3], 'budget-bell.png') });
await page.unrouteAll({ behavior: 'ignoreErrors' });

// 4
await page.goto(`${BASE}account.html`);
await page.waitForFunction(() => document.getElementById('notify-hint').textContent !== '');
check(/80% and 100% of my monthly budget/.test(await page.locator('#notify').innerText()), 'My account has the switch');
const box = page.locator('#notify-email');
check(await box.isChecked(), 'the emails are on at first');
for (const on of [false, true]) {
  await Promise.all([page.waitForResponse((r) => r.request().method() === 'PATCH' && r.ok()), box.click()]);
  await page.reload();
  await page.waitForFunction(() => document.getElementById('notify-hint').textContent !== '');
  check((await box.isChecked()) === on, `switched ${on ? 'on' : 'off'}, and it stays`);
}

// 5
for (const scheme of ['light', 'dark']) {
  for (const width of [1280, 375, 320]) {
    const c = await browser.newContext({ viewport: { width, height: 800 }, colorScheme: scheme, storageState: session });
    const p = await c.newPage();
    await show(p, 'near');
    const wide = await p.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
    check(wide <= 0, `${width} px, ${scheme}: nothing is wider than the screen`);
    if (process.argv[3]) await p.locator('#budget').screenshot({ path: join(process.argv[3], `budget-${width}-${scheme}.png`) });
    await c.close();
  }
}

await page.goto(`${BASE}monthly.html`);
await ready();
await page.click('#budget-remove');
await page.waitForFunction(() => document.getElementById('budget-remove').hidden);
await browser.close();
console.log(problems.length === 0 ? 'ALL OK' : `${problems.length} PROBLEMS`);
process.exit(problems.length === 0 ? 0 : 1);
