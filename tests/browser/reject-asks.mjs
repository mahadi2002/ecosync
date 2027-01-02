// Browser test: rejecting a sign-up asks first, because the email it sends cannot be taken back.
// Usage: node tests/browser/reject-asks.mjs http://127.0.0.1:8090/ [folder for pictures]
//   BASE serves public/ on a seeded database. Needs Playwright. It signs up one account and rejects it.
//   1. Reject opens a question that names the person and the email, and the keyboard starts on Cancel;
//   2. Cancel leaves the account waiting, and nothing is sent to the server;
//   3. Confirm rejects it;
//   4. on a 320 px phone the question fits.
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
const shots = process.argv[3] ?? null;
const email = `reject-${Date.now()}@ecosync.test`;
let failed = 0;
const check = (ok, what) => { console.log(`${ok ? 'ok  ' : 'FAIL'} ${what}`); if (!ok) failed++; };
const browser = await chromium.launch();
const page = await browser.newPage({ viewport: { width: 1280, height: 800 } });
page.on('pageerror', (e) => /ViewTransition|Transition was/.test(e.message) || check(false, `no script error: ${e.message}`));
const sent = [];
page.on('request', (r) => { if (r.method() === 'PATCH') sent.push(r.url()); });

await page.goto(`${BASE}login.html`);
await page.evaluate((e) => Api.post('api/auth/signup.php', { full_name: 'Reject Me', email: e, password: 'Reject@2026' }), email);
await page.fill('#email', 'superadmin@ecosync.local');
await page.fill('#password', process.env.SA_PASSWORD ?? 'EcoSync@2026');
await page.click('#login-form button[type=submit]');
await page.waitForURL(/users\.html/);
await page.click('#tab-approvals');
const reject = page.locator('#pending-rows tr', { hasText: email }).getByRole('button', { name: 'Reject Reject Me' });
const status = () => page.evaluate(async (e) => (await Api.get('api/users.php')).find((u) => u.email === e).status, email);

await reject.click();
const question = await page.locator('#confirm-text').innerText();
check(question.includes('Reject Me') && question.includes(email) && question.includes('email at once'), `it asks first: ${question.replace(email, '(address)')}`);
check(await page.evaluate(() => document.activeElement.id) === 'confirm-no', 'the keyboard starts on Cancel');
if (shots) await page.screenshot({ path: join(shots, 'reject-asks.png') });
await page.setViewportSize({ width: 320, height: 640 });
const box = await page.locator('#confirm-panel').boundingBox();
check(box.x >= 0 && box.x + box.width <= 320 && box.y >= 0 && box.y + box.height <= 640, '320 px: the question fits the screen');
await page.click('#confirm-no');
check(sent.length === 0 && await status() === 'PENDING', 'Cancel: nothing was sent, the account still waits');

await page.setViewportSize({ width: 1280, height: 800 });
await reject.click();
await page.click('#confirm-yes');
await page.waitForFunction(() => document.getElementById('message').textContent.includes('was rejected'));
check(sent.length === 1 && await status() === 'INACTIVE', 'Confirm: the account is rejected');
await browser.close();
console.log(failed ? `${failed} failed` : 'all passed');
process.exit(failed ? 1 : 0);
