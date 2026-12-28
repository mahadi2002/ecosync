// Browser test of "Sense, decide, act, show" on the home page: the line that joins the four steps never crosses a number,
// also while the mouse is on a card. Usage: node tests/browser/home-steps.mjs http://127.0.0.1:8090/
//   BASE serves public/. No database needed. Needs Playwright with Chromium.
//   Each number is photographed with and without the line: both pictures must be the same.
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

await Promise.all([['light', 1530], ['dark', 1530], ['light', 980]].map(async ([theme, width]) => {
  const page = await browser.newPage({ viewport: { width, height: 760 } });
  page.on('pageerror', (e) => problems.push(`page error: ${e.message}`));
  await page.goto(`${BASE}home.html`);
  await page.evaluate((name) => { document.documentElement.dataset.theme = name; }, theme);
  await page.locator('.loop').scrollIntoViewIfNeeded();
  await page.waitForTimeout(1500); // the cards' own entrance
  // Nothing moves from here on, so two pictures of the same thing are the same.
  await page.evaluate(() => {
    const still = new CSSStyleSheet();
    still.replaceSync('*, *::before, *::after { animation: none !important; transition: none !important; } .loop-run { visibility: hidden; }');
    document.adoptedStyleSheets = [still];
  });
  const line = (shown) => page.evaluate((on) => { document.querySelector('.loop-rail').style.visibility = on ? '' : 'hidden'; }, shown);
  const both = async (clip) => {
    await line(true);
    const on = await page.screenshot({ clip });
    await line(false);
    const off = await page.screenshot({ clip });
    await line(true);
    return on.equals(off);
  };
  const badge = (i) => page.locator('.step .num').nth(i).boundingBox();
  const at = `${theme} ${width}`;

  await page.mouse.move(2, 2);
  const rest = await badge(0);
  const next = await badge(1);
  check(!(await both({ x: rest.x + rest.width + 6, y: rest.y, width: next.x - rest.x - rest.width - 12, height: rest.height })), `${at}: the line joins the steps`);
  check(await page.evaluate(() => {
    const middle = (e) => { const r = e.getBoundingClientRect(); return [r.left + r.width / 2, r.top + r.height / 2]; };
    const rail = document.querySelector('.loop-rail').getBoundingClientRect();
    const [first, , , last] = [...document.querySelectorAll('.step .num')].map(middle);
    return Math.abs(rail.left - first[0]) < 1.5 && Math.abs(rail.right - last[0]) < 1.5 && Math.abs(rail.top + rail.height / 2 - first[1]) < 1.5;
  }), `${at}: it runs from the middle of the first number to the middle of the last one`);
  for (let i = 0; i < 4; i += 1) {
    await page.locator('.step').nth(i).hover();
    const box = await badge(i);
    check(await both(box), `${at}: no line through number ${i + 1} while its card is hovered`);
  }
  await page.close();
}));

await browser.close();
if (problems.length) { console.error(`\n${problems.length} problem(s):\n- ${problems.join('\n- ')}`); process.exit(1); }
console.log('\nAll checks passed.');
