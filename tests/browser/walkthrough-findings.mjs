// Browser test of what the new-user walkthrough found (docs/testing/walkthrough-2026-12-25.md, section 2).
// Usage: node tests/browser/walkthrough-findings.mjs http://127.0.0.1:8090/ on a seeded database (see setup-wizard.mjs).
// One new account sets up one room and grows it; each run adds one account and one place.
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
const SA = { email: 'superadmin@ecosync.local', password: process.env.SA_PASSWORD ?? 'EcoSync@2026' };
const stamp = Date.now();
const problems = [];
const check = (ok, what) => { if (!ok) problems.push(what); };
const step = (label) => console.log(`ok   ${label}`);
const browser = await chromium.launch();

const api = (page, method, url, body) => page.evaluate(([m, u, b]) => Api[m](u, b), [method, url, body]);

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

/** A new approved account, logged in on a phone-sized page that has just opened the wizard. */
async function newUser(admin, tag) {
  const user = { name: `Choices ${tag}`, email: `choices-${tag}-${stamp}@ecosync.test`, password: 'Choices@2026' };
  await api(admin, 'post', 'api/auth/signup.php', { full_name: user.name, email: user.email, password: user.password });
  const users = await api(admin, 'get', 'api/users.php');
  await api(admin, 'patch', `api/users.php?id=${users.find((u) => u.email === user.email).id}`, { action: 'approve' });
  const ctx = await browser.newContext({ viewport: { width: 390, height: 844 } });
  const page = await ctx.newPage();
  page.on('pageerror', (e) => problems.push(`${tag}: page error ${e.message}`));
  page.on('console', (m) => { if (m.type() === 'error' && !/open-meteo|Failed to load resource/.test(m.text())) problems.push(`${tag}: console ${m.text()}`); });
  await login(page, user);
  await page.waitForURL(/setup\.html/);
  await page.waitForSelector('#step-1:not([hidden])');
  await page.waitForSelector('#sample:not([disabled])'); // the wizard has loaded its lists and opened step 1
  return page;
}

const next = (page) => page.click('#next');

