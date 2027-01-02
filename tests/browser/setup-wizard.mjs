// Browser test of the set-up wizard (SCRUM-112): the happy path a new user takes after the first login.
// Usage: node tests/browser/setup-wizard.mjs http://127.0.0.1:8090/
//   BASE is the folder that serves public/ (php -S 127.0.0.1:8090 -t public) on a seeded database.
// Needs Playwright with Chromium (npm i -D playwright && npx playwright install chromium).
// It signs up a new account with a fresh email, approves it as the Super Admin over the API, logs in,
// and checks that:
//   1. the first login opens setup.html;
//   2. every step fits a 390 px phone with no sideways scroll, in light and dark theme;
//   3. a 75 W fan for 8 hours a day reads 0.6 kWh a day (the JS estimate);
//   4. "Try with a sample flat" fills the wizard, and saving puts the flat, its rooms and appliances on
//      the dashboard under its floor heading, and under its own name once the account has a second place;
//   5. the page logs no errors.
// Each run adds one account and two places; re-import schema.sql and seed.sql to clean up.
import { createRequire } from 'node:module';
import { execSync } from 'node:child_process';
import { join } from 'node:path';

let chromium; // a local playwright install, else the global one
try {
  ({ chromium } = await import('playwright'));
} catch {
  ({ chromium } = createRequire(join(execSync('npm root -g').toString().trim(), 'x.js'))('playwright'));
}

const BASE = (process.argv[2] ?? 'http://127.0.0.1:8090/').replace(/\/?$/, '/');
const SA = { email: 'superadmin@ecosync.local', password: process.env.SA_PASSWORD ?? 'EcoSync@2026' };
const USER = { name: 'Wizard Tester', email: `wizard-${Date.now()}@ecosync.test`, password: 'Wizard@2026' };
const problems = [];
const check = (ok, what) => { if (!ok) problems.push(what); };
const step = (label) => console.log(`ok   ${label}`);

const browser = await chromium.launch();

async function api(page, method, url, body) {
  return page.evaluate(([m, u, b]) => Api[m](u, b), [method, url, body]);
}

async function noSidewaysScroll(page, label) {
  const [scroll, client] = await page.evaluate(() => [document.documentElement.scrollWidth, document.documentElement.clientWidth]);
  check(scroll <= client, `${label}: page is ${scroll}px wide in a ${client}px window`);
}

async function login(page, who) {
  await page.goto(`${BASE}login.html`);
  await page.fill('#email', who.email);
  await page.fill('#password', who.password);
  await page.click('#login-form button[type=submit]');
}

