// Browser test of the theme choice (System, Light, Dark) and of the drawings in both themes.
// Usage: node tests/browser/theme-choice.mjs http://127.0.0.1:8090/
//   BASE serves public/. No database needed. Needs Playwright with Chromium.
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
const check = (ok, what) => { if (!ok) problems.push(what); console.log(`${ok ? 'ok  ' : 'FAIL'} ${what}`); };
const browser = await chromium.launch();
const open = async (options, file) => {
  const page = await (await browser.newContext({ viewport: { width: 1500, height: 860 }, ...options })).newPage();
  page.on('pageerror', (e) => problems.push(`page error: ${e.message}`));
  await page.goto(BASE + file);
  return page;
};
const theme = (page) => page.evaluate(() => document.documentElement.dataset.theme);
const becomes = (page, want) => page.waitForFunction((t) => document.documentElement.dataset.theme === t, want, { timeout: 3000 }).then(() => true, () => false);
const cord = (page) => page.getByRole('slider', { name: 'Theme' });
const says = (page) => cord(page).getAttribute('aria-valuetext');
const settled = (page) => page.waitForFunction(() => !document.querySelector('.blind'), null, { timeout: 4000 }).then(() => true, () => false);
const pull = async (page, by, half) => {
  const box = await cord(page).boundingBox();
  const x = box.x + box.width / 2;
  const y = box.y + box.height / 2;
  await page.mouse.move(x, y);
  await page.mouse.down();
  await page.mouse.move(x, y + by / 2, { steps: 4 });
  const seen = half ? await half() : undefined;
  await page.mouse.move(x, y + by, { steps: 4 });
  await page.mouse.up();
  return seen;
};

