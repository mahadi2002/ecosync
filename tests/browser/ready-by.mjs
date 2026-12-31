// Browser test of the dashboard's "Car ready by" panel.
// Usage: node tests/browser/ready-by.mjs http://127.0.0.1:8090/ [folder for pictures]
//   BASE serves public/ on a database with schema.sql and seed.sql (with uiu-building.sql a step of the clock takes long). Needs Playwright.
//   1. a request of 20 kWh by 21:00 is set with the form and waits at high carbon;
//   2. a wish that cannot be met is refused in words;
//   3. at 21:00 the car has its 20 kWh, and the panel says what that saved;
//   4. a request can be cancelled; on a 375 and a 320 px phone, in both themes, nothing is wider than the screen.
// It resets the simulated day and moves it to 21:00.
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
  await page.locator('#ready-by').waitFor();
  return page;
};

const page = await signIn({ viewport: { width: 1280, height: 900 }, colorScheme: 'light' });
const shot = async (p, file) => { if (process.argv[3]) { await p.locator('#ready-by').scrollIntoViewIfNeeded(); await p.locator('#ready-by').screenshot({ path: join(process.argv[3], file) }); } };
const clock = (action, minutes) => page.evaluate(([a, m]) => Api.post('api/simulation/control.php', { action: a, ...(m ? { minutes: m } : {}) }), [action, minutes]);
const refresh = async (p = page) => { await p.reload(); await p.locator('#ready-by').waitFor(); };

await clock('reset');
for (let i = 0; i < 4; i++) await clock('step', 240);
await refresh();
check(await page.locator('#ready-by-charger').isHidden() === (await page.locator('#ready-by-charger option').count() < 2), 'the charger is asked for only when there are several');
await page.fill('#ready-by-kwh', '190');
await page.click('#ready-by-form button[type=submit]');
await page.locator('#ready-by-message').waitFor();
check(/at most \d/.test(await page.locator('#ready-by-message').innerText()), 'a wish that cannot be met is refused, with what is possible');
await page.fill('#ready-by-kwh', '20');
await page.click('#ready-by-form button[type=submit]');
const row = page.locator('#ready-by-list li').first();
await row.waitFor();
check(await page.locator('#ready-by-message').isHidden(), 'the message goes away');
check(/^\D*[\d-]*\D*0\.\d of 20\.0 kWh/.test((await row.innerText()).replace(/\n+/g, ' ')), `the request is shown: ${(await row.innerText()).replace(/\n+/g, ' | ')}`);
await clock('step', 90);
await refresh();
check(/Waiting for a better hour. It starts at \d\d:\d\d at the latest/.test(await row.innerText()), 'at high carbon it waits, and says until when');
await shot(page, 'car-waiting.png');

for (const [width, colorScheme] of [[375, 'light'], [320, 'dark']]) {
  await page.setViewportSize({ width, height: 800 });
  await page.emulateMedia({ colorScheme });
  check(await page.evaluate(() => document.documentElement.scrollWidth - innerWidth) <= 0, `${width} px, ${colorScheme}: nothing is wider than the screen`);
  const small = await page.evaluate(() => [...document.querySelectorAll('#ready-by button, #ready-by input, #ready-by select')].filter((n) => n.offsetParent && n.getBoundingClientRect().height < 24).length);
  check(small === 0, `${width} px: every control is large enough to press`);
  await shot(page, `car-phone-${width}.png`);
}
await page.setViewportSize({ width: 1280, height: 900 });

await clock('step', 210);
await refresh();
check(/20\.0 of 20\.0 kWh/.test(await row.innerText()) && /Ready\. \d+\.\d\d kg CO2 less/.test(await row.innerText()), `at 21:00 the car is ready: ${(await row.innerText()).replace(/\n+/g, ' | ')}`);
await page.emulateMedia({ colorScheme: 'dark' });
await shot(page, 'car-ready.png');

await page.fill('#ready-by-kwh', '2');
await page.fill('#ready-by-time', '23:00');
await page.click('#ready-by-form button[type=submit]');
await row.getByRole('button', { name: /^Cancel the request/ }).click();
await page.waitForFunction(() => document.querySelectorAll('#ready-by-list li').length === 0);
check(true, 'a request can be cancelled');

await browser.close();
if (problems.length) { console.log(`${problems.length} problem(s)`); process.exit(1); }
console.log('all passed');
