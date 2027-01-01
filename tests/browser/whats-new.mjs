// Browser test of "What's new": the line on the first page, the dot, the page with its filters, and who sees what.
// Usage: QA_PASS=... node tests/browser/whats-new.mjs http://127.0.0.1:8090/ [user email] [manager email]
//   BASE serves public/ with the seeded database. Both accounts are older than the newest update, with the same password.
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
const PASSWORD = process.env.QA_PASS ?? '';
const problems = [];
const check = (ok, what) => { if (!ok) problems.push(what); console.log(`${ok ? 'ok  ' : 'FAIL'} ${what}`); };
const updates = await (await fetch(`${BASE}whats-new.json`)).json();
const latest = updates[0];
const everybody = updates.flatMap((u) => u.items).filter((i) => i.for === undefined);
const browser = await chromium.launch();

async function open(email, options = {}) {
  const page = await (await browser.newContext({ viewport: { width: 1280, height: 900 }, ...options })).newPage();
  page.on('pageerror', (e) => { if (!/transition/i.test(e.message)) problems.push(`${email} page error: ${e.message}`); });
  await page.goto(`${BASE}login.html`);
  await page.fill('#email', email);
  await page.fill('#password', PASSWORD);
  await page.click('#login-form button[type=submit]');
  await page.waitForURL((u) => !/login/.test(u.pathname));
  await page.waitForSelector('#news-link', { state: 'attached' });
  return page;
}

async function user() {
  const page = await open(USER);
  check((await page.locator('.news-line').textContent()).includes(latest.title), 'User: the dashboard names the newest update');
  check(await page.locator('#profile .news-dot').count() === 1, 'User: a dot on the account button');
  await page.goto(`${BASE}zones.html`);
  await page.waitForSelector('#news-link', { state: 'attached' });
  check(await page.locator('.news-line').count() === 0, 'User: no line on other pages');
  await page.goto(`${BASE}whats-new.html`);
  await page.waitForSelector('#latest-title');
  const shown = () => page.locator('.news-item:visible').count();
  check(await shown() === everybody.length, `User: sees the ${everybody.length} changes for everybody, none for the Admins or UIU`);
  check(await page.locator('#register b').count() === 4, 'the register has four drums');
  for (const kind of ['solved', 'improved', 'new']) {
    await page.click(`#filter [data-kind=${kind}]`);
    check(await shown() === everybody.filter((i) => i.kind === kind).length, `filter ${kind}`);
  }
  await page.click('#filter [data-kind=""]');
  check(await shown() === everybody.length, 'Everything shows them all again');
  await page.goto(`${BASE}dashboard.html`);
  await page.waitForSelector('#news-link', { state: 'attached' });
  check(await page.locator('.news-line').count() === 0 && await page.locator('.news-dot').count() === 0, 'User: read, so no line and no dot any more');
}

async function manager() {
  const page = await open(MANAGER);
  await page.click('.news-close');
  await page.reload();
  await page.waitForSelector('#news-link', { state: 'attached' });
  check(await page.locator('.news-line').count() === 0, 'Manager: a closed line stays closed');
  check(await page.locator('#profile .news-dot').count() === 1, 'Manager: the dot stays until it is read');
  await page.click('#profile');
  await page.click('#news-link');
  await page.waitForSelector('#latest-title:visible');
  check(/whats-new/.test(page.url()), 'Manager: the page opens and does not send them back to the panel');
  check(await page.locator('.news-item:visible').count() === updates.flatMap((u) => u.items).length, 'Manager: sees everything');
  check(await page.locator('.nav a:visible').count() === 1, 'Manager: one link in the menu, Home');
}

async function small() {
  for (const colorScheme of ['light', 'dark']) {
    const page = await open(MANAGER, { viewport: { width: 320, height: 640 }, colorScheme, isMobile: true, hasTouch: true });
    const line = await page.locator('.news-line').boundingBox();
    check(line !== null && line.x >= 0 && line.x + line.width <= 320 && line.y + line.height <= 640, `320 px ${colorScheme}: the line fits`);
    await page.goto(`${BASE}whats-new.html`);
    await page.waitForSelector('#latest-title:visible');
    check(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), `320 px ${colorScheme}: no sideways scroll`);
  }
  const calm = await open(MANAGER, { reducedMotion: 'reduce' });
  await calm.goto(`${BASE}whats-new.html`);
  await calm.waitForSelector('#latest-title:visible');
  check(await calm.evaluate(() => document.getAnimations().filter((a) => a.playState === 'running' && /disc|drum/.test(a.animationName ?? '')).length) === 0, 'less motion asked for: the disc stands still');
}

await Promise.all([user(), manager(), small()].map((run) => run.catch((e) => problems.push(e.message.split('\n')[0]))));
await browser.close();
console.log(problems.length === 0 ? 'PASS' : `FAILED: ${problems.length}\n${problems.join('\n')}`);
process.exit(problems.length === 0 ? 0 : 1);
