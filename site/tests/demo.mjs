// Usage: node site/tests/demo.mjs [baseUrl] [screenshotDir]   (default http://127.0.0.1:8098/, no screenshots)
// Drives the recorded demo in dist/demo/ in Chromium: the clock moves, a safety-critical toggle is refused with the
// app's own message, a normal toggle changes the load, a check-in in one tab shows on the dashboard in another,
// and no page logs a console error or scrolls sideways at 390 px.
import { createRequire } from 'node:module';
import { join } from 'node:path';

let chromium;
try {
  ({ chromium } = await import('playwright'));
} catch {
  const require = createRequire(import.meta.url);
  try {
    ({ chromium } = require('playwright'));
  } catch {
    const g = (await import('node:child_process')).execSync('npm root -g').toString().trim();
    ({ chromium } = createRequire(join(g, 'x.js'))('playwright'));
  }
}

const base = (process.argv[2] || 'http://127.0.0.1:8098/').replace(/\/?$/, '/');
const shots = process.argv[3] || null;
const TOKEN_301 = 'demo0000000000000000000000000001';
const SAFETY_MESSAGE = 'Safety-critical devices can only be switched off by the Super Admin';
const BAD_TOKEN = 'This QR code is not valid. Scan the code on the room door again.';

const problems = [];
let checks = 0;
function check(ok, what) {
  checks += 1;
  if (!ok) problems.push(what);
  console.log(`${ok ? 'OK' : 'FAIL'} ${what}`);
}

const browser = await chromium.launch();
const context = await browser.newContext({ viewport: { width: 1280, height: 800 } });
function open() {
  return context.newPage().then((page) => {
    page.on('console', (m) => m.type() === 'error' && problems.push(`console error: ${m.text()}`));
    page.on('pageerror', (e) => problems.push(`page error: ${e.message}`));
    page.on('requestfailed', (r) => problems.push(`request failed: ${r.url()}`));
    page.on('response', (r) => r.status() >= 400 && problems.push(`HTTP ${r.status()}: ${r.url()}`));
    return page;
  });
}
const shot = (page, name) => (shots ? page.screenshot({ path: join(shots, `demo-${name}.png`), fullPage: true }) : null);
const clockSeconds = async (page) => {
  const [h, m, s] = (await page.locator('#sim-clock').textContent()).split(':').map(Number);
  return h * 3600 + m * 60 + s;
};
const watts = async (page) => (await page.locator('#kpi-load').textContent()).trim();

