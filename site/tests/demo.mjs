// Usage: node site/tests/demo.mjs [baseUrl] [screenshotDir]   (default http://127.0.0.1:8098/, no screenshots)
// Drives the recorded demo in dist/demo/ in Chromium: the clock moves, a safety-critical toggle is refused with the
// app's own message, a normal toggle changes the load, a check-in in one tab shows on the dashboard in another,
// and no page logs a console error or scrolls sideways at 390 px.
// SCRUM-127: a visitor signs up, sets up a place with two appliances and sees it on the dashboard after a reload.
// SCRUM-128: a schedule, an after-hours alert answered both ways, rooftop solar, the monthly and yearly
// summaries and the Eco Board.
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
const SAFETY_MESSAGE = 'Safety-critical devices can only be switched off by the owner of their Space';
const BAD_TOKEN = 'This QR code is not valid. Scan the code on the room door again.';

const problems = [];
let checks = 0;
function check(ok, what) {
  checks += 1;
  if (!ok) problems.push(what);
  console.log(`${ok ? 'OK' : 'FAIL'} ${what}`);
}

const browser = await chromium.launch();
// Reduced motion: numbers that count up show their final value at once, so the checks read the real figures.
const context = await browser.newContext({ viewport: { width: 1280, height: 800 }, reducedMotion: 'reduce' });
function open(ctx = context) {
  return ctx.newPage().then((page) => {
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
  check((await dash.locator('#role').textContent()) === 'User', 'demo visitor is a User');
  await dash.locator('#sim-scenario option').first().waitFor({ state: 'attached', timeout: 5000 }).catch(() => {});
  check((await dash.locator('#sim-scenario option:checked').textContent()) === 'UIU weekday', 'the scenario picker shows the recorded day (SCRUM-84)');
  check((await dash.locator('#sim-scenario option').count()) === 3, 'the picker lists the three days (SCRUM-82)');
  dash.once('dialog', (d) => d.accept());
  await dash.selectOption('#sim-scenario', { label: 'UIU exam week' });
  await dash.locator('#sim-message').filter({ hasText: 'Planner' }).waitFor({ timeout: 5000 }).catch(() => {});
  check((await dash.locator('#sim-message').textContent()).includes('recorded UIU weekday only'), 'the demo explains it replays the weekday only');
  check((await dash.locator('#sim-scenario option:checked').textContent()) === 'UIU weekday', 'the picker goes back to the day that runs');
  check((await clockSeconds(dash)) === 0, 'clock starts at 00:00:00');
  check(await dash.locator('#sim-speeds [data-speed="60"]').getAttribute('aria-pressed') === 'true', 'speed starts at 60x');
  await dash.locator('#sim-play').click();
  await dash.waitForFunction(() => /^00:0[3-9]|^00:[1-5]/.test(document.getElementById('sim-clock').textContent), null, { timeout: 15000 });
  check(true, 'simulated clock advances while playing');
  await dash.locator('#sim-play').click(); // pause
  await dash.waitForFunction(() => document.getElementById('sim-status').textContent === 'Paused');
  await dash.locator('#sim-step').click();
  await dash.waitForFunction(() => /^00:(1[5-9]|[2-9])/.test(document.getElementById('sim-clock').textContent));
  check(/Last event of the day: 00:00/.test(await dash.locator('#sim-last').textContent()), 'events show as "Last event of the day"');
  check(await dash.locator('#api-status').isHidden(), 'the demo shows no API status (it never calls the APIs)');
  const clockNow = (await dash.locator('#sim-clock').textContent()).slice(0, 5);
  await dash.waitForFunction((c) => document.getElementById('updated').textContent === `Updated at ${c}`, clockNow);
  check(true, '"Updated at" follows the simulated clock');
  // Between two recorded minutes the KPI moves with the clock instead of waiting for the next one.
  const recorded = (await (await dash.request.get(`${base}demo/data/timeline.json`)).json()).filter((e) => e.dashboard);
  const nowMinute = Math.floor((await clockSeconds(dash)) / 60);
  const atOrBefore = recorded.filter((e) => e.minute <= nowMinute).at(-1);
  const lo = atOrBefore.dashboard.kpis.today_carbon.kwh + (atOrBefore.minute === nowMinute ? -0.001 : 0);
  const hi = recorded.find((e) => e.minute > nowMinute).dashboard.kpis.today_carbon.kwh;
  const todayKwh = Number((await dash.locator('#kpi-today-sub').textContent()).split(' ')[0]);
  check(lo === hi || (todayKwh > lo && todayKwh < hi), `today's kWh moves between recorded minutes (${lo} < ${todayKwh} < ${hi})`);
  await dash.waitForFunction(() => !document.getElementById('alerts-count').hidden, null, { timeout: 5000 });
  check(true, 'the Alerts badge on the dashboard counts the alerts the clock has reached');

  // A safety-critical device cannot be switched off: the app's own refusal.
  const server = dash.locator('[aria-label="Server Rack power"]');
  await server.click({ force: true });
  await dash.waitForFunction((m) => document.getElementById('message').textContent === m, SAFETY_MESSAGE);
  check(await server.isChecked(), 'refused toggle flips back on');
  check(await dash.locator('#message').evaluate((n) => n.classList.contains('error')), 'refusal is shown as an error');

  // A normal device changes the active load by what it draws now (JS copy of activeLoadWatts).
  const before = await watts(dash);
  await dash.locator('[aria-label="AC-301 power"]').click({ force: true });
  await dash.waitForFunction((m) => document.getElementById('message').textContent.startsWith(m), 'AC-301 switched OFF.');
  await dash.waitForFunction((b) => document.getElementById('kpi-load').textContent.trim() !== b, before);
  const timeline = await (await dash.request.get(`${base}demo/data/timeline.json`)).json();
  const devices = timeline[0].devices;
  const on = atOrBefore.dashboard.kpis.active_load.watts; // the app's own figure at this minute
  const ac301 = atOrBefore.dashboard.zones.flatMap((z) => z.devices).find((d) => d.name === 'AC-301').now_watts;
  const fmt = (w) => (w >= 1000 ? `${(w / 1000).toFixed(2)} kW` : `${w} W`);
  check(before === fmt(on), `active load before is the recorded sum (${before})`);
  check((await watts(dash)) === fmt(on - ac301), `switching AC-301 off lowers the load by ${ac301} W`);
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

  // Opened without a room code: a heading, no error, and the demo's rooms as links.
  await phone.goto(`${base}demo/checkin.html`, { waitUntil: 'networkidle' });
  check((await phone.locator('h1').textContent()) === 'Room check-in', 'check-in page without a code has the h1 "Room check-in"');
  check(!(await phone.locator('#message').evaluate((n) => n.classList.contains('error'))), 'and no error');
  check((await phone.locator('.demo-rooms a').count()) === 5, 'and lists the 5 demo rooms as links');

  // A token that is not in the recording gets the app's message.
  await phone.goto(`${base}demo/checkin.html?token=not-a-demo-token`, { waitUntil: 'networkidle' });
  check((await phone.locator('#message').textContent()) === BAD_TOKEN, 'unknown token shows the app message');

  // A reload starts from the recording again.
  await dash.reload({ waitUntil: 'networkidle' });
  await dash.locator('#sim-clock').waitFor();
  check((await clockSeconds(dash)) === 0, 'reload resets the clock');
  check((await watts(dash)) === fmt(timeline[0].dashboard.kpis.active_load.watts), 'reload resets the toggles');

  // Mutating zones is not available in the demo; zones page lists the recorded zones.
  const zones = await open();
  await zones.goto(`${base}demo/zones.html`, { waitUntil: 'networkidle' });
  check((await zones.locator('#zone-rows tr').count()) === 5, 'zones page lists the 5 recorded zones (four rooms and the EV bay)');
  await shot(zones, 'zones-1280');

  // Reports show the recorded savings run and its chart.
  const reports = await open();
  await reports.goto(`${base}demo/reports.html`, { waitUntil: 'networkidle' });
  await reports.locator('#kpi-kwh').filter({ hasText: 'kWh' }).waitFor();
  check((await reports.locator('#kpi-kwh').textContent()).trim() === '43.21 kWh', 'reports show the recorded 43.21 kWh saved');
  const extras = await (await reports.request.get(`${base}demo/data/extras.json`)).json();
  check((await reports.locator('#rule-rows tr').count()) === extras.rules.length, 'the split lists every rule, also those that saved nothing');
  check(/^Updated at \d\d:\d\d$/.test(await reports.locator('#updated').textContent()), 'reports say when they were read');
  check((await reports.getByText('Need it on paper').count()) === 0, 'the demo reports page has no weekly report line');
  check((await reports.locator('#rows tr').count()) >= 1, 'reports list the recorded run');
  check(await reports.evaluate(() => typeof window.Chart === 'function'), 'Chart.js loads from assets/lib');
  await shot(reports, 'reports-1280');

  // Planner (SCRUM-84): all rules give the recorded run's saving; one rule alone gives its own,
  // with a line comparing it to the rules that are on; an unrecorded set gets the demo's message.
  const planner = await open();
  await planner.goto(`${base}demo/planner.html`, { waitUntil: 'networkidle' });
  await planner.locator('#rule-list input').first().waitFor();
  check((await planner.locator('#rule-list input').count()) === 12, 'planner lists the 12 rules to tick');
  check(await planner.locator('#apply-row').isHidden(), 'no "Turn these rules on" for the demo Operator');
  await planner.click('#compare');
  await planner.locator('#kpi-kwh').filter({ hasText: 'kWh' }).waitFor();
  check((await planner.locator('#kpi-kwh').textContent()).trim() === '43.21 kWh', 'planner: all rules save what the savings run says');
  check((await planner.locator('#vs').textContent()).includes('rules that are on now'), 'planner says these are the current rules');
  await planner.locator('#rule-list input').evaluateAll((boxes) => boxes.forEach((b, i) => { b.checked = i === 0; }));
  await planner.click('#compare');
  // Rule 1 alone only holds car charging back, which is not counted as saved.
  await planner.locator('#kpi-kwh', { hasText: /^\s*0\.00 kWh/ }).waitFor({ timeout: 5000 }).catch(() => {});
  check((await planner.locator('#kpi-kwh').textContent()).trim() === '0.00 kWh', 'planner: rule 1 alone');
  check((await planner.locator('#vs').textContent()).includes('−43.21 kWh'), `planner compares with the current rules: "${await planner.locator('#vs').textContent()}"`);
  check((await planner.locator('#rule-rows tr').count()) === 1, 'planner chart and table show the one ticked rule');
  await planner.locator('#rule-list input').evaluateAll((boxes) => boxes.forEach((b, i) => { b.checked = i < 2; }));
  await planner.click('#compare');
  await planner.locator('#message.error').waitFor({ timeout: 5000 }).catch(() => {});
  check((await planner.locator('#message').textContent()).includes('online demo has recorded answers'), 'planner: an unrecorded set says why');
  check(await planner.locator('#wait').isHidden(), 'planner: the spinner stops after an error');
  // SCRUM-82: the other recorded days give their own answers.
  await planner.click('#tick-all');
  await planner.selectOption('#scenario', { label: 'UIU exam week' });
  await planner.click('#compare');
  await planner.locator('#result-what', { hasText: 'UIU exam week' }).waitFor({ timeout: 5000 }).catch(() => {});
  check((await planner.locator('#kpi-kwh').textContent()).trim() === '18.31 kWh', `planner: the exam week saves its own figure (${await planner.locator('#kpi-kwh').textContent()})`);
  await planner.selectOption('#scenario', { label: 'UIU holiday' });
  await planner.click('#compare');
  await planner.locator('#result-what', { hasText: 'UIU holiday' }).waitFor({ timeout: 5000 }).catch(() => {});
  check((await planner.locator('#kpi-kwh').textContent()).trim() === '0.00 kWh', 'planner: on the holiday the rules have nothing to save');
  await shot(planner, 'planner-1280');

  // Rules list the recorded rules; alerts list the recorded day and mark read in memory.
  const rules = await open();
  await rules.goto(`${base}demo/rules.html`, { waitUntil: 'networkidle' });
  check((await rules.locator('#rule-rows > li').count()) === 12, 'rules page lists the 12 recorded rules');
  const sentences = await rules.locator('.rule-sentence').allTextContents();
  check(sentences.every((t) => !/\s[.,]/.test(t)), 'no space opens before a comma or full stop in a rule sentence');
  await shot(rules, 'rules-1280');

  // Alerts appear as the clock reaches them: none at 00:00 (the reloaded dashboard published 00:00).
  const alerts = await open();
  await alerts.goto(`${base}demo/alerts.html`, { waitUntil: 'networkidle' });
  check((await alerts.locator('#alert-list li').count()) === 0, 'alerts page shows no alert at 00:00');
  // At the end of the day: every recorded alert except API warnings and waste alerts for safety-critical devices.
  const safety = new Set(devices.filter((d) => d.safety_critical).map((d) => d.id));
  const expected = extras.alerts.filter((a) => a.type !== 'API_DOWN'
    && !(safety.has(a.device_id) && ['EMPTY_ZONE', 'AFTER_HOURS'].includes(a.type))).length;
  await alerts.evaluate(() => window.localStorage.setItem('ecosync-demo-clock', String(23 * 60 + 59)));
  await alerts.reload({ waitUntil: 'networkidle' });
  while (await alerts.locator('#more').isVisible()) { await alerts.click('#more'); await alerts.waitForTimeout(100); }
  for (const button of await alerts.locator('.alert-open').all()) await button.click();
  const single = await alerts.locator('#alert-list > li:not(:has(.alert-open))').count();
  const alertRows = single + await alerts.locator('.alert-items > li').count();
  check(alertRows === expected, `alerts page lists the ${expected} alerts of the whole day in groups (saw ${alertRows})`);
  check(!(await alerts.locator('#alert-list').textContent()).includes('API is not responding'), 'no API warning in the demo');
  const unread = () => alerts.locator('#alert-list > li:not(.read)').count();
  const unreadBefore = await unread();
  await alerts.locator('#alert-list > li > button').first().click();
  await alerts.waitForTimeout(300);
  check((await unread()) === unreadBefore - 1, 'marking a group read works in memory');
  await shot(alerts, 'alerts-1280');


  // SCRUM-127: a first-time visitor signs up, logs in, sets up a place with two appliances and sees it on
  // the dashboard next to the pilot floor, also after a reload. A fresh browser context, as for a new visitor.
  const visitorContext = await browser.newContext({ viewport: { width: 1280, height: 800 }, reducedMotion: 'reduce' });
  const me = await open(visitorContext);
  await me.goto(`${base}demo/signup.html`, { waitUntil: 'networkidle' });
  // Both forms share one card now, so the sign-in panel's demo-account note is on this page too.
  check(await me.locator('.demo-note', { hasText: 'Super Admin approves new accounts' }).count() === 1, 'sign-up says the real app needs approval');
  await me.fill('#full_name', 'Test Visitor');
  await me.fill('#signup-email', 'visitor@example.test');
  await me.fill('#signup-password', 'not-a-real-one');
  await me.click('#signup-form button[type=submit]');
  await me.locator('#signup-done', { hasText: 'Account created. You can sign in now.' }).waitFor({ timeout: 5000 });
  check(true, 'sign-up is approved at once in the demo');
  const storedText = await me.evaluate(() => JSON.stringify({ ...window.localStorage }));
  check(!storedText.includes('not-a-real-one'), 'the password itself is not stored');
  await me.goto(`${base}demo/login.html`, { waitUntil: 'networkidle' });
  check(await me.locator('#demo-signin').isVisible(), '"Continue with the demo account" is still offered');
  await me.fill('#email', 'visitor@example.test');
  await me.fill('#password', 'wrong-password');
  await me.click('#login-form button[type=submit]');
  await me.locator('#message', { hasText: 'Invalid email or password' }).waitFor({ timeout: 5000 });
  check(true, 'a wrong password gets the app message');
  await me.fill('#password', 'not-a-real-one');
  await me.click('#login-form button[type=submit]');
  await me.waitForURL(/setup\.html/, { timeout: 5000 });
  check(true, 'a new account starts in the set-up wizard');
  await me.check('input[name="type"][value="HOME"]');
  await me.click('#next');
  await me.fill('#place-name', 'My test home');
  await me.click('#next');
  await me.getByRole('button', { name: '+ Bedroom' }).click();
  await me.click('#next');
  await me.getByRole('button', { name: 'Add an appliance to Bedroom' }).click();
  await me.getByRole('button', { name: 'Add an appliance to Bedroom' }).click();
  const rows = me.locator('.appliance-row');
  check((await rows.count()) === 2, 'two appliance rows in the bedroom');
  // SCRUM-129: a new row starts empty, so pick each appliance first.
  await rows.nth(0).getByLabel('Appliance', { exact: true }).selectOption('ceiling_fan');
  await rows.nth(1).getByLabel('Appliance', { exact: true }).selectOption('led_bulb');
  await rows.nth(0).getByLabel('Hours a day').fill('8');
  await rows.nth(1).getByLabel('Hours a day').fill('5');
  await me.click('#next');
  await me.locator('#save').waitFor();
  await me.click('#save');
  await me.locator('#done').waitFor({ timeout: 5000 });
  check((await me.textContent('#done-line')).includes('My test home is saved with 1 room and 2 appliances'), `the wizard saves the place: "${await me.textContent('#done-line')}"`);
  await me.click('#finish');
  await me.waitForURL(/dashboard\.html/);
  await me.locator('.site-title', { hasText: 'My test home' }).waitFor({ timeout: 5000 });
  check((await me.locator('#who').textContent()) === 'Test Visitor', 'the dashboard greets the new account');
  check((await me.locator('.site-title', { hasText: 'UIU campus' }).count()) === 1, 'the pilot floor is still there, under its own place');
  await me.reload({ waitUntil: 'networkidle' });
  await me.locator('.site-title', { hasText: 'My test home' }).waitFor({ timeout: 5000 });
  check(true, 'the place is still there after a reload');
  await shot(me, 'own-place-1280');

  // SCRUM-128: a schedule. Projector-301 is off at 00:00 in the recording; a schedule from 00:00 to 06:00 switches it on.
  const schedule = me.locator('button[data-schedule-device="3"]');
  check(await schedule.isVisible(), 'the dashboard shows a Schedule button');
  const loadBefore = await watts(me);
  await schedule.click();
  await me.fill('#schedule-on-time', '00:00');
  await me.fill('#schedule-off-time', '06:00');
  await me.getByRole('button', { name: 'Save schedule' }).click();
  await me.locator('#message', { hasText: 'Projector-301: schedule saved.' }).waitFor({ timeout: 5000 });
  await me.waitForFunction(() => document.querySelector('[aria-label="Projector-301 power"]')?.checked === true, null, { timeout: 5000 });
  check(true, 'the scheduled projector is on in its window');
  check((await me.locator('.badge.schedule').first().textContent()).startsWith('Scheduled: Every day, 00:00 to 06:00'), 'the device shows its schedule');
  check((await watts(me)) !== loadBefore, 'the load takes in the scheduled projector');

  // SCRUM-128: after hours at 00:00, the devices left on get the after-hours banner; Turn off and Keep on work.
  const banner = me.locator('#after-hours-banner');
  await banner.waitFor({ state: 'visible', timeout: 5000 });
  check((await banner.locator('h2').textContent()).includes('still on after working hours'), 'the after-hours banner shows at 00:00');
  if (await me.locator('#after-hours-list').isHidden()) await banner.locator('.after-hours-toggle').click();
  check((await me.locator('#after-hours-list li').count()) >= 2, 'the banner lists the devices left on');
  check(!(await me.locator('#after-hours-list').textContent()).includes('Projector-301'), 'a device its schedule keeps on gets no alert');
  // More than a few are grouped by floor and room, closed: open them all.
  for (const summary of await me.locator('#after-hours-list summary').all()) await summary.click();
  await me.getByRole('button', { name: 'Turn off Lights-301' }).click();
  await me.waitForFunction(() => document.querySelector('[aria-label="Lights-301 power"]')?.checked === false, null, { timeout: 5000 });
  check(true, 'Turn off switches the device off');
  await me.getByRole('button', { name: 'Until tomorrow: keep AC-Lab4 on until working hours start again' }).click();
  await me.waitForFunction(() => !document.getElementById('after-hours-list')?.textContent.includes('AC-Lab4'), null, { timeout: 5000 });
  check(await me.locator('[aria-label="AC-Lab4 power"]').isChecked(), 'Keep on leaves the device on and closes its alert');

  // SCRUM-128: rooftop solar on the pilot floor, set on the Zones page, then shown on the dashboard.
  const zonesMine = await open(visitorContext);
  await zonesMine.goto(`${base}demo/zones.html`, { waitUntil: 'networkidle' });
  check((await zonesMine.locator('#zone-rows tr').count()) === 6, 'the Zones page lists the pilot rooms and the visitor\'s bedroom');
  await zonesMine.getByRole('tab', { name: 'Schedules and after hours' }).click();
  await zonesMine.locator('#schedule-rows', { hasText: 'Projector-301' }).waitFor({ timeout: 5000 });
  check(true, 'the Zones page lists the schedule');
  await zonesMine.getByRole('tab', { name: 'Comfort' }).click();
  await zonesMine.locator('#note-comfort', { hasText: 'not available here' }).waitFor({ timeout: 5000 });
  check(true, 'the Comfort tab says that the demo does not have it');
  await zonesMine.getByRole('tab', { name: 'Sensors and solar' }).click();
  await zonesMine.locator('#solar-settings').waitFor({ state: 'visible', timeout: 5000 });
  await zonesMine.selectOption('#solar-site', { label: 'UIU campus' });
  await zonesMine.fill('#solar-kw', '10');
  await zonesMine.click('#solar-save');
  await zonesMine.locator('#solar-message', { hasText: 'Saved for UIU campus.' }).waitFor({ timeout: 5000 });
  check(true, 'the visitor sets a solar size');
  await me.reload({ waitUntil: 'networkidle' });
  await me.locator('#solar').waitFor({ state: 'visible', timeout: 7000 });
  check((await me.locator('#solar').textContent()).includes('UIU campus: 10 kW system'), 'the dashboard shows the Solar panel for that size');
  await zonesMine.close();

  // SCRUM-128: the monthly and yearly summaries and the Eco Board, built from the recorded day.
  const dayKwh = recorded.at(-1).dashboard.kpis.today_carbon.kwh;
  const kwhText = `${dayKwh.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })} kWh`;
  const month = await open(visitorContext);
  await month.goto(`${base}demo/monthly.html`, { waitUntil: 'networkidle' });
  await month.locator('#kpi-kwh').filter({ hasText: 'kWh' }).waitFor({ timeout: 5000 });
  check((await month.locator('#kpi-kwh').textContent()).trim() === kwhText, `the month holds the recorded day's ${kwhText}`);
  check((await month.locator('.demo-note').textContent()).includes('built from the recorded day'), 'the monthly page says what it is built from');
  check((await month.locator('#device-rows tr').count()) >= 1, 'the month splits the energy per device');
  check(await month.locator('#solar').isVisible(), 'the month shows the solar size the visitor set');
  await shot(month, 'monthly-1280');
  const year = await open(visitorContext);
  await year.goto(`${base}demo/yearly.html`, { waitUntil: 'networkidle' });
  await year.locator('#kpi-kwh').filter({ hasText: 'kWh' }).waitFor({ timeout: 5000 });
  check((await year.locator('#kpi-kwh').textContent()).trim() === kwhText, 'the year adds up to the recorded day');
  check((await year.locator('#month-rows tr').count()) === 12, 'the year lists twelve months');
  check((await year.locator('.demo-note').textContent()).includes('built from the recorded day'), 'the yearly page says what it is built from');
  const board = await open(visitorContext);
  await board.goto(`${base}demo/ecoboard.html`, { waitUntil: 'networkidle' });
  await board.waitForFunction(() => document.getElementById('load').textContent !== '-' && document.getElementById('load').textContent !== '', null, { timeout: 5000 });
  check((await board.locator('#zones').textContent()).endsWith('of 6'), 'the Eco Board counts the pilot rooms and the visitor\'s room');
  const run = extras.savings.latest;
  check((await board.locator('#saved-kwh').textContent()) === run.saved_kwh.toFixed(2), 'the Eco Board shows the recorded savings');
  check(await board.locator('#error').isHidden(), 'the Eco Board loads without an error');
  await shot(board, 'ecoboard-1280');
  await visitorContext.close();

  // No sideways scroll at phone width, no console errors anywhere above.
  for (const page of ['dashboard', 'zones', 'checkin', 'reports', 'planner', 'alerts', 'rules', 'monthly', 'yearly', 'setup']) {
    const p = await open();
    await p.setViewportSize({ width: 390, height: 844 });
    await p.goto(`${base}demo/${page}.html${page === 'checkin' ? `?token=${TOKEN_301}` : ''}`, { waitUntil: 'networkidle' });
    await p.waitForTimeout(300);
    const over = await p.evaluate(() => document.documentElement.scrollWidth > document.documentElement.clientWidth + 1);
    check(!over, `${page} has no sideways scroll at 390 px`);
    if (page !== 'checkin') {
      // One header row on a phone: the nav, Refresh and Leave demo sit behind the menu button.
      const top = await p.evaluate(() => document.querySelector('.topbar').getBoundingClientRect().bottom);
      check(top < 130, `${page} banner and header take ${Math.round(top)} px at 390 px (under 130)`);
      check(await p.locator('#logout').isHidden(), `${page} hides Leave demo behind the menu at 390 px`);
      await p.locator('#menu-toggle').click();
      check(await p.locator('#logout').isVisible(), `${page} menu button shows Leave demo`);
      check(await p.locator('#alerts-link').isVisible(), `${page} menu holds the Alerts link`);
    }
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
