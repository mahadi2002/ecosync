// Dry run of docs/demo-script.md (SCRUM-24) against a running EcoSync on a freshly seeded database.
// It clicks what the presenters click and checks what the audience should see.
// Usage: node tests/rehearsal/dry-run.mjs http://127.0.0.1:8090/ [--offline]
//   BASE is the folder that serves public/ (php -S ... -t public, or http://localhost/ecosync/public/).
//   --offline blocks every request that does not go to BASE's host (no internet in the room).
// Needs Playwright with Chromium (npm i -D playwright && npx playwright install chromium).
// The run adds the Demo Visitor, Room 303 and a QR check-in: run the cleanup SQL in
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
// CR-002: the UIU account owns the UIU building and runs the demo; the Super Admin only manages accounts.
const UIU = { email: 'uiu@ecosync.local', password: process.env.UIU_PASSWORD ?? 'EcoSync@2026' };
const OP = { email: 'visitor@ecosync.local', password: 'Visitor@2026' };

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
    // The browser logs every refused API call. The demo shows two on purpose: login before approval (403)
    // and deleting a room that has devices (409), plus this script's own probes of other roles' data (403).
    if (/status of (403|409)/.test(m.text())) { expectedRefusals.push(`${new URL(page.url()).pathname} ${m.text().match(/\d{3}/)[0]}`); return; }
    problems.push(`console: ${page.url()} ${m.text()}`);
  });
  page.on('pageerror', (e) => {
    // Chrome cancels its own page-to-page fade when a page is left early; the page itself is fine.
    if (/^Transition was (aborted|skipped)/.test(e.message)) return;
    problems.push(`page error: ${page.url()} ${e.message}`);
  });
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
async function message(page, expected, sel = '#message', timeout = 10000) {
  try {
    await page.locator(sel).filter({ hasText: expected }).first().waitFor({ timeout });
  } catch {
    problems.push(`${sel} on ${page.url()} never matched ${expected}: "${await text(page, sel)}"`);
  }
  return text(page, sel);
}
async function api(page, method, url, body) {
  return page.evaluate(([m, u, b]) => Api[m](u, b), [method, url, body]);
}

