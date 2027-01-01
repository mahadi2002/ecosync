// Browser test of EcoSync as an app: installable, the install button, the steps on an iPhone, and the page for no connection.
// Usage: node tests/browser/install.mjs http://127.0.0.1:8090/ [email] [password]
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
const context = await browser.newContext({ viewport: { width: 390, height: 844 } });
const page = await context.newPage();
page.on('pageerror', (e) => problems.push(`page error: ${e.message}`));
await page.goto(`${BASE}login.html`);

const cdp = await context.newCDPSession(page);
const manifest = await cdp.send('Page.getAppManifest');
check(manifest.errors.length === 0 && JSON.parse(manifest.data).name === 'EcoSync', 'the browser reads the manifest without a complaint');
const { installabilityErrors } = await cdp.send('Page.getInstallabilityErrors');
const real = installabilityErrors.filter((e) => e.errorId !== 'in-incognito'); // a test browser is always a private window
check(real.length === 0, `the browser can install it ${real.map((e) => e.errorId).join()}`);

await page.fill('#email', EMAIL);
await page.fill('#password', PASSWORD);
await page.click('#login-form button[type=submit]');
await page.waitForURL((u) => !/login/.test(u.pathname));
await page.goto(`${BASE}account.html`);
await page.waitForFunction(() => document.getElementById('who').textContent.trim() !== '');
check(await page.locator('#install').isHidden() && await page.locator('#install-link').count() === 0, 'no install button where the browser does not offer it');
await page.evaluate(() => {
  const offer = new Event('beforeinstallprompt', { cancelable: true });
  offer.prompt = () => { window.asked = (window.asked ?? 0) + 1; return Promise.resolve({ outcome: 'dismissed' }); };
  window.dispatchEvent(offer);
});
check(await page.locator('#install-button').isVisible() && await page.locator('#install-steps').isHidden(), 'My account shows the button when the browser offers it');
await page.click('#menu-toggle');
await page.click('#install-link');
check(await page.evaluate(() => window.asked) === 1, 'the button in the menu asks the browser once');
check(await page.locator('#install').isHidden(), 'after the answer the button goes');

await page.evaluate(() => navigator.serviceWorker.ready.then(() => null));
await page.reload();
await page.waitForFunction(() => navigator.serviceWorker.controller !== null);
const kept = () => page.evaluate(async () => {
  const all = [];
  for (const name of await caches.keys()) for (const r of await (await caches.open(name)).keys()) all.push(new URL(r.url).pathname);
  return all.sort().join();
});
check(await kept() === '/assets/css/offline.css,/offline.html', `only the offline page is kept (${await kept()})`);
await context.setOffline(true);
await page.goto(`${BASE}zones.html`).catch(() => {});
check(await page.getByRole('heading', { name: 'No connection' }).isVisible(), 'without a connection a page says so');
check(await page.evaluate(() => getComputedStyle(document.body).backgroundColor) === 'rgb(17, 17, 18)' && await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), 'with its own style, and it fits a phone');
await context.setOffline(false);
await page.getByRole('link', { name: 'Try again' }).click();
check(await page.waitForFunction(() => /zones/.test(location.pathname) && document.querySelector('.topbar') !== null, null, { timeout: 8000 }).then(() => true, () => false), 'Try again opens the page that was asked for');

const iphone = await (await browser.newContext({ viewport: { width: 390, height: 844 }, storageState: await context.storageState(),
  userAgent: 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.0 Mobile/15E148 Safari/604.1' })).newPage();
await iphone.goto(`${BASE}dashboard.html`);
await iphone.click('#menu-toggle');
await iphone.click('#install-link');
await iphone.waitForURL(/account\.html#install/);
check(await iphone.getByText('Add to Home Screen').isVisible() && await iphone.locator('#install-button').isHidden(), 'an iPhone gets the two steps');

await browser.close();
if (problems.length) { console.error(`\n${problems.length} problem(s):\n- ${problems.join('\n- ')}`); process.exit(1); }
console.log('\nAll checks passed.');
