// Builds slides.pdf, project-show.pdf and poster.pdf from their HTML sources (SCRUM-87, SCRUM-130).
// Usage: node docs/presentation/build-pdf.mjs   (needs Playwright with Chromium, like the demo dry run)
import { createRequire } from 'node:module';
import { execSync } from 'node:child_process';
import { dirname, join } from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';

let chromium; // a local playwright install, else the global one
try {
  ({ chromium } = await import('playwright'));
} catch {
  ({ chromium } = createRequire(join(execSync('npm root -g').toString().trim(), 'x.js'))('playwright'));
}

const here = dirname(fileURLToPath(import.meta.url));
const browser = await chromium.launch();
const page = await browser.newPage();
for (const [name, size] of [['slides', { width: '1920px', height: '1080px' }], ['project-show', { width: '1920px', height: '1080px' }], ['poster', { width: '297mm', height: '420mm' }]]) {
  await page.goto(pathToFileURL(join(here, `${name}.html`)).href, { waitUntil: 'networkidle' });
  await page.evaluate(() => document.fonts.ready);
  await page.pdf({ path: join(here, `${name}.pdf`), ...size, printBackground: true, preferCSSPageSize: true });
  console.log(`wrote ${name}.pdf`);
}
await browser.close();
