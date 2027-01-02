// Browser test of the strict comparison and the signed certificate.
// Usage: node tests/browser/certificate.mjs http://127.0.0.1:8090/ [folder for pictures]
//   1. the savings page shows both comparisons after a run, and a QR code with a link;
//   2. the link opens the certificate without an account; a changed number is caught, the right one passes again;
//   3. an unknown code is explained; nothing is wider than a 320 px phone, in both themes.
// It makes one savings run (the simulation must be paused).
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
const shot = async (target, file) => { if (process.argv[3]) { await target.page?.().waitForTimeout(800); await target.screenshot({ path: join(process.argv[3], file), animations: 'disabled' }); } };
const fits = (p) => p.evaluate(() => document.documentElement.scrollWidth <= innerWidth);
const browser = await chromium.launch();

const page = await (await browser.newContext({ viewport: { width: 1280, height: 900 }, colorScheme: 'light' })).newPage();
page.setDefaultTimeout(40000);
page.on('pageerror', (e) => check(false, `script error: ${e.message}`));
await page.goto(`${BASE}login.html`);
await page.fill('#email', UIU.email);
await page.fill('#password', UIU.password);
await page.click('#login-form button[type=submit]');
await page.waitForURL(/dashboard/);
await page.evaluate(() => Api.post('api/savings/run.php', {}));
await page.goto(`${BASE}reports.html`);
await page.locator('#honest').waitFor();
const rows = await page.$$eval('.honest-row strong', (all) => all.map((e) => e.textContent));
check(rows.length === 2 && rows[0].startsWith('43.21 kWh') && rows[1].startsWith('7.73 kWh (5.1%'), `both comparisons: ${rows.join(', ')}`);
await page.click('#certificate-issue');
await page.locator('#certificate-qr svg').waitFor();
const link = await page.locator('#certificate-link').getAttribute('href');
check(/certificate\.html\?code=[2-9A-Z]{12}$/.test(link), 'the QR code has a link');
const qrWidth = await page.$eval('#certificate-qr svg', (e) => e.getBoundingClientRect().width);
check(qrWidth >= 400, `the QR code can be scanned from a distance: ${Math.round(qrWidth)} px`);
await shot(page.locator('#honest'), 'proof-honest.png');
await shot(page.locator('#certificate'), 'proof-panel.png');

for (const [width, scheme] of [[1280, 'dark'], [375, 'light'], [320, 'dark']]) {
  const p = await (await browser.newContext({ viewport: { width, height: 800 }, colorScheme: scheme })).newPage();
  p.on('pageerror', (e) => check(false, `script error: ${e.message}`));
  await p.goto(link);
  await p.locator('#cheat').waitFor();
  const stamp = () => p.locator('#stamp').innerText();
  check((await stamp()).startsWith('Genuine'), `${width} px ${scheme}: genuine, without an account`);
  await p.waitForTimeout(1200); // the page fades in
  if (process.argv[3]) await p.screenshot({ path: join(process.argv[3], `cert-${width}-${scheme}.png`), fullPage: true });
  check(await p.$eval('#cheat-kwh', (i) => i.clientWidth >= 100), `${width} px ${scheme}: the number is readable`);
  const right = await p.inputValue('#cheat-kwh');
  await p.fill('#cheat-kwh', '63.208');
  await p.click('#cheat button');
  await p.locator('.stamp.changed').waitFor();
  check((await stamp()).startsWith('Caught') && (await p.locator('#figures').innerText()).includes('63.208'), `${width} px ${scheme}: a changed number is caught`);
  if (process.argv[3] && width === 375) await p.screenshot({ path: join(process.argv[3], 'cert-caught.png') });
  await p.fill('#cheat-kwh', right);
  await p.click('#cheat button');
  await p.locator('.stamp.genuine').waitFor();
  check(await fits(p), `${width} px ${scheme}: fits`);
}
const none = await browser.newPage();
await none.goto(`${BASE}certificate.html?code=AAAAAAAAAAAA`);
await none.locator('.stamp.changed').waitFor();
check((await none.locator('#stamp').innerText()).includes('no certificate') && await none.locator('#cheat').isHidden(), 'an unknown code is explained');
const damaged = await browser.newPage();
await damaged.route('**/api/public/certificate.php*', (r) => r.fulfill({ json: { ok: true, data: { code: 'AAAAAAAAAAAA', payload: '{"saved_kwh":43.2', signature: 'x', genuine: false } } }));
await damaged.goto(`${BASE}certificate.html?code=AAAAAAAAAAAA`);
await damaged.locator('.stamp.changed').waitFor();
check((await damaged.locator('#stamp').innerText()).startsWith('Not genuine'), 'a damaged certificate says "Not genuine", not a program error');
await browser.close();
console.log(problems.length ? `${problems.length} FAILED` : 'all passed');
process.exit(problems.length ? 1 : 0);
