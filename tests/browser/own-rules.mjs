// Browser test of a user's own rules and of the Admins' suggestions.
// Usage: node tests/browser/own-rules.mjs http://127.0.0.1:8090/ [user email] [manager email]
//   The user (password in OWN_PASSWORD, default the seed's) owns one place with a TV and no rules yet. Needs Playwright.
//   1. the user sees the suggestions, adds one with one press, and the UIU building's list stays hidden;
//   2. makes a rule of their own from a form that shows only the fields it needs, reads it back, pauses, edits and removes it;
//   3. nothing is wider than a phone's screen, in both themes;
//   4. an Admin stops offering a suggestion, and the user no longer sees it; then it is offered again.
// It adds one suggested rule to the place and removes it again.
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
const USER = process.argv[3] ?? 'qa_user_a@qa.test';
const MANAGER = process.argv[4] ?? 'superadmin@ecosync.local';
const PASSWORD = process.env.OWN_PASSWORD ?? 'EcoSync@2026';
const problems = [];
const check = (ok, what) => { console.log(`${ok ? 'ok  ' : 'FAIL'} ${what}`); if (!ok) problems.push(what); };
const browser = await chromium.launch();
const signIn = async (email, options = {}) => {
  const page = await (await browser.newContext({ viewport: { width: 1280, height: 900 }, ...options })).newPage();
  page.setDefaultTimeout(15000);
  page.on('pageerror', (e) => /ViewTransition|Transition was/.test(e.message) || check(false, `no script error: ${e.message}`));
  await page.goto(`${BASE}login.html`);
  await page.fill('#email', email);
  await page.fill('#password', PASSWORD);
  await page.click('#login-form button[type=submit]');
  await page.waitForURL(/dashboard|users/);
  return page;
};

const page = await signIn(USER);
await page.locator('.nav a[href="rules.html"]').click();
await page.locator('#suggested-list li').first().waitFor();
check(!await page.locator('#uiu-rules').isVisible() && await page.locator('#own').isVisible(), 'the user sees their own rules, not the UIU list');
check(await page.locator('#own-empty').isVisible(), 'none at first');
const offered = await page.locator('#suggested-list li').count();
check(offered >= 5, `${offered} suggestions`);
await page.getByRole('button', { name: 'Add Lights off in empty zones' }).click();
await page.locator('#own-list li').first().waitFor();
check((await page.locator('#own-list').innerText()).includes('Lights off in empty zones'), 'one press adds a suggestion');
check(await page.locator('#own-run').isChecked(), 'and lets the rules run');
check((await page.locator('#suggested-list').innerText()).includes('Added'), 'it is marked as added');

await page.click('#own-add');
check(await page.locator('#own-grace-row').isVisible() && !await page.locator('#own-times').isVisible(), 'an empty room asks how long, not when');
await page.selectOption('#own-condition', 'ALWAYS');
check(!await page.locator('#own-grace-row').isVisible() && await page.locator('#own-times').isVisible(), 'a set time asks when, not how long');
await page.selectOption('#own-action', 'TURN_OFF');
check(!(await page.locator('#own-target').innerText()).includes('Fridge'), 'a fridge is never offered to be switched off');
await page.selectOption('#own-target', { label: 'the TVs and speakers' });
check(await page.locator('#own-preview').innerText() === 'When it is between 22:00 and 06:00, then switch off the TVs and speakers.', 'the form reads the rule back');
await page.click('#own-save');
const own = page.locator('#own-list li', { hasText: 'Switch off the TVs and speakers' });
await own.waitFor();
check(true, 'their own rule is saved, with a name made from the sentence');
await own.getByRole('switch').press('Space');
await page.waitForFunction(() => /is now off/.test(document.getElementById('message').textContent));
check(await own.evaluate((li) => li.classList.contains('off')), 'it can be switched off alone');
await own.getByRole('button', { name: /^Edit/ }).click();
await page.fill('#own-name', 'Quiet nights');
await page.click('#own-save');
await page.locator('#own-list li', { hasText: 'Quiet nights' }).waitFor();
check(true, 'and changed');

for (const theme of ['light', 'dark']) {
  const phone = await signIn(USER, { viewport: { width: 375, height: 800 }, colorScheme: theme });
  await phone.goto(`${BASE}rules.html`);
  await phone.locator('#own-list li').first().waitFor();
  await phone.click('#own-add');
  check(await phone.evaluate(() => document.documentElement.scrollWidth <= innerWidth), `phone, ${theme}: nothing is wider than the screen`);
  await phone.close();
}

const boss = await signIn(MANAGER);
await boss.goto(`${BASE}users.html#suggested`);
await boss.getByRole('button', { name: 'Stop offering AC off in empty zones' }).click();
await boss.getByRole('button', { name: 'Offer AC off in empty zones' }).waitFor();
await page.reload();
await page.locator('#suggested-list li').first().waitFor();
check(await page.locator('#suggested-list li').count() === offered - 1, 'a suggestion the Admin takes back is gone for the user');
await boss.getByRole('button', { name: 'Offer AC off in empty zones' }).click();
await boss.getByRole('button', { name: 'Stop offering AC off in empty zones' }).waitFor();

for (const name of ['Quiet nights', 'Lights off in empty zones']) {
  await page.getByRole('button', { name: `Remove ${name}` }).click();
  await page.locator('#own-list li', { hasText: name }).waitFor({ state: 'detached' });
}
check(await page.locator('#own-empty').isVisible(), 'rules can be removed');

await browser.close();
if (problems.length) { console.log(`${problems.length} problem(s)`); process.exit(1); }
console.log('all passed');
