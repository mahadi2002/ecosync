// Browser test of the public page "Fair bill split".
// Usage: node tests/browser/bill-split.mjs http://127.0.0.1:8090/ [folder for pictures]
//   1. the example is split at once, and the shares add up to the bill;
//   2. rooms can be added and removed, wrong input is explained in words;
//   3. a name with HTML in it stays text, and no name is sent to the server;
//   4. on a laptop, a 375 and a 320 px phone, in both themes, nothing is wider than the screen.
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
const problems = [];
const check = (ok, what) => { console.log(`${ok ? 'ok  ' : 'FAIL'} ${what}`); if (!ok) problems.push(what); };
const browser = await chromium.launch();
const open = async (width, height, colorScheme) => {
  const page = await (await browser.newContext({ viewport: { width, height }, colorScheme })).newPage();
  page.on('pageerror', (e) => check(false, `script error: ${e.message}`));
  page.on('console', (m) => { if (m.type() === 'error' && !m.text().includes('400')) check(false, `console: ${m.text()}`); });
  await page.goto(`${BASE}bill-split.html`);
  await page.locator('#result').waitFor();
  return page;
};

const page = await open(1280, 900, 'light');
const sent = [];
page.on('request', (r) => sent.push(decodeURIComponent(r.url())));
const amounts = () => page.$$eval('.split-share strong', (all) => all.map((e) => Number(e.textContent.replace(/[^\d.]/g, ''))));
const total = async () => Number((await page.locator('#total').innerText()).split('BDT')[1].replace(/[^\d.]/g, ''));
const split = async () => {
  const answer = page.waitForResponse(/bill-split\.php/);
  await page.click('#split-form button[type=submit]');
  await answer;
  await page.waitForTimeout(100);
};

check((await total()) === 3583.65, 'the example costs BDT 3,583.65');
check(JSON.stringify(await amounts()) === '[2802.45,390.6,390.6]', 'the room with the AC pays for the dear steps');
await page.click('#add-room');
const rows = page.locator('.split-room');
check((await rows.count()) === 4, 'a room is added');
await rows.nth(3).locator('input').first().fill('<b>Sami</b>');
await rows.nth(3).locator('input').nth(1).fill('100');
await split();
check((await page.locator('.split-share').nth(3).innerText()).includes('<b>Sami</b>'), 'a name stays text');
check(!sent.some((u) => u.includes('Sami')), 'no name is sent');
check(Math.abs((await amounts()).reduce((a, b) => a + b, 0) - await total()) < 0.005, 'the shares add up to the bill');
await rows.nth(0).locator('button').click();
check((await rows.count()) === 3 && await rows.nth(0).locator('input').nth(1).getAttribute('aria-label') === 'Units of room 1', 'a room is removed and the others count from 1');
await rows.nth(0).locator('input').nth(1).fill('many');
await split();
check((await page.locator('#message').innerText()).includes('must be a number') && await page.locator('#result').isHidden(), 'wrong input is explained');
await rows.nth(0).locator('input').nth(1).fill('60');
await split();
check(await page.locator('#message').isHidden() && await page.locator('#result').isVisible(), 'and gone after the correction');
for (const typed of ['1,200', '\u09e7,\u09e8\u09e6\u09e6']) {
  await rows.nth(0).locator('input').nth(1).fill(typed);
  await split();
  check((await page.locator('.split-share').count()) === 3 && (await page.locator('.split-share').first().innerText()).includes('1,200 units'), `${typed.length} signs with a comma are one number of 1,200`);
}
await rows.nth(0).locator('input').nth(1).fill('12,5');
await page.click('#split-form button[type=submit]');
check((await page.locator('#message').innerText()).includes('without a comma') && await page.locator('#result').isHidden(), 'a comma that could mean two things is asked about');
await rows.nth(0).locator('input').nth(1).fill('60');
await split();

for (const [width, height] of [[1280, 900], [375, 812], [320, 640]]) {
  for (const scheme of ['light', 'dark']) {
    const p = await open(width, height, scheme);
    const wide = await p.evaluate(() => document.documentElement.scrollWidth - innerWidth);
    check(wide <= 0, `${width} px ${scheme}: fits`);
    check(await p.$$eval('.split-room input', (all) => all.every((i) => i.scrollWidth <= i.clientWidth)), `${width} px ${scheme}: the fields show their text`);
    await p.waitForTimeout(1200); // the page fades in
    if (process.argv[3]) await p.screenshot({ path: join(process.argv[3], `split-${width}-${scheme}.png`), fullPage: true });
  }
}
await browser.close();
console.log(problems.length ? `${problems.length} FAILED` : 'all passed');
process.exit(problems.length ? 1 : 0);