const page = await open({ colorScheme: 'dark' }, 'home.html');
check(await theme(page) === 'dark' && await says(page) === 'System', 'a new visitor gets the theme of the device');
await cord(page).focus();
await page.keyboard.press('ArrowUp');
check(await becomes(page, 'light') && await says(page) === 'Light', 'the arrow key pushes the blind up to Light');
check(await settled(page), 'the blind is gone afterwards');
await page.keyboard.press('End');
check(await becomes(page, 'dark') && await says(page) === 'Dark', 'End pulls it down to Dark');
await settled(page);
await page.keyboard.press('Enter');
check(await becomes(page, 'light'), 'Enter goes on from Dark to Light');
await settled(page);
await page.goto(`${BASE}login.html`);
check(await theme(page) === 'light', 'the choice stays on the next page');
const half = await pull(page, 170, () => page.evaluate(() => ({ at: new DOMMatrix(getComputedStyle(document.querySelector('.blind div')).transform).m42 / innerHeight, theme: document.documentElement.dataset.theme })));
check(half.at < -0.2 && half.at > -0.8 && half.theme === 'light', `half way down the blind covers half of the page (${half.at.toFixed(2)})`);
check(await becomes(page, 'dark') && await says(page) === 'System', 'one long pull is one step: System, which is dark on this device');
check(await settled(page), 'the blind opens by itself');
await pull(page, 60);
check(await says(page) === 'Dark' && await theme(page) === 'dark' && await settled(page), 'the next pull: Dark');
await pull(page, 60);
check(await says(page) === 'Light' && await becomes(page, 'light') && await settled(page), 'one more pull: round to Light');
await pull(page, -60);
check(await says(page) === 'Light' && await settled(page), 'Light is the top: pushing up stays there');
await pull(page, 10);
check(await says(page) === 'Light' && await settled(page), 'a pull of a few pixels changes nothing');
await pull(page, 60); await settled(page); await pull(page, 60); await settled(page); await pull(page, -170);
check(await says(page) === 'System' && await settled(page), 'pushed up from Dark: System');
await page.emulateMedia({ colorScheme: 'light' });
check(await becomes(page, 'light'), 'System follows the device when it changes');
await cord(page).hover();
check((await page.locator('.cord-stops span').allInnerTexts()).join() === 'Light,System,Dark', 'beside the cord stand Light, System and Dark, one under the other');
await page.locator('.cord-stops').getByText('Dark').click();
check(await becomes(page, 'dark'), 'a click on a name picks it');
await settled(page);
for (let i = 0; i < 4; i += 1) await cord(page).click();
check(await settled(page) && await says(page) === 'Light' && await theme(page) === 'light', 'four quick taps end at the right one');
await cord(page).press('End');
await settled(page);
await page.goto(`${BASE}ecoboard.html`);
check(await theme(page) === 'dark', 'the Eco Board follows the choice');
const board = await open({ colorScheme: 'light' }, 'ecoboard.html');
check(await theme(board) === 'dark', 'the Eco Board is dark until somebody chooses');
const phone = await open({ viewport: { width: 320, height: 640 }, hasTouch: true }, 'home.html');
await cord(phone).tap();
await phone.waitForTimeout(200);
const box = await phone.locator('.cord-stops').boundingBox();
check(box.x >= 0 && box.x + box.width <= 320, 'the names fit a 320 px screen');
// A finger on a tablet, on a light and on a dark device: short, normal and long pulls all go one step.
for (const colorScheme of ['light', 'dark']) {
  const tablet = await open({ viewport: { width: 1200, height: 800 }, hasTouch: true, isMobile: true, colorScheme }, 'home.html');
  const touch = await tablet.context().newCDPSession(tablet);
  const names = [await says(tablet)];
  for (const by of [170, 60, 300, 35, 110, 170]) {
    const at = await cord(tablet).boundingBox();
    const point = (d) => [{ x: at.x + at.width / 2, y: at.y + at.height / 2 + d }];
    await touch.send('Input.dispatchTouchEvent', { type: 'touchStart', touchPoints: point(0) });
    for (let i = 1; i <= 5; i += 1) await touch.send('Input.dispatchTouchEvent', { type: 'touchMove', touchPoints: point((by * i) / 5) });
    await touch.send('Input.dispatchTouchEvent', { type: 'touchEnd', touchPoints: [] });
    await settled(tablet);
    names.push(await says(tablet));
  }
  check(names.join() === 'System,Dark,Light,System,Dark,Light,System', `pulled by a finger, ${colorScheme} device: ${names.join(', ')}`);
  check(await theme(tablet) === colorScheme, 'and System shows the theme of the device');
}
const calm = await open({ reducedMotion: 'reduce', colorScheme: 'light' }, 'home.html');
await cord(calm).press('End');
check(await theme(calm) === 'dark' && await calm.locator('.blind').count() === 0, 'without a moving blind for a visitor who asked for less motion');

// The outlines of the drawings stand out from what is behind them (3:1), in both themes.
for (const colorScheme of ['light', 'dark']) {
  for (const [file, outlines, behind] of [['login.html', ['.as-body', '.as-line', '.as-wheel'], 'body'], ['home.html', ['.a-ln', '.a-body', '.a-car'], '.scene']]) {
    const drawn = await open({ colorScheme }, file);
    const ratios = await drawn.evaluate(([list, back]) => {
      const light = (color) => {
        const [r, g, b] = color.match(/[\d.]+/g).map(Number).map((v) => v / 255).map((v) => (v <= 0.03928 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4));
        return 0.2126 * r + 0.7152 * g + 0.0722 * b;
      };
      const ground = light(getComputedStyle(document.querySelector(back)).backgroundColor);
      return list.map((s) => { const line = light(getComputedStyle(document.querySelector(s)).stroke); return (Math.max(line, ground) + 0.05) / (Math.min(line, ground) + 0.05); });
    }, [outlines, behind]);
    check(ratios.every((r) => r >= 3), `${file} ${colorScheme}: outlines ${ratios.map((r) => r.toFixed(1)).join(', ')} to 1`);
  }
}

await browser.close();
if (problems.length) { console.error(`\n${problems.length} problem(s):\n- ${problems.join('\n- ')}`); process.exit(1); }
console.log('\nAll checks passed.');
