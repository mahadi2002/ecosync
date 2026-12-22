// Dry run of docs/demo-script.md (SCRUM-24) against a running EcoSync on a freshly seeded database.
// It clicks what the presenters click and checks what the audience should see.
// Usage: node tests/rehearsal/dry-run.mjs http://127.0.0.1:8090/ [--offline]
//   BASE is the folder that serves public/ (php -S ... -t public, or http://localhost/ecosync/public/).
//   --offline blocks every request that does not go to BASE's host (no internet in the room).
// Needs Playwright with Chromium (npm i -D playwright && npx playwright install chromium).
// The run adds the demo Operator, Room 303 and a QR check-in: run the cleanup SQL in
// docs/install-checklist.md (or re-import schema.sql and seed.sql) before the next run.
// It resets the simulation and parks it at 08:15 itself.
import { createRequire } from 'node:module';
import { execSync } from 'node:child_process';
import { join } from 'node:path';

let chromium; // a local playwright install, else the global one
try {
  ({ chromium } = await import('playwright'));
} catch {
  ({ chromium } = createRequire(join(execSync('npm root -g').toString().trim(), 'x.js'))('playwright'));
}

const BASE = process.argv[2] ?? 'http://127.0.0.1:8090/';
const OFFLINE = process.argv.includes('--offline');
const SA = { email: 'superadmin@ecosync.local', password: process.env.SA_PASSWORD ?? 'EcoSync@2026' };
const OP = { email: 'operator@ecosync.local', password: 'Operator@2026' };

const problems = [];
const seen = {};
const expectedRefusals = [];
const t0 = Date.now();
const lap = (label) => console.log(`${((Date.now() - t0) / 1000).toFixed(1).padStart(6)} s  ${label}`);
const check = (ok, what) => { if (!ok) problems.push(what); };

const browser = await chromium.launch();
async function context() {
  const ctx = await browser.newContext({ viewport: { width: 1366, height: 800 } });
  const host = new URL(BASE).host;
  if (OFFLINE) await ctx.route('**/*', (r) => (new URL(r.request().url()).host === host ? r.continue() : r.abort()));
  ctx.on('page', watch);
  return ctx;
}
function watch(page) {
  page.on('console', (m) => {
    if (m.type() !== 'error') return;
    // The browser logs every refused API call. The demo shows three on purpose: login before
    // approval (403), deleting a zone that has devices (409) and the Operator's safety refusal (403),
    // plus this script's own api/users.php probe as the Operator (403).
    if (/status of (403|409)/.test(m.text())) { expectedRefusals.push(`${new URL(page.url()).pathname} ${m.text().match(/\d{3}/)[0]}`); return; }
    problems.push(`console: ${page.url()} ${m.text()}`);
  });
  page.on('pageerror', (e) => problems.push(`page error: ${page.url()} ${e.message}`));
  page.on('dialog', (d) => d.accept());
}
const text = async (page, sel) => ((await page.locator(sel).first().textContent()) ?? '').trim();
async function login(page, who) {
  await page.goto(`${BASE}login.html`);
  await page.fill('#email', who.email);
  await page.fill('#password', who.password);
  await page.click('#login-form button[type=submit]');
}
// Waits for the message the step expects (not the one left over from the step before) and returns it.
async function message(page, expected, sel = '#message') {
  try {
    await page.locator(sel).filter({ hasText: expected }).first().waitFor({ timeout: 10000 });
  } catch {
    problems.push(`${sel} on ${page.url()} never matched ${expected}: "${await text(page, sel)}"`);
  }
  return text(page, sel);
}
async function api(page, method, url, body) {
  return page.evaluate(([m, u, b]) => Api[m](u, b), [method, url, body]);
}

