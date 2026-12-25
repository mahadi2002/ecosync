// The dashboard's "Start at": node tests/browser/start-time.mjs BASE EMAIL PASSWORD [shots folder]
// Needs a local server (never the live site: it replays the day), the UIU owner's account and Playwright.
import { chromium } from 'playwright';
const [, , base = 'http://127.0.0.1:8090/', email, password, shots] = process.argv;
if (!/^http:\/\/(127\.0\.0\.1|localhost)/.test(base)) throw new Error('Local servers only');
const browser = await chromium.launch();
let bad = 0;
const check = (what, ok, got = '') => { if (!ok) bad += 1; console.log(`${ok ? 'ok  ' : 'FAIL'} ${what}${ok ? '' : `: ${JSON.stringify(got)}`}`); };
const context = await browser.newContext({ viewport: { width: 1366, height: 900 } });
const page = await context.newPage();
const errors = []; const dialogs = [];
page.on('pageerror', (e) => errors.push(e.message));
page.on('dialog', (d) => { dialogs.push(d.message()); d.accept(); });
await page.goto(`${base}login.html`);
await page.fill('#email', email); await page.fill('#password', password);
await page.click('button[type=submit]');
await page.waitForURL(/dashboard/);
const clock = () => page.textContent('#sim-clock');
const go = async (time) => { await page.fill('#sim-from', time); await page.click('#sim-go'); };
const arrived = () => page.waitForFunction(() => document.querySelector('#sim-go').textContent === 'Go' && !document.querySelector('#sim-go').disabled, null, { timeout: 120000 });
await page.waitForFunction(() => !document.querySelector('#simulation').classList.contains('reserving') && !document.querySelector('#sim-go').disabled);
page.once('dialog', () => {}); await page.click('#sim-reset'); await page.waitForFunction(() => document.querySelector('#sim-clock').textContent === '00:00:00'); await arrived();
dialogs.length = 0;

let t = Date.now(); await go('11:30');
await page.waitForFunction(() => !document.querySelector('#sim-jump').hidden && document.querySelector('#sim-jump-bar').value > 0, null, { timeout: 30000 });
check('other buttons wait', await page.isDisabled('#sim-play') && await page.isDisabled('#sim-reset') && await page.isDisabled('#sim-from'));
check('Go says Stop', await page.textContent('#sim-go') === 'Stop');
if (shots) await page.locator('#simulation').screenshot({ path: `${shots}/jump-1366.png` });
await arrived();
console.log(`     00:00 to 11:30 in ${((Date.now() - t) / 1000).toFixed(1)} s`);
check('11:30, paused', await clock() === '11:30:00' && await page.textContent('#sim-status') === 'Paused', await clock());
check('from 00:00 it asks nothing', dialogs.length === 0, dialogs);
check('says it is ready', /Ready at 11:30/.test(await page.textContent('#sim-last')), await page.textContent('#sim-last'));
check('Play has the focus', await page.evaluate(() => document.activeElement.id) === 'sim-play');

await go('11:45'); await arrived();
check('later: goes on without a question', await clock() === '11:45:00' && dialogs.length === 0, [await clock(), dialogs]);

await go('02:00'); await arrived();
check('earlier: asks, then plays from 00:00', await clock() === '02:00:00' && dialogs.length === 1 && /from 00:00/.test(dialogs[0]), [await clock(), dialogs]);

await go('20:00'); await page.waitForFunction(() => document.querySelector('#sim-clock').textContent >= '04:00:00', null, { timeout: 30000 });
await page.click('#sim-go'); await arrived();
check('Stop ends it early, paused', await clock() < '20:00:00' && /Stopped at/.test(await page.textContent('#sim-last')) && await page.textContent('#sim-status') === 'Paused', await clock());

await page.click('#sim-play'); await page.waitForFunction(() => document.querySelector('#sim-status').textContent === 'Running');
await page.waitForTimeout(1500); const from = await clock(); const next = `${String(Number(from.slice(0, 2)) + 1).padStart(2, '0')}:30`;
await page.fill('#sim-from', next); await page.press('#sim-from', 'Enter'); await arrived();
check('while it runs, with Enter: arrives paused', (await clock()).startsWith(next) && await page.textContent('#sim-status') === 'Paused', [next, await clock()]);
await page.fill('#sim-from', ''); await page.click('#sim-go');
check('an empty time does nothing', (await clock()).startsWith(next));
await page.fill('#sim-from', '08:00');

for (const width of [1920, 768, 390, 320]) {
  await page.setViewportSize({ width, height: 844 });
  for (const scheme of ['light', 'dark']) {
    await page.evaluate((s) => { document.documentElement.dataset.theme = s; }, scheme);
    const wide = await page.evaluate(() => document.documentElement.scrollWidth - innerWidth);
    check(`${width} ${scheme}: nothing sticks out`, wide <= 0, wide);
    if (shots) await page.locator('#simulation').screenshot({ path: `${shots}/start-${width}-${scheme}.png` });
  }
}
check('no page errors', errors.length === 0, errors);
await browser.close();
console.log(bad ? `${bad} FAILED` : 'PASS');
process.exit(bad ? 1 : 0);