try {
  const admin = await (await browser.newContext()).newPage();
  await admin.goto(`${BASE}login.html`);
  await admin.waitForFunction(() => typeof Api !== 'undefined');
  await login(admin, SA);
  await admin.waitForURL(/users\.html/);

  const p = await newUser(admin, 'walk');
  const text = (sel) => p.locator(sel).innerText();

  // B-12: a common area has its own room buttons
  await p.check('input[name="type"][value="SOCIETY"]');
  await next(p);
  await p.fill('#place-name', 'Lake View');
  await next(p);
  await p.locator('.floor-box').first().waitFor().catch(() => {});
  if (!(await p.isVisible('#step-3'))) await next(p);
  await p.locator('#units-area select').first().selectOption('COMMON_AREA');
  const chips = await p.locator('#units-area .chips').first().innerText();
  check(/Pump room/.test(chips) && /Stairs/.test(chips) && !/Bedroom/.test(chips), `common area: ${chips.replace(/\n/g, ' ')}`);
  step('B-12: a common area offers a corridor, stairs, a pump room');

  // One room, and B-10: "light" finds the bulbs
  await p.goto(`${BASE}setup.html`);
  await p.waitForSelector('#sample:not([disabled])');
  await p.check('input[name="type"][value="HOME"]');
  await p.check('input[name="scope"][value="ROOM"]');
  await next(p);
  await p.fill('#place-name', 'My room');
  await next(p);
  await p.waitForSelector('#step-4:not([hidden])');
  await p.click('#appliances-area .room-card button.secondary:not(.small)');
  const search = p.locator('#appliances-area [role=combobox]').first();
  await search.pressSequentially('light');
  const names = await p.locator('#appliances-area [role=listbox] [role=option]').allTextContents();
  check(names.includes('LED bulb') && names.includes('Incandescent bulb') && !names.some((n) => /fan|fridge/i.test(n)), `"light" finds: ${names.join(' | ')}`);
  await p.locator('#appliances-area [role=option]', { hasText: /^LED bulb$/ }).first().click();
  step('B-10: "light" finds the LED bulb');
  await next(p);
  await p.waitForSelector('#step-5:not([hidden])');
  await p.click('#save');
  await p.waitForSelector('#done:not([hidden])');

  // B-1: the solar part shows when the page opens on its tab
  await p.goto(`${BASE}zones.html#sensors`);
  await p.waitForSelector('#solar-settings:not([hidden])', { timeout: 5000 }).catch(() => problems.push('B-1: the solar part stays hidden'));
  step('B-1: Rooftop solar shows on zones.html#sensors');

  // B-2: Home with one room says what is missing
  const plan = async () => { await p.goto(`${BASE}place.html`); await p.waitForSelector('#plan:not([hidden])'); };
  await plan();
  await p.check('input[name="level"][value="HOME"]', { force: true });
  check(/add a second room/i.test(await text('#change-line')), `B-2 before: ${await text('#change-line')}`);
  await p.click('#change-save');
  await p.waitForSelector('#message:not([hidden])');
  check(/still has one room.*second room/.test(await text('#message')), `B-2 after: ${await text('#message')}`);
  step('B-2: Home with one room says to add a second room');

  // B-6, B-7, B-9: the forms of the Rooms page
  await p.goto(`${BASE}zones.html`);
  await p.waitForSelector('#zone-rows tr');
  await p.click('#zone-add');
  check(await p.inputValue('#zone-type') === 'HOME_ROOM', `B-7: the type starts at ${await p.inputValue('#zone-type')}`);
  const floor = await p.locator('#zone-floor-names option').first().getAttribute('value');
  await p.fill('#zone-name', 'Kitchen');
  await p.fill('#zone-floor', floor);
  await p.click('#zone-save');
  await p.waitForSelector('#zone-form', { state: 'hidden' });
  const kitchen = (await api(p, 'get', 'api/zones.php')).find((z) => z.name === 'Kitchen');
  check(kitchen?.floor_name === floor, `B-6: the kitchen is on ${kitchen?.floor_name}, not ${floor}`);
  await p.click('#device-add');
  await p.selectOption('#device-category', 'REFRIGERATION');
  check(await p.isChecked('#device-safety'), 'B-9: a fridge starts safety-critical');
  await p.selectOption('#device-category', 'FAN');
  check(!(await p.isChecked('#device-safety')), 'B-9: a fan does not');
  await p.selectOption('#device-category', 'REFRIGERATION');
  await p.selectOption('#device-zone', String(kitchen.id));
  await p.fill('#device-name', 'Fridge');
  await p.fill('#device-watt', '150');
  await p.click('#device-save');
  await p.waitForSelector('#device-form', { state: 'hidden' });
  step('B-6, B-7, B-9: floor by name, Home room first, a fridge is safety-critical');

  // B-3, B-4: price and safety-critical devices, before and after
  await plan();
  check(await p.isChecked('input[name="level"][value="HOME"]'), 'two rooms: the plan is Home');
  await p.check('input[name="level"][value="FLOOR"]', { force: true });
  check(/BDT 8\.00.*BDT 13\.82.*18\.43.*past months/.test(await text('#change-line')), `B-3: ${await text('#change-line')}`);
  await noSidewaysScroll(p, 'my place');
  if (process.env.SHOTS) await p.locator('#plan').screenshot({ path: `${process.env.SHOTS}/price.png` });
  await p.check('input[name="level"][value="ROOM"]', { force: true });
  await p.selectOption('#keep-select', { label: 'My room' });
  check(/safety-critical device: Fridge\. It stays off/.test(await text('#change-line')), `B-4 before: ${await text('#change-line')}`);
  if (process.env.SHOTS) await p.locator('#plan').screenshot({ path: `${process.env.SHOTS}/safety.png` });
  await p.click('#change-save');
  await p.waitForSelector('#message:not([hidden])');
  await p.check('input[name="level"][value="HOME"]', { force: true });
  await p.click('#change-save');
  await p.waitForFunction(() => /a home/.test(document.getElementById('message').textContent));
  check(/Back, but still off: Fridge/.test(await text('#message')), `B-4 after: ${await text('#message')}`);
  step('B-3, B-4: the new price and the safety-critical devices are named');

  // B-8: a home has the hours of a home
  await p.goto(`${BASE}zones.html#times`);
  await p.waitForFunction(() => document.getElementById('work-start')?.value !== '');
  check(await p.inputValue('#work-start') === '06:00' && await p.inputValue('#work-end') === '23:00', 'B-8: 06:00 to 23:00');

  // B-5: the home page names the hour of the live UIU dashboard and of the savings replay
  const guest = await (await browser.newContext()).newPage();
  await guest.goto(`${BASE}home.html`);
  check(/20:00\s*Grid carbon back to moderate: the EV charger resumes/.test(await guest.locator('.feed').innerText()), 'B-5: the charger resumes at 20:00');
  step('B-5, B-8: charger at 20:00, home hours 06:00 to 23:00');
} finally {
  await browser.close();
}

if (problems.length) {
  console.error(`FAIL\n  ${problems.join('\n  ')}`);
  process.exit(1);
}
console.log('PASS walkthrough findings');
