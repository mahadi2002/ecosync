// Browser test of the three findings of the team's test on 27 December 2026.
// Usage: node tests/browser/team-findings.mjs http://127.0.0.1:8090/
//   BASE serves public/ on a seeded database. Needs Playwright with Chromium.
//   1. Account panel, Reports: after an answer is sent the reply box is empty, also after Refresh and a reload,
//      and text that was not sent yet survives Refresh;
//   2. Rooms, Sensors and solar: every press of "Save solar" says what happened, beside the button;
//   3. the bell: pressing a notification opens its full text in a window, and Escape gives the bell the focus back;
//   4. the Account panel counts days by the date (28 December 2026).
// Each run adds one account, one place, one report and one announcement; re-import schema.sql and seed.sql to clean up.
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
const SHOTS = process.env.SHOTS; // a folder for pictures, optional
const PASS = process.env.SA_PASSWORD ?? 'EcoSync@2026';
const stamp = Date.now();
const user = { full_name: 'Team Tester', email: `team${stamp}@example.com`, password: 'Team-test-1' };
const news = `Welcome to EcoSync ${stamp}. ${'This is a longer message that does not fit in the list. '.repeat(3)}The end.`;
const subject = `AC issue ${stamp}`;
const problems = [];
const check = (ok, what) => { if (!ok) problems.push(what); console.log(`${ok ? 'ok  ' : 'FAIL'} ${what}`); };
const browser = await chromium.launch();
const api = (page, method, url, body) => page.evaluate(([m, u, b]) => Api[m](u, b), [method, url, body]);

async function open(size, theme = 'light') {
  const page = await (await browser.newContext({ viewport: size, colorScheme: theme })).newPage();
  page.setDefaultTimeout(8000);
  page.on('pageerror', (e) => problems.push(`page error: ${e.message}`));
  await page.goto(`${BASE}login.html`);
  return page;
}
async function signIn(page, email, password) {
  await page.fill('#email', email);
  await page.fill('#password', password);
  await page.click('#login-form button[type=submit]');
  await page.waitForURL(/dashboard|setup|users/);
}
const shot = async (page, name) => { if (SHOTS) await page.screenshot({ path: `${SHOTS}/${name}.png` }); };

const boss = await open({ width: 1280, height: 800 });
await api(boss, 'post', 'api/auth/signup.php', user);
await signIn(boss, 'superadmin@ecosync.local', PASS);
const account = (await api(boss, 'get', 'api/users.php')).find((u) => u.email === user.email);
await api(boss, 'patch', `api/users.php?id=${account.id}`, { action: 'approve' });
await api(boss, 'post', 'api/announcements.php', { message: news, days: 7, audience: 'USERS' }).catch((e) => problems.push(`announcement: ${e.message}`));

const page = await open({ width: 1280, height: 800 }, 'dark');
await signIn(page, user.email, user.password);
await api(page, 'post', 'api/setup.php', { type: 'HOME', name: 'My home', scope: 'WHOLE', rooms: [{ name: 'Room 1', type: 'HOME_ROOM', appliances: [] }] }).catch((e) => problems.push(`setup: ${e.message}`));
await api(page, 'post', 'api/problems.php', { subject, message: 'The AC of the hall is missing.' });

// 1. The reply box.
await boss.goto(`${BASE}users.html#reports`);
await boss.reload(); // the panel was open already, from before the report
const card = boss.locator('#report-list .card-form', { hasText: subject }).first();
await card.locator('textarea').fill('We are looking at it');
await boss.click('#refresh');
await boss.waitForTimeout(500);
check(await card.locator('textarea').inputValue() === 'We are looking at it', 'text that was not sent survives Refresh');
await card.getByRole('button', { name: /^Send reply/ }).click();
await card.getByText('Reply from').waitFor();
await boss.waitForTimeout(300);
check(await card.locator('textarea').inputValue() === '', 'the box is empty after the reply is sent');
await boss.click('#refresh');
await boss.waitForTimeout(500);
check(await card.locator('textarea').inputValue() === '', 'the box is empty after Refresh');
await boss.reload();
await card.waitFor();
check(await card.locator('textarea').inputValue() === '' && await card.getByText('We are looking at it').isVisible(), 'the box is empty after a reload, and the answer stands above it');
await card.scrollIntoViewIfNeeded();
await shot(boss, 'reply');
await card.getByRole('button', { name: /^Mark resolved/ }).click();
await boss.waitForTimeout(500);
const kept = (await api(boss, 'get', 'api/problems.php?status=')).find((r) => r.user_email === user.email);
check(kept?.status === 'RESOLVED' && kept.reply === 'We are looking at it', 'resolving with an empty box keeps the answer');

