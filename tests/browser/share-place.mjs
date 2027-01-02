// Browser test of sharing a place (share.html): the owner invites, a guest opens the link signed out, looks, gets the right to
// switch, and is out at once when removed.
// Usage: QA_PASS=... node tests/browser/share-place.mjs http://127.0.0.1:8090/ [owner email] [guest email]
//   BASE serves public/ with the seeded database; the owner has a place with a switchable device, the guest is an active User with places of their own.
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
const OWNER = process.argv[3] ?? 'qa_user_a@qa.test';
const GUEST = process.argv[4] ?? 'uiu@ecosync.local';
const PASSWORD = process.env.QA_PASS ?? '';
const SHOTS = process.env.SHOTS ?? '';
const problems = [];
const check = (ok, what) => { if (!ok) problems.push(what); console.log(`${ok ? 'ok  ' : 'FAIL'} ${what}`); };
const browser = await chromium.launch();
const open = async (width, height, who) => {
  const page = await (await browser.newContext({ viewport: { width, height } })).newPage();
  page.on('pageerror', (e) => problems.push(`${who} page error: ${e.message}`));
  page.on('dialog', (d) => d.accept());
  return page;
};
const shot = async (page, name) => { if (SHOTS) await page.screenshot({ path: `${SHOTS}${name}.png` }); };
const signIn = async (page, email) => {
  await page.fill('#email', email);
  await page.fill('#password', PASSWORD);
  await page.click('#login-form button[type=submit]');
  await page.waitForURL((u) => !/login/.test(u.pathname));
};

const owner = await open(1280, 900, 'owner');
await owner.goto(`${BASE}login.html`);
await signIn(owner, OWNER);
await owner.goto(`${BASE}share.html`);
const panel = owner.locator('#places .panel').first();
await panel.waitFor();
const place = await panel.locator('h2').innerText();
await panel.getByRole('button', { name: 'Make an invitation' }).click();
await owner.locator('#made').waitFor();
const code = await owner.locator('#made-code').innerText();
check(/^\w{4}-\w{4}-\w{4}$/.test(code) && await owner.locator('#made-qr svg').isVisible(), 'the owner gets a code and its QR code');
check(await owner.getByText('Open invitation: look only').first().waitFor({ timeout: 8000 }).then(() => true, () => false), 'the open invitation is listed');
await shot(owner, 'share-owner');

const guest = await open(390, 844, 'guest');
await guest.goto(`${BASE}share.html#code=${code}`);
await guest.waitForURL(/login/);
await signIn(guest, GUEST);
await guest.waitForURL(/share\.html/);
await guest.locator('#joining').waitFor();
check((await guest.locator('#joining-title').innerText()).endsWith(`invites you to ${place}`) && !guest.url().includes(code), 'after signing in the guest sees who invites them, and the code is out of the address');
await shot(guest, 'share-guest');
await guest.click('#join-yes');
await guest.waitForURL(/dashboard/);
await guest.locator('#shared-place').waitFor();
check((await guest.locator('#shared-place').innerText()).includes('You can look, not switch.'), 'every page says whose place it is');
await guest.locator('#zones input[role=switch]').first().waitFor({ state: 'attached' });
check(await guest.locator('#zones input[role=switch]:not([disabled])').count() === 0, 'a viewer can switch nothing');
await shot(guest, 'share-view');
for (const name of ['zones', 'reports', 'alerts', 'rules', 'monthly', 'account', 'place', 'setup']) {
  await guest.goto(`${BASE}${name}.html`);
  await guest.waitForLoadState('networkidle');
  const error = await guest.locator('#message.error:visible').count() ? await guest.locator('#message').innerText() : '';
  check(error === '' && await guest.evaluate(() => document.documentElement.scrollWidth <= innerWidth), `${name} opens for a guest ${error}`);
}

await owner.reload();
const may = owner.locator('#places .panel').first().locator('.share-list select').first();
await may.selectOption('true');
await owner.getByText('look and switch devices.').first().waitFor();
await guest.goto(`${BASE}dashboard.html`);
await guest.locator('#zones input[role=switch]:not([disabled])').first().waitFor({ state: 'attached', timeout: 8000 }).catch(() => {});
check(await guest.locator('#zones input[role=switch]:not([disabled])').count() > 0, 'with the right to switch, the switches work');
await guest.goto(`${BASE}zones.html`);
await guest.locator('#zone-rows tr').first().waitFor();
check(await guest.locator('#zone-add').isHidden() && await guest.locator('#device-add').isHidden() && await guest.getByRole('button', { name: /^Edit / }).count() === 0, 'Rooms shows a guest no button to change the place');
await guest.goto(`${BASE}rules.html`);
await guest.waitForLoadState('networkidle');
check(await guest.locator('#own-add').isHidden() === await guest.locator('#own-body').isHidden(), 'who has no place of their own gets no button to make a rule');

await owner.getByRole('button', { name: /^Remove / }).first().click();
await owner.getByText('no longer sees').waitFor();
await guest.goto(`${BASE}dashboard.html`);
await guest.waitForLoadState('networkidle');
check(await guest.locator('#shared-place').count() === 0, 'a removed guest is out at once');
await owner.goto(`${BASE}share.html`);
await owner.locator('#places .panel').first().waitFor();
check(await owner.locator('#places .panel').first().getByText('Only you see this place.').count() === 1, 'and the place is the owner\'s alone again');

await browser.close();
if (problems.length) { console.error(`\n${problems.length} problem(s):\n- ${problems.join('\n- ')}`); process.exit(1); }
console.log('\nAll checks passed.');
