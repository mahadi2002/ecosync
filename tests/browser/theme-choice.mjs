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
const closes = (page) => page.waitForFunction(() => !document.querySelector('.theme-menu'), null, { timeout: 3000 }).then(() => true, () => false);
const pick = async (page, name) => { await page.click('.theme-toggle'); await page.getByRole('menuitemradio', { name }).click(); await closes(page); };

const page = await open({ colorScheme: 'dark' }, 'home.html');
check(await theme(page) === 'dark', 'a new visitor gets the theme of the device');
await page.click('.theme-toggle');
check((await page.getByRole('menuitemradio').allInnerTexts()).join() === 'Light,System,Dark', 'three lamps: Light, System and Dark');
check(await page.getByRole('menuitemradio', { checked: true }).innerText() === 'System', 'System is marked');
const lamps = await page.locator('.theme-lamp').evaluateAll((all) => all.map((l) => { const b = l.getBoundingClientRect(); return [Math.round(b.x + b.width / 2), b.y]; }));
check(lamps.every(([x]) => Math.abs(x - lamps[0][0]) <= 1) && lamps[0][1] < lamps[1][1] && lamps[1][1] < lamps[2][1], 'the lamps hang one under the other');
await page.keyboard.press('ArrowUp');
await page.keyboard.press('Enter');
check(await becomes(page, 'light'), 'the arrow keys and Enter choose Light');
check(await page.getByRole('menuitemradio', { checked: true }).innerText() === 'Light', 'the chosen lamp is marked before the wire goes');
check(await closes(page), 'the wire goes by itself after a choice');
check(await page.evaluate(() => document.activeElement.matches('.theme-toggle')), 'the focus goes back to the button');
await page.goto(`${BASE}login.html`);
check(await theme(page) === 'light', 'the choice stays on the next page');
await pick(page, 'System');
check(await theme(page) === 'dark', 'System goes back to the device');
await page.emulateMedia({ colorScheme: 'light' });
await page.waitForFunction(() => document.documentElement.dataset.theme === 'light', null, { timeout: 3000 }).catch(() => {});
check(await theme(page) === 'light', 'System follows the device when it changes');
await page.click('.theme-toggle');
await page.keyboard.press('Escape');
check(await page.locator('.theme-menu').count() === 0, 'Escape closes the menu');
await pick(page, 'Dark');
await page.goto(`${BASE}ecoboard.html`);
check(await theme(page) === 'dark', 'the Eco Board follows the choice');
const board = await open({ colorScheme: 'light' }, 'ecoboard.html');
check(await theme(board) === 'dark', 'the Eco Board is dark until somebody chooses');
const phone = await open({ viewport: { width: 320, height: 640 } }, 'home.html');
await phone.click('.theme-toggle');
await phone.waitForTimeout(400);
const box = await phone.locator('.theme-menu').boundingBox();
check(box.x >= 0 && box.x + box.width <= 320 && box.y + box.height <= 640, 'the lamps fit a 320 px screen');
const calm = await open({ reducedMotion: 'reduce', colorScheme: 'light' }, 'home.html');
await calm.click('.theme-toggle');
check(await calm.evaluate(() => document.querySelector('.theme-menu').getAnimations({ subtree: true }).length) === 0, 'nothing moves for a visitor who asked for less motion');
await calm.getByRole('menuitemradio', { name: 'Dark' }).click();
check(await theme(calm) === 'dark', 'and the theme changes at once');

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