// 2. Save solar.
await page.goto(`${BASE}zones.html#sensors`);
await page.locator('#solar-form').waitFor();
const said = page.locator('#solar-message');
await page.fill('#solar-kw', '1.2');
await page.fill('#battery-kwh', '0.42');
await page.click('#solar-save');
await said.getByText('1.2 kW solar').waitFor();
const first = await said.innerText();
check(/^Saved at \d\d:\d\d:\d\d: My home has 1\.2 kW solar and a 0\.42 kWh battery/.test(first), 'the first press says what was saved');
await page.waitForTimeout(1100);
await page.click('#solar-save');
await said.getByText('Nothing changed').waitFor();
check((await said.innerText()) !== first, 'a second press with the same numbers answers too');
const [button, text] = [await page.locator('#solar-save').boundingBox(), await said.boundingBox()];
check(text.y > button.y && text.y - button.y - button.height < 60, 'the answer stands right under the button');
await shot(page, 'solar');
await page.fill('#solar-kw', '99999');
await page.click('#solar-save');
await page.locator('#solar-message.error').waitFor();
check(await page.inputValue('#solar-kw') === '99999' && await page.locator('#solar-save').isEnabled(), 'after an error the number stays and can be corrected');
await page.reload();
await page.locator('#solar-form').waitFor();
check(await page.inputValue('#solar-kw') === '1.2' && await page.inputValue('#battery-kwh') === '0.42', 'the values are stored');

// 3. The bell, on a laptop and a phone.
for (const [name, size] of [['laptop', { width: 1280, height: 800 }], ['phone', { width: 390, height: 844 }]]) {
  await page.setViewportSize(size);
  await page.goto(`${BASE}zones.html`);
  await page.waitForTimeout(700);
  await page.click('#bell');
  await shot(page, `bell-${name}`);
  await page.locator('#bell-list button', { hasText: 'From the EcoSync team' }).first().click();
  const dialog = page.locator('dialog.notice-dialog');
  await dialog.waitFor();
  check((await dialog.innerText()).includes('The end.'), `${name}: a team message opens in full`);
  const box = await dialog.boundingBox();
  check(box.x >= 0 && box.x + box.width <= size.width && box.y >= 0 && box.y + box.height <= size.height, `${name}: the window fits the screen`);
  await shot(page, `notice-${name}`);
  await page.keyboard.press('Escape');
  await dialog.waitFor({ state: 'detached' });
  check(await page.evaluate(() => document.activeElement.id) === 'bell', `${name}: Escape closes it and the bell has the focus`);
}
await page.click('#bell');
await page.locator('#bell-list button', { hasText: 'Your report was answered' }).click();
check((await page.locator('dialog.notice-dialog').innerText()).includes('We are looking at it'), 'an answered report opens with its answer');
await page.getByRole('link', { name: 'Open my reports' }).click();
await page.waitForURL(/problems/);

// 4. The Account panel counts days by the date: a report of yesterday afternoon is not "today" the next morning.
await boss.clock.setFixedTime(new Date('2026-12-28T13:54:00'));
const said4 = await boss.evaluate(() => ['2026-12-28 00:05:00', '2026-12-27 13:57:41', '2026-12-27 00:05:00', '2026-12-26 23:59:00'].map(ago));
check(said4.join(', ') === 'today, 1 day ago, 1 day ago, 2 days ago', `days are counted by the date (${said4.join(', ')})`);

await browser.close();
if (problems.length) { console.error(`\n${problems.length} problem(s):\n- ${problems.join('\n- ')}`); process.exit(1); }
console.log('\nAll checks passed.');
