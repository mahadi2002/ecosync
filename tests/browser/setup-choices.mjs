// Browser test of the set-up wizard's choices (SCRUM-120).
// Usage: node tests/browser/setup-choices.mjs http://127.0.0.1:8090/
//   BASE serves public/ (php -S 127.0.0.1:8090 -t public) on a seeded database. Needs Playwright with Chromium.
// Two new accounts, approved by the Super Admin over the API, each set up a place:
//   1. "One room": the rooms step is skipped, and saving makes exactly one room, named like the place;
//   2. "Something else" called "Mosque": the dashboard heading reads "Central Mosque · Mosque";
//   3. typing "fan" in an appliance's search leaves only fan items in its list, on the first keystroke
//      after the word is complete, and the Bangla "ফ্যান" finds the same items;
//   4. every step fits a 390 px phone with no sideways scroll; the page logs no errors.
// Each run adds two accounts and two places; re-import schema.sql and seed.sql to clean up.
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
  return page;
}

const next = (page) => page.click('#next');

try {
  const admin = await (await browser.newContext()).newPage();
  await admin.goto(`${BASE}login.html`);
  await admin.waitForFunction(() => typeof Api !== 'undefined');
  await login(admin, SA);
  await admin.waitForURL(/dashboard/);

  // 1. One room
  const room = await newUser(admin, 'room');
  await room.check('input[name="type"][value="HOME"]');
  check(await room.isVisible('#scope-block'), 'home: the whole home / one room question shows');
  await room.check('input[name="scope"][value="ROOM"]');
  await noSidewaysScroll(room, 'one room, step 1');
  await next(room);
  check((await room.textContent('#place-name-label')).trim() === 'Name of the room', 'one room: step 2 asks for the room name');
  await room.fill('#place-name', 'My bedroom');
  await next(room);
  await room.waitForSelector('#step-4:not([hidden])');
  check(await room.isHidden('li[data-step="3"]'), 'one room: the rooms step is not listed');
  check((await room.locator('#appliances-area .room-card').count()) === 1, 'one room: one room on the appliance step');

  // 3. Search, on this room's first appliance
  await room.click('#appliances-area .room-card button.secondary:not(.small)');
  const search = room.locator('#appliances-area input[type=search]').first();
  const list = room.locator('#appliances-area .appliance-row select').first();
  await search.pressSequentially('fan');
  const names = await list.locator('option:not([disabled])').allTextContents();
  check(names.length >= 7 && names.every((n) => /fan/i.test(n)), `"fan" leaves only fans: ${names.join(' | ')}`);
  await search.fill('ফ্যান');
  await search.dispatchEvent('input');
  const bangla = await list.locator('option:not([disabled])').count();
  check(bangla >= 5, `"ফ্যান" finds fans by their Bangla names (${bangla})`);
  await search.fill('nothing like this');
  await search.dispatchEvent('input');
  check(/No match/.test(await room.textContent('#appliances-area .search-count')), 'a search with no match says so');
  await search.fill('');
  await search.dispatchEvent('input');
  await noSidewaysScroll(room, 'one room, appliances');
  step('search: "fan" and "ফ্যান" narrow the list; a miss says so');

  await next(room);
  await room.waitForSelector('#step-5:not([hidden])');
  check(/one room with/.test(await room.textContent('#summary-line')), 'one room: the summary says one room');
  await room.click('#save');
  await room.waitForSelector('#done:not([hidden])');
  const saved = await api(room, 'get', 'api/zones.php');
  const mine = saved.filter((z) => z.site_name === 'My bedroom');
  check(mine.length === 1 && mine[0].name === 'My bedroom', `one room: exactly one room saved (${mine.length})`);
  step('one room: rooms step skipped, one site with one room saved');

  // 2. Something else
  const other = await newUser(admin, 'other');
  await other.check('input[name="type"][value="OTHER"]');
  check(await other.isHidden('#scope-block'), 'something else: no whole home question');
  await next(other);
  check(/kind of place/.test(await other.textContent('#message')), 'something else: the type name is required');
  await other.fill('#type-label', 'Mosque');
  await noSidewaysScroll(other, 'something else, step 1');
  await next(other);
  await other.fill('#place-name', 'Central Mosque');
  await next(other);
  await other.waitForSelector('#step-3:not([hidden])');
  await other.click('#units-area .chips button');
  await noSidewaysScroll(other, 'something else, rooms');
  await next(other);
  await next(other);
  await other.waitForSelector('#step-5:not([hidden])');
  check(/a mosque with 1 room/.test(await other.textContent('#summary-line')), `summary uses the type name: ${await other.textContent('#summary-line')}`);
  await other.click('#save');
  await other.waitForSelector('#done:not([hidden])');
  await other.goto(`${BASE}dashboard.html`);
  await other.waitForSelector('.site-title');
  const headings = await other.locator('.site-title').allTextContents();
  check(headings.includes('Central Mosque · Mosque'), `dashboard heading shows the type name: ${headings.join(' | ')}`);
  step('something else: "Mosque" saved and shown on the dashboard');
} finally {
  await browser.close();
}

if (problems.length) {
  console.error(`FAIL\n  ${problems.join('\n  ')}`);
  process.exit(1);
}
console.log('PASS set-up choices');