try {
  // Setup from "15 minutes before": the UIU account signed in, clock parked at 08:15, paused.
  const building = await context();
  const uiu = await building.newPage();
  await login(uiu, UIU);
  await uiu.waitForURL(/dashboard/);
  await uiu.locator('#simulation').waitFor();
  await api(uiu, 'post', 'api/simulation/control.php', { action: 'reset' });
  for (const m of [240, 240, 15]) await api(uiu, 'post', 'api/simulation/control.php', { action: 'step', minutes: m });
  await uiu.reload();
  await uiu.locator('#sim-clock', { hasText: '08:15' }).waitFor();
  seen.api_status = await text(uiu, '#api-status');
  seen.banner = `${await text(uiu, '#banner-title')} ${await text(uiu, '#banner-message')}`;
  seen.load_0815 = await text(uiu, '#kpi-load-sub');
  lap(`setup: ${seen.api_status}; ${seen.load_0815}`);

  // 0:30 Mahadi: sign-up, refused login, approval, login.
  const opCtx = await context();
  const op = await opCtx.newPage();
  await op.goto(`${BASE}signup.html`);
  await op.fill('#full_name', 'Demo Visitor');
  await op.fill('#signup-email', OP.email);
  await op.fill('#signup-password', OP.password);
  await op.click('#signup-form button[type=submit]');
  seen.signup = await message(op, /Account created/, '#signup-done');
  await login(op, OP);
  seen.inactive = await message(op, /waiting for approval/i);
  const adminCtx = await context();
  const users = await adminCtx.newPage();
  await login(users, SA);
  await users.waitForURL(/users/);
  await users.goto(`${BASE}users.html#approvals`);
  await users.getByRole('button', { name: 'Approve Demo Visitor' }).first().click();
  seen.approved = await message(users, /approved/);
  await login(op, OP);
  // SCRUM-112: a new account's first login opens the set-up wizard; the visitor skips it here.
  await op.waitForURL(/setup|dashboard/);
  if (op.url().includes('setup')) {
    seen.setup_wizard = 'opened';
    await op.click('#skip');
  }
  await op.waitForURL(/dashboard/);
  await op.locator('#role').filter({ hasText: /\S/ }).waitFor({ state: 'attached' });
  seen.op_role = await text(op, '#role');
  check(seen.op_role === 'User', `the visitor's role badge says ${seen.op_role}`);
  lap(`accounts: "${seen.signup}" / "${seen.inactive}" / "${seen.approved}" / role ${seen.op_role}`);

  // 1:30 Rohana: zone and device.
  const zones = await uiu.context().newPage();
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
  await zones.getByRole('button', { name: 'QR code of Room 302' }).click();
  const qrHref = await zones.locator('#qr-link[href*="token="]').getAttribute('href');
  await zones.click('#qr-close');
  lap(`zones: "${seen.zone_saved}" / "${seen.device_saved}" / "${seen.delete_lab4}"`);

  // 2:30 Masud: manual switch, safety refusal, simulation, QR check-in.
  await uiu.bringToFront();
  await uiu.reload();
  await uiu.getByRole('switch', { name: 'AC-302 power' }).check();
  seen.ac302 = await message(uiu, /AC-302 switched ON/);
  await uiu.locator('#kpi-load-sub', { hasText: '5 of 14' }).waitFor({ timeout: 5000 }).catch(() => {});
  await uiu.waitForTimeout(900); // the figure counts up to its value
  seen.load_after_ac302 = `${await text(uiu, '#kpi-load')}, ${await text(uiu, '#kpi-load-sub')}`;
  check(seen.load_after_ac302.startsWith('4.76 kW, 5 of 14'), `after AC-302 the active load reads "${seen.load_after_ac302}"`);
  // Safety: the rack carries its label, and nobody outside the Space sees the room at all.
  const rack = uiu.locator('.device', { hasText: 'Server Rack' });
  await rack.locator('.badge.safety').first().waitFor({ timeout: 10000 }).catch(() => problems.push('Server Rack has no Safety-critical label'));
  await op.reload();
  await op.locator('#role').filter({ hasText: /\S/ }).waitFor({ state: 'attached' });
  check(await op.getByRole('switch', { name: 'Server Rack power' }).count() === 0, 'the visitor sees the Server Rack of the UIU building');
  const saDashboard = await users.goto(`${BASE}api/dashboard.php`);
  seen.sa_dashboard_api = saDashboard.status();
  check(seen.sa_dashboard_api === 403, `Super Admin GET api/dashboard.php gave ${seen.sa_dashboard_api}`);

  await uiu.click('#sim-step');
  await uiu.locator('#sim-clock', { hasText: '08:30' }).waitFor();
  await uiu.locator('.zone', { hasText: 'Room 301' }).locator('.badge', { hasText: 'Occupied' }).waitFor();
  seen.last_event = await text(uiu, '#sim-last');
  await uiu.getByRole('button', { name: '60x' }).click();
  await uiu.click('#sim-play');
  await uiu.locator('.zone', { hasText: 'Faculty Office' }).locator('.badge', { hasText: 'Occupied' }).waitFor({ timeout: 60000 });
  lap(`simulation: 08:30 "${seen.last_event}", Faculty Office occupied at ${await text(uiu, '#sim-clock')}`);

  const phoneCtx = await context();
  const phone = await phoneCtx.newPage();
  await phone.goto(new URL(qrHref, `${BASE}zones.html`).href);
  await phone.locator('#room-name', { hasText: 'Room 302' }).waitFor();
  await phone.click('#check-in');
  seen.checkin = await message(phone, /in use/);
  await uiu.locator('.zone', { hasText: 'Room 302' }).locator('.badge', { hasText: 'Occupied' }).waitFor({ timeout: 10000 });
  await uiu.click('#sim-play'); // Pause
  await uiu.locator('#sim-status', { hasText: /paused/i }).waitFor();
  seen.paused_at = await text(uiu, '#sim-clock');
  await uiu.waitForTimeout(900);
  seen.load_paused = `${await text(uiu, '#kpi-load')}, ${await text(uiu, '#kpi-load-sub')}`;
  check(seen.load_paused.startsWith('6.92 kW, 9 of 14'), `at the pause the active load reads "${seen.load_paused}"`);
  seen.feed = (await uiu.locator('#feed-list li').allTextContents()).slice(0, 5);
  lap(`QR: "${seen.checkin}"; paused at ${seen.paused_at}`);

  // 4:00 rules, alerts, savings report, and what a visitor cannot do.
  const rules = await uiu.context().newPage();
  await rules.goto(`${BASE}rules.html`);
  await rules.locator('#rule-rows > li').first().waitFor();
  seen.rules = await rules.locator('#rule-rows > li').count();
  const alerts = await uiu.context().newPage();
  await alerts.goto(`${BASE}alerts.html`);
  await alerts.locator('#unread-count').filter({ hasText: /\d/ }).waitFor();
  seen.alerts = await text(alerts, '#unread-count');
  seen.alert_types = [...new Set((await alerts.locator('#alert-list li').allTextContents()).map((s) => s.replace(/\s+/g, ' ').slice(0, 60)))].slice(0, 4);
  await alerts.click('#mark-all');
  await alerts.locator('#unread-count', { hasText: /^0\b|No unread/ }).waitFor({ timeout: 5000 })
    .catch(async () => problems.push(`Mark all read left "${await text(alerts, '#unread-count')}"`));
  const reports = await uiu.context().newPage();
  await reports.goto(`${BASE}reports.html`);
  await reports.locator('#run-savings').waitFor();
  await reports.click('#run-savings');
  seen.savings_msg = await message(reports, /Saved/, '#message', 60000);
  await reports.locator('#kpi-kwh', { hasText: '42.92' }).waitFor({ timeout: 10000 }) // the figure counts up
    .catch(() => problems.push('the energy saved never reached 42.92 kWh'));
  seen.savings = `${await text(reports, '#kpi-kwh')} | ${await text(reports, '#kpi-co2')} | ${await text(reports, '#kpi-bdt')}`;
  await uiu.reload();
  await uiu.locator('#kpi-saved').filter({ hasText: /\d/ }).waitFor();
  seen.dashboard_saved = await text(uiu, '#kpi-saved');

  // 4:15 per-rule split, weekly report, Eco Board leaderboard (SCRUM-78, 92, 86).
  // SCRUM-77: rule 5 put the lights back on at 08:30, and the manual switch shows the simulated time.
  check(seen.feed.some((row) => row.includes('Lights on when a zone fills') && row.includes('Lights-301') && row.endsWith('08:30')),
    `Live activity has no rule 5 row at 08:30: ${JSON.stringify(seen.feed)}`);
  check(seen.feed.some((row) => row.includes('changed AC-302: OFF to ON') && row.endsWith('08:15')),
    `the manual switch is not at the simulated 08:15: ${JSON.stringify(seen.feed)}`);
  seen.split = (await reports.locator('#rule-rows tr').allInnerTexts()).map((s) => s.replace(/\s+/g, ' ').trim());
  check(seen.split.some((row) => row.startsWith('Pause EV chargers at high carbon') && row.includes('20.40')) && seen.split.some((row) => row.startsWith('AC off in empty zones') && row.includes('33.58')),
    `per-rule split shows ${JSON.stringify(seen.split)}`);
  const weekly = await uiu.context().newPage();
  await weekly.goto(`${BASE}weekly.html`);
  await weekly.locator('#savings-summary').filter({ hasText: /\d/ }).waitFor();
  seen.weekly = await text(weekly, '#savings-summary');
  check(seen.weekly.includes('42.92 kWh'), `weekly report savings line is "${seen.weekly}"`);
  // The leaderboard ranks rooms in use for at least an hour today: step until the clock is past 09:30.
  // On a fast machine the pause is at 09:01 and this takes two steps.
  const clock = async () => (await text(uiu, '#sim-clock')).match(/\d{2}:\d{2}/)[0];
  for (let at = await clock(), n = 0; at < '09:30' && n < 3; n++) {
    await uiu.click('#sim-step');
    await uiu.locator('#sim-clock').filter({ hasNotText: at }).waitFor();
    at = await clock();
  }
  const board = await uiu.context().newPage();
  await board.goto(`${BASE}ecoboard.html`);
  await board.locator('#greenest li').first().waitFor();
  seen.greenest = (await board.locator('#greenest li').allInnerTexts()).map((s) => s.replace(/\s+/g, ' ').trim());
  check(/Room 301/.test(seen.greenest[0] ?? ''), `Eco Board leaderboard starts with ${seen.greenest[0]}`);
  lap(`split "${seen.split[0]}", weekly "${seen.weekly.slice(0, 60)}", greenest ${seen.greenest.length} rooms`);

  await op.goto(`${BASE}reports.html`);
  await op.locator('#role').filter({ hasText: /\S/ }).waitFor({ state: 'attached' });
  check(await op.locator('#run-savings').isHidden(), 'the visitor sees "Run savings comparison"');
  // Anyone signed in may read the shared clock; only the building operator controls it.
  seen.visitor_play = await op.evaluate(() => Api.post('api/simulation/control.php', { action: 'play' }).then(() => 'accepted', (e) => e.message));
  check(seen.visitor_play !== 'accepted', 'the visitor could play the simulation clock');
  for (const api of ['rules', 'users']) {
    const status = (await op.goto(`${BASE}api/${api}.php`)).status();
    seen[`visitor_${api}_api`] = status;
    check(status === 403, `visitor GET api/${api}.php gave ${status}`);
  }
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