try {
  // The recorded day plays: the clock advances through the timeline.
  const dash = await open();
  await dash.goto(`${base}demo/dashboard.html`, { waitUntil: 'networkidle' });
  check((await dash.locator('.demo-banner[role="region"]').count()) === 1, 'dashboard shows the demo banner once');
  await dash.locator('#sim-clock').waitFor();
  check((await dash.locator('#who').textContent()) === 'Demo visitor', 'demo visitor is signed in');
  check((await dash.locator('#role').textContent()) === 'Admin/Operator', 'demo visitor is an Admin/Operator');
  await dash.locator('#sim-scenario option').first().waitFor({ state: 'attached', timeout: 5000 }).catch(() => {});
  check((await dash.locator('#sim-scenario option:checked').textContent()) === 'UIU weekday', 'the scenario picker shows the recorded day (SCRUM-84)');
  check((await clockSeconds(dash)) === 0, 'clock starts at 00:00:00');
  check(await dash.locator('#sim-speeds [data-speed="60"]').getAttribute('aria-pressed') === 'true', 'speed starts at 60x');
  await dash.locator('#sim-play').click();
  await dash.waitForFunction(() => /^00:0[3-9]|^00:[1-5]/.test(document.getElementById('sim-clock').textContent), null, { timeout: 15000 });
  check(true, 'simulated clock advances while playing');
  await dash.locator('#sim-play').click(); // pause
  await dash.waitForFunction(() => document.getElementById('sim-status').textContent === 'Paused');
  await dash.locator('#sim-step').click();
  await dash.waitForFunction(() => /^00:(1[5-9]|[2-9])/.test(document.getElementById('sim-clock').textContent));
  check(/Last scenario event: 00:00/.test(await dash.locator('#sim-last').textContent()), 'scenario events show as "Last scenario event"');
  check((await dash.locator('#api-status').textContent()) === 'APIs: last known values', 'sample weather and carbon show as last known values');

  // A safety-critical device cannot be switched off: the app's own refusal.
  const server = dash.locator('[aria-label="Server Rack power"]');
  await server.click({ force: true });
  await dash.waitForFunction((m) => document.getElementById('message').textContent === m, SAFETY_MESSAGE);
  check(await server.isChecked(), 'refused toggle flips back on');
  check(await dash.locator('#message').evaluate((n) => n.classList.contains('error')), 'refusal is shown as an error');

  // A normal device changes the active load by its rated watts (JS copy of activeLoadWatts).
  const before = await watts(dash);
  await dash.locator('[aria-label="AC-301 power"]').click({ force: true });
  await dash.waitForFunction((m) => document.getElementById('message').textContent.startsWith(m), 'AC-301 switched OFF.');
  await dash.waitForFunction((b) => document.getElementById('kpi-load').textContent.trim() !== b, before);
  const timeline = await (await dash.request.get(`${base}demo/data/timeline.json`)).json();
  const devices = timeline[0].devices;
  const on = devices.filter((d) => d.state === 'ON').reduce((s, d) => s + d.rated_watt, 0);
  const fmt = (w) => (w >= 1000 ? `${(w / 1000).toFixed(2)} kW` : `${w} W`);
  check(before === fmt(on), `active load before is the recorded sum (${before})`);
  check((await watts(dash)) === fmt(on - 1500), 'switching AC-301 off lowers the load by 1500 W');
  await shot(dash, 'dashboard-1280');

  // A check-in on the room's page shows on the open dashboard in another tab.
  const roomCard = dash.locator('article.zone', { hasText: 'Room 301' });
  const roomBadge = roomCard.locator('.zone-head .badge');
  check((await roomBadge.textContent()) === 'Empty', 'Room 301 starts empty');
  const phone = await open();
  await phone.setViewportSize({ width: 390, height: 844 });
  await phone.goto(`${base}demo/checkin.html?token=${TOKEN_301}`, { waitUntil: 'networkidle' });
  await phone.locator('#room').waitFor();
  check((await phone.locator('#room-name').textContent()) === 'Room 301', 'check-in page names the room from the demo token');
  await phone.locator('#check-in').click();
  await phone.waitForFunction(() => document.getElementById('room-state').textContent === 'In use');
  await dash.waitForFunction(() => [...document.querySelectorAll('article.zone')]
    .find((z) => z.textContent.includes('Room 301')).querySelector('.zone-head .badge').textContent === 'Occupied', null, { timeout: 5000 });
  check(true, 'dashboard shows Room 301 occupied after a check-in in another tab');
  await shot(phone, 'checkin-390');
  await phone.locator('#check-out').click();
  await phone.waitForFunction(() => document.getElementById('room-state').textContent === 'Empty');
  await dash.waitForFunction(() => [...document.querySelectorAll('article.zone')]
    .find((z) => z.textContent.includes('Room 301')).querySelector('.zone-head .badge').textContent === 'Empty', null, { timeout: 5000 });
  check(true, 'and empty again after checking out');

  // A token that is not in the recording gets the app's message.
  await phone.goto(`${base}demo/checkin.html?token=not-a-demo-token`, { waitUntil: 'networkidle' });
  check((await phone.locator('#message').textContent()) === BAD_TOKEN, 'unknown token shows the app message');

  // A reload starts from the recording again.
  await dash.reload({ waitUntil: 'networkidle' });
  await dash.locator('#sim-clock').waitFor();
  check((await clockSeconds(dash)) === 0, 'reload resets the clock');
  check((await watts(dash)) === fmt(on), 'reload resets the toggles');

  // Mutating zones is not available in the demo; zones page lists the recorded zones.
  const zones = await open();
  await zones.goto(`${base}demo/zones.html`, { waitUntil: 'networkidle' });
  check((await zones.locator('#zone-rows tr').count()) === 5, 'zones page lists the 5 recorded zones (four rooms and the EV bay)');
  await shot(zones, 'zones-1280');

  // Reports show the recorded savings run and its chart.
  const reports = await open();
  await reports.goto(`${base}demo/reports.html`, { waitUntil: 'networkidle' });
  await reports.locator('#kpi-kwh').filter({ hasText: 'kWh' }).waitFor();
  check((await reports.locator('#kpi-kwh').textContent()).trim() === '30.99 kWh', 'reports show the recorded 30.99 kWh saved');
  check((await reports.locator('#rows tr').count()) >= 1, 'reports list the recorded run');
  check(await reports.evaluate(() => typeof window.Chart === 'function'), 'Chart.js loads from assets/lib');
  await shot(reports, 'reports-1280');

  // Planner (SCRUM-84): all rules give the recorded run's saving; one rule alone gives its own,
  // with a line comparing it to the rules that are on; an unrecorded set gets the demo's message.
  const planner = await open();
  await planner.goto(`${base}demo/planner.html`, { waitUntil: 'networkidle' });
  await planner.locator('#rule-list input').first().waitFor();
  check((await planner.locator('#rule-list input').count()) === 8, 'planner lists the 8 rules to tick');
  check(await planner.locator('#apply-row').isHidden(), 'no "Turn these rules on" for the demo Operator');
  await planner.click('#compare');
  await planner.locator('#kpi-kwh').filter({ hasText: 'kWh' }).waitFor();
  check((await planner.locator('#kpi-kwh').textContent()).trim() === '30.99 kWh', 'planner: all rules save what the savings run says');
  check((await planner.locator('#vs').textContent()).includes('rules that are on now'), 'planner says these are the current rules');
  await planner.locator('#rule-list input').evaluateAll((boxes) => boxes.forEach((b, i) => { b.checked = i === 0; }));
  await planner.click('#compare');
  await planner.locator('#kpi-kwh', { hasText: '27.20 kWh' }).waitFor({ timeout: 5000 }).catch(() => {});
  check((await planner.locator('#kpi-kwh').textContent()).trim() === '27.20 kWh', 'planner: rule 1 alone');
  check((await planner.locator('#vs').textContent()).includes('−3.79 kWh'), `planner compares with the current rules: "${await planner.locator('#vs').textContent()}"`);
  check((await planner.locator('#rule-rows tr').count()) === 1, 'planner chart and table show the one ticked rule');
  await planner.locator('#rule-list input').evaluateAll((boxes) => boxes.forEach((b, i) => { b.checked = i < 2; }));
  await planner.click('#compare');
  await planner.locator('#message.error').waitFor({ timeout: 5000 }).catch(() => {});
  check((await planner.locator('#message').textContent()).includes('online demo has recorded answers'), 'planner: an unrecorded set says why');
  check(await planner.locator('#wait').isHidden(), 'planner: the spinner stops after an error');
  await shot(planner, 'planner-1280');

  // Rules list the recorded rules; alerts list the recorded day and mark read in memory.
  const rules = await open();
  await rules.goto(`${base}demo/rules.html`, { waitUntil: 'networkidle' });
  check((await rules.locator('#rule-rows > li').count()) === 8, 'rules page lists the 8 recorded rules');
  await shot(rules, 'rules-1280');

  const alerts = await open();
  await alerts.goto(`${base}demo/alerts.html`, { waitUntil: 'networkidle' });
  const alertRows = await alerts.locator('#alert-list li').count();
  check(alertRows === 30, `alerts page lists the 30 recorded alerts (saw ${alertRows})`);
  const unread = () => alerts.locator('#alert-list li:not(.read)').count();
  const unreadBefore = await unread();
  await alerts.locator('#alert-list li button').first().click();
  await alerts.waitForTimeout(300);
  check((await unread()) === unreadBefore - 1, 'mark read works in memory');
  await shot(alerts, 'alerts-1280');

  // No sideways scroll at phone width, no console errors anywhere above.
  for (const page of ['dashboard', 'zones', 'checkin', 'reports', 'planner', 'alerts', 'rules']) {
    const p = await open();
    await p.setViewportSize({ width: 390, height: 844 });
    await p.goto(`${base}demo/${page}.html${page === 'checkin' ? `?token=${TOKEN_301}` : ''}`, { waitUntil: 'networkidle' });
    await p.waitForTimeout(300);
    const over = await p.evaluate(() => document.documentElement.scrollWidth > document.documentElement.clientWidth + 1);
    check(!over, `${page} has no sideways scroll at 390 px`);
    if (['dashboard', 'reports', 'alerts', 'rules'].includes(page)) await shot(p, `${page}-390`);
    await p.close();
  }
} catch (e) {
  problems.push(`test aborted: ${e.message}`);
}
await browser.close();

const unique = [...new Set(problems)];
check(unique.filter((p) => /console error|page error|request failed|HTTP/.test(p)).length === 0, 'no console errors or failed requests');
for (const p of unique) console.log(`FAIL ${p}`);
console.log(`${checks} checks, ${unique.length} problems`);
process.exit(unique.length ? 1 : 0);
