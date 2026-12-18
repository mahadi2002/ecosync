// Usage: node site/tests/smoke.mjs [baseUrl] [distDir]   (defaults http://127.0.0.1:8098/ and site/dist next to this script)
// distDir must be the folder the server is serving. Opens every .html file in it in Chromium at 390x844 and 1280x800.
import { createRequire } from 'node:module';
import { existsSync, readdirSync, statSync } from 'node:fs';
import { join, relative, dirname, sep } from 'node:path';
import { fileURLToPath } from 'node:url';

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
const dist = process.argv[3] || join(dirname(fileURLToPath(import.meta.url)), '..', 'dist');

if (!existsSync(dist)) {
  console.error(`FAIL no build at ${dist}: run php site/build.php first`);
  process.exit(1);
}

function walk(dir) {
  return readdirSync(dir).flatMap((e) => {
    const p = join(dir, e);
    return statSync(p).isDirectory() ? walk(p) : p.endsWith('.html') ? [p] : [];
  });
}

const pages = walk(dist).map((p) => relative(dist, p).split(sep).join('/')).sort();
if (pages.length === 0) {
  console.error(`FAIL no .html files under ${dist}`);
  process.exit(1);
}

const passes = [
  { name: '390', viewport: { width: 390, height: 844 }, sideways: true },
  { name: '1280', viewport: { width: 1280, height: 800 }, sideways: false },
];

const browser = await chromium.launch();
let failed = false;
for (const pass of passes) {
  const context = await browser.newContext({ viewport: pass.viewport });
  for (const path of pages) {
    const problems = [];
    const page = await context.newPage();
    page.on('console', (m) => m.type() === 'error' && problems.push(`console error: ${m.text()}`));
    page.on('pageerror', (e) => problems.push(`page error: ${e.message}`));
    page.on('requestfailed', (r) => problems.push(`request failed: ${r.url()} (${r.failure()?.errorText})`));
    page.on('response', (r) => r.status() >= 400 && problems.push(`HTTP ${r.status()}: ${r.url()}`));
    try {
      const res = await page.goto(base + path, { waitUntil: 'networkidle' });
      if (!res || res.status() >= 400) problems.push(`page HTTP ${res ? res.status() : 'none'}`);
      if (pass.sideways) {
        const over = await page.evaluate(
          () => document.documentElement.scrollWidth > document.documentElement.clientWidth + 1,
        );
        if (over) problems.push('sideways scroll');
      }
    } catch (e) {
      problems.push(`navigation: ${e.message}`);
    }
    await page.close();
    const label = `${path} @${pass.name}`;
    if (problems.length) {
      failed = true;
      console.log(`FAIL ${label}: ${[...new Set(problems)].join('; ')}`);
    } else {
      console.log(`OK ${label}`);
    }
  }
  await context.close();
}
await browser.close();
process.exit(failed ? 1 : 0);