try {
  // Setup from "15 minutes before": SA logged in, clock parked at 08:15, paused.
  const admin = await context();
  const sa = await admin.newPage();
  await login(sa, SA);
  await sa.waitForURL(/dashboard/);
  await sa.locator('#simulation').waitFor();
  await api(sa, 'post', 'api/simulation/control.php', { action: 'reset' });
  for (const m of [240, 240, 15]) await api(sa, 'post', 'api/simulation/control.php', { action: 'step', minutes: m });
  await sa.reload();
  await sa.locator('#sim-clock', { hasText: '08:15' }).waitFor();
  seen.api_status = await text(sa, '#api-status');
  seen.banner = `${await text(sa, '#banner-title')} ${await text(sa, '#banner-message')}`;
  seen.load_0815 = await text(sa, '#kpi-load-sub');
  lap(`setup: ${seen.api_status}; ${seen.load_0815}`);

  // 0:30 Mahadi: sign-up, refused login, approval, login.
  const opCtx = await context();
  const op = await opCtx.newPage();
  await op.goto(`${BASE}signup.html`);
  await op.fill('#full_name', 'Demo Operator');
  await op.fill('#signup-email', OP.email);
  await op.fill('#signup-password', OP.password);
  await op.click('#signup-form button[type=submit]');
  seen.signup = await message(op, /Account created/);
  await login(op, OP);
  seen.inactive = await message(op, /not active/i);
  const users = await sa.context().newPage();
  await users.goto(`${BASE}users.html`);
  await users.getByRole('button', { name: 'Approve Demo Operator' }).click();
  seen.approved = await message(users, /approved/);
  await login(op, OP);
  // SCRUM-112: a new account's first login opens the set-up wizard; the campus Operator skips it.
  await op.waitForURL(/setup|dashboard/);
  if (op.url().includes('setup')) {
    seen.setup_wizard = 'opened';
    await op.click('#skip');
  }
  await op.waitForURL(/dashboard/);
  seen.op_role = await text(op, '#role');
  check(await op.locator('#users-link').isHidden(), 'Operator sees the Users link');
  lap(`accounts: "${seen.signup}" / "${seen.inactive}" / "${seen.approved}" / role ${seen.op_role}`);

  // 1:30 Rohana: zone and device.
  const zones = await sa.context().newPage();
  await zones.goto(`${BASE}zones.html`);
  await zones.click('#zone-add');
  await zones.fill('#zone-name', 'Room 303');
  await zones.fill('#zone-floor', '3');
  await zones.selectOption('#zone-type', 'CLASSROOM');
  await zones.fill('#zone-description', 'New classroom');
  await zones.click('#zone-save');
  seen.zone_saved = await message(zones, /Room 303 was saved/);
  await zones.getByRole('button', { name: 'Edit Room 303' }).click();
  await zones.fill('#zone-description', 'Edited during the demo');
  await zones.click('#zone-save');
  await zones.getByRole('cell', { name: 'Edited during the demo' }).waitFor();
  await zones.click('#device-add');
  await zones.selectOption('#device-zone', { label: 'Room 303' });
  await zones.fill('#device-name', 'AC-303');
  await zones.selectOption('#device-category', 'HVAC');
  await zones.fill('#device-watt', '1500');
  await zones.click('#device-save');
  seen.device_saved = await message(zones, /AC-303 was saved/);
  await zones.getByRole('button', { name: 'Edit AC-303' }).click();
  await zones.fill('#device-watt', '1800');
  await zones.click('#device-save');
  await zones.locator('#device-form').waitFor({ state: 'hidden' });
  await zones.getByRole('button', { name: 'Delete Lab 4' }).click();
  seen.delete_lab4 = await message(zones, /Cannot delete/i);
  const qrHref = await zones.getByRole('link', { name: /Check-in page for Room 302/ }).getAttribute('href');
  lap(`zones: "${seen.zone_saved}" / "${seen.device_saved}" / "${seen.delete_lab4}"`);

  // 2:30 Masud: manual switch, safety refusal, simulation, QR check-in.
  await sa.bringToFront();
  await sa.reload();
  await sa.getByRole('switch', { name: 'AC-302 power' }).check();
  seen.ac302 = await message(sa, /AC-302 switched ON/);
  await sa.locator('#kpi-load-sub', { hasText: '5 of 13' }).waitFor({ timeout: 5000 }).catch(() => {});
  seen.load_after_ac302 = `${await text(sa, '#kpi-load')}, ${await text(sa, '#kpi-load-sub')}`;
  await op.reload();
  await op.getByRole('switch', { name: 'Server Rack power' }).uncheck();
  seen.safety = await message(op, /safety-critical/i);
  check(await op.getByRole('switch', { name: 'Server Rack power' }).isChecked(), 'Server Rack switch did not flip back on');

  await sa.click('#sim-step');
  await sa.locator('#sim-clock', { hasText: '08:30' }).waitFor();
  await sa.locator('.zone', { hasText: 'Room 301' }).locator('.badge', { hasText: 'Occupied' }).waitFor();
  seen.last_event = await text(sa, '#sim-last');
  await sa.getByRole('button', { name: '60x' }).click();
  await sa.click('#sim-play');
  await sa.locator('.zone', { hasText: 'Faculty Office' }).locator('.badge', { hasText: 'Occupied' }).waitFor({ timeout: 60000 });
  lap(`simulation: 08:30 "${seen.last_event}", Faculty Office occupied at ${await text(sa, '#sim-clock')}`);

  const phoneCtx = await context();
  const phone = await phoneCtx.newPage();
  await phone.goto(new URL(qrHref, `${BASE}zones.html`).href);
  await phone.locator('#room-name', { hasText: 'Room 302' }).waitFor();
  await phone.click('#check-in');
  seen.checkin = await message(phone, /in use/);
  await sa.locator('.zone', { hasText: 'Room 302' }).locator('.badge', { hasText: 'Occupied' }).waitFor({ timeout: 10000 });
  await sa.click('#sim-play'); // Pause
  await sa.locator('#sim-status', { hasText: /paused/i }).waitFor();
  seen.paused_at = await text(sa, '#sim-clock');
  seen.load_paused = `${await text(sa, '#kpi-load')}, ${await text(sa, '#kpi-load-sub')}`;
  seen.feed = (await sa.locator('#feed-list li').allTextContents()).slice(0, 5);
  lap(`QR: "${seen.checkin}"; paused at ${seen.paused_at}`);

  // 4:00 rules, alerts, savings report, and what the Operator cannot do.
  const rules = await sa.context().newPage();
  await rules.goto(`${BASE}rules.html`);
  await rules.locator('#rule-rows > li').first().waitFor();
  seen.rules = await rules.locator('#rule-rows > li').count();
  const alerts = await sa.context().newPage();
  await alerts.goto(`${BASE}alerts.html`);
  await alerts.locator('#unread-count').filter({ hasText: /\d/ }).waitFor();
  seen.alerts = await text(alerts, '#unread-count');
  seen.alert_types = [...new Set((await alerts.locator('#alert-list li').allTextContents()).map((s) => s.replace(/\s+/g, ' ').slice(0, 60)))].slice(0, 4);
  await alerts.click('#mark-all');
  await alerts.locator('#unread-count', { hasText: /^0\b|No unread/ }).waitFor({ timeout: 5000 })
    .catch(async () => problems.push(`Mark all read left "${await text(alerts, '#unread-count')}"`));
  const reports = await sa.context().newPage();
  await reports.goto(`${BASE}reports.html`);
  await reports.locator('#run-savings').waitFor();
  await reports.click('#run-savings');
  seen.savings_msg = await message(reports, /Saved/);
  await reports.locator('#content').waitFor();
  seen.savings = `${await text(reports, '#kpi-kwh')} | ${await text(reports, '#kpi-co2')} | ${await text(reports, '#kpi-bdt')}`;
  await sa.reload();
  await sa.locator('#kpi-saved').filter({ hasText: /\d/ }).waitFor();
  seen.dashboard_saved = await text(sa, '#kpi-saved');

  // 4:15 per-rule split, weekly report, Eco Board leaderboard (SCRUM-78, 92, 86).
  // SCRUM-77: rule 5 put the lights back on at 08:30, and the manual switch shows the simulated time.
  check(seen.feed.some((row) => row.includes('Lights on when a zone fills') && row.includes('Lights-301') && row.endsWith('08:30')),
    `Live activity has no rule 5 row at 08:30: ${JSON.stringify(seen.feed)}`);
  check(seen.feed.some((row) => row.includes('changed AC-302: OFF to ON') && row.endsWith('08:15')),
    `the manual switch is not at the simulated 08:15: ${JSON.stringify(seen.feed)}`);
  seen.split = (await reports.locator('#rule-rows tr').allInnerTexts()).map((s) => s.replace(/\s+/g, ' ').trim());
  check(seen.split.some((row) => row.startsWith('Pause EV chargers at high carbon') && row.includes('20.400')) && seen.split.some((row) => row.startsWith('Raise AC setpoint at high carbon') && row.includes('2.191')),
    `per-rule split shows ${JSON.stringify(seen.split)}`);
  const weekly = await sa.context().newPage();
  await weekly.goto(`${BASE}weekly.html`);
  await weekly.locator('#savings-summary').filter({ hasText: /\d/ }).waitFor();
  seen.weekly = await text(weekly, '#savings-summary');
  check(seen.weekly.includes('30.95 kWh'), `weekly report savings line is "${seen.weekly}"`);
  // The leaderboard ranks rooms in use for at least an hour today: two more steps take the clock to 09:31.
  for (const at of ['09:16', '09:31']) {
    await sa.click('#sim-step');
    await sa.locator('#sim-clock', { hasText: at }).waitFor();
  }
  const board = await sa.context().newPage();
  await board.goto(`${BASE}ecoboard.html`);
  await board.locator('#greenest li').first().waitFor();
  seen.greenest = (await board.locator('#greenest li').allInnerTexts()).map((s) => s.replace(/\s+/g, ' ').trim());
  check(/Room 301/.test(seen.greenest[0] ?? ''), `Eco Board leaderboard starts with ${seen.greenest[0]}`);
  lap(`split "${seen.split[0]}", weekly "${seen.weekly.slice(0, 60)}", greenest ${seen.greenest.length} rooms`);

  await op.goto(`${BASE}reports.html`);
  await op.locator('#role').filter({ hasText: /\S/ }).waitFor();
  check(await op.locator('#run-savings').isHidden(), 'Operator sees "Run savings comparison"');
  await op.goto(`${BASE}rules.html`);
  await op.locator('#rule-rows > li').first().waitFor();
  check(await op.locator('#rule-add').isHidden(), 'Operator sees "Add rule"');
  const opUsers = await op.goto(`${BASE}api/users.php`);
  seen.op_users_api = opUsers.status();
  check(seen.op_users_api === 403, `Operator GET api/users.php gave ${seen.op_users_api}`);
  lap(`rules ${seen.rules}, alerts "${seen.alerts}", savings "${seen.savings}", dashboard saved ${seen.dashboard_saved}`);
} catch (error) {
  problems.push(`stopped: ${error.message.split('\n')[0]}`);
} finally {
  await browser.close();
}

seen.expected_refusals = expectedRefusals;
console.log(JSON.stringify(seen, null, 2));
console.log(problems.length === 0 ? `PASS in ${((Date.now() - t0) / 1000).toFixed(1)} s` : `FAIL\n- ${problems.join('\n- ')}`);
process.exit(problems.length === 0 ? 0 : 1);