try {
  // An approved account with no place yet.
  const adminCtx = await browser.newContext();
  const admin = await adminCtx.newPage();
  await admin.goto(`${BASE}login.html`);
  await admin.waitForFunction(() => typeof Api !== 'undefined');
  await api(admin, 'post', 'api/auth/signup.php', { full_name: USER.name, email: USER.email, password: USER.password });
  await login(admin, SA);
  await admin.waitForURL(/users\.html/);
  const users = await api(admin, 'get', 'api/users.php');
  const id = users.find((u) => u.email === USER.email).id;
  await api(admin, 'patch', `api/users.php?id=${id}`, { action: 'approve' });
  step('account signed up and approved');

  for (const theme of ['light', 'dark']) {
    const ctx = await browser.newContext({ viewport: { width: 390, height: 844 }, colorScheme: theme });
    await ctx.addInitScript((t) => localStorage.setItem('ecosync-theme', t), theme);
    const page = await ctx.newPage();
    page.on('console', (m) => { if (m.type() === 'error') problems.push(`console (${theme}): ${m.text()}`); });
    // A page left before its transition ends is reported by Chromium; it is no error of the page.
    page.on('pageerror', (e) => /ViewTransition|Transition was/.test(e.message) || problems.push(`page error (${theme}): ${e.message}`));

    await login(page, USER);
    await page.waitForURL(/setup\.html/);
    await page.waitForSelector('#sample:not([disabled])'); // the wizard has loaded its lists and opened step 1
    await page.locator('#skip', { hasText: 'Skip for now' }).waitFor();
    step(`${theme}: the first login opens the wizard`);
    await noSidewaysScroll(page, `${theme} step 1`);

    // One fan by hand: step 1 to 4, then check the estimate on the row.
    await page.check('input[name="type"][value="HOME"]');
    await page.click('#next');
    await page.fill('#place-name', 'Test home');
    await noSidewaysScroll(page, `${theme} step 2`);
    await page.click('#next');
    await page.getByRole('button', { name: '+ Bedroom' }).click();
    await noSidewaysScroll(page, `${theme} step 3`);
    await page.click('#next');
    await page.getByRole('button', { name: 'Add an appliance to Bedroom' }).click();
    const row = page.locator('.appliance-row').first();
    // SCRUM-129: the new row starts empty, and Next refuses it until an appliance is chosen.
    check((await row.getByLabel('Find an appliance').inputValue()) === '', `${theme}: a new appliance row is not empty`);
    await page.click('#next');
    // The error sits under the field it belongs to, and the keyboard goes there.
    const refused = row.getByLabel('Find an appliance');
    const errorId = await refused.getAttribute('data-error-id');
    check(errorId !== null && /choose an appliance/.test(await page.locator(`[id="${errorId}"]`).textContent()), `${theme}: an empty appliance row is not refused`);
    check(await page.isVisible('#step-4') && await refused.evaluate((node) => node === document.activeElement), `${theme}: the refused row does not keep the step and take the keyboard`);
    await row.getByLabel('Find an appliance').fill('ceiling fan');
    await row.getByRole('option', { name: 'Ceiling fan', exact: true }).click();
    await row.getByLabel('Watts (W)').fill('75');
    await row.getByLabel('Hours a day').fill('8');
    check((await row.locator('.row-kwh').textContent()).trim() === '0.6 kWh a day', `${theme}: a 75 W fan for 8 hours is not 0.6 kWh a day`);
    await row.getByLabel(/My label shows amps/).check();
    await row.getByLabel('Amps (A)', { exact: true }).fill('0.5');
    check((await row.textContent()).includes('About 110 W (estimated from amps)'), `${theme}: amps are not turned into watts`);
    await row.getByLabel(/My label shows amps/).uncheck();
    await noSidewaysScroll(page, `${theme} step 4`);
    await page.click('#next');
    check((await page.textContent('#sum-daily')).trim() === '0.6', `${theme}: the summary does not read 0.6 kWh a day`);
    await noSidewaysScroll(page, `${theme} step 5`);
    step(`${theme}: one fan reads 0.6 kWh a day on the row and in the summary`);

    if (theme === 'dark') {
      // The sample flat, saved for real.
      await page.click('#back');
      await page.click('#back');
      await page.click('#back');
      await page.click('#back');
      await page.click('#sample');
      check((await page.inputValue('#place-name')) === 'Sample flat', 'the sample did not fill the name');
      for (let i = 2; i < 5; i++) await page.click('#next');
      await page.locator('#save').waitFor();
      await page.click('#save');
      await page.locator('#done').waitFor();
      check((await page.textContent('#done-line')).includes('Sample flat is saved with 2 rooms'), 'the save message is wrong');
      await noSidewaysScroll(page, 'saved panel');
      await page.click('#finish');
      await page.waitForURL(/dashboard/);
      await page.locator('#zones .zone').first().waitFor();
      const zones = await page.textContent('#zones');
      for (const text of ['Main floor', 'Bedroom', 'Living room', 'Ceiling fan 1', 'Refrigerator']) {
        check(zones.includes(text), `the dashboard does not show ${text}`);
      }
      // The dashboard names its places only when the account has more than one.
      await api(page, 'post', 'api/setup.php', { type: 'HOME', name: 'Second home', scope: 'WHOLE', rooms: [{ name: 'Study', type: 'HOME_ROOM', appliances: [] }] });
      await page.reload();
      await page.locator('.site-title', { hasText: 'Sample flat' }).waitFor();
      check(await page.locator('.site-title', { hasText: 'Second home' }).isVisible(), 'the dashboard does not name the second place');
      await page.locator('#setup-link').waitFor();
      check(await page.locator('#setup-link').isVisible(), 'the dashboard has no Set up a place link');
      await noSidewaysScroll(page, 'dashboard');
      step('dark: the sample flat is saved and shows on the dashboard');
    }
    await ctx.close();
  }
} catch (error) {
  problems.push(`stopped: ${error.message}`);
} finally {
  await browser.close();
}

if (problems.length > 0) {
  console.log(`FAIL ${problems.length} problem(s):`);
  for (const p of problems) console.log(`  - ${p}`);
  process.exit(1);
}
console.log('PASS set-up wizard');
