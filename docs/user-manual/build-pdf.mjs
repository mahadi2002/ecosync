// Builds EcoSync-User-Manual.pdf from pictures-v2/manual.html.
// Usage: node docs/user-manual/build-pdf.mjs   (needs Playwright with Chromium, like docs/presentation/build-pdf.mjs)
// With --public it writes public/user-manual.pdf, the copy on the website: the same, without the last chapter
// (Appendices: the UIU building operator, Admin and Super Admin).
// It prints twice: the first print tells on which page each chapter starts, the second has those numbers in the contents.
import { createRequire } from 'node:module';
import { execFileSync, execSync } from 'node:child_process';
import { dirname, join } from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';

let chromium; // a local playwright install, else the global one
try {
  ({ chromium } = await import('playwright'));
} catch {
  ({ chromium } = createRequire(join(execSync('npm root -g').toString().trim(), 'x.js'))('playwright'));
}

const here = dirname(fileURLToPath(import.meta.url));
const forSite = process.argv.includes('--public');
const pdf = forSite ? join(here, '../../public/user-manual.pdf') : join(here, 'EcoSync-User-Manual.pdf');
const browser = await chromium.launch();
const page = await browser.newPage();
await page.goto(pathToFileURL(join(here, 'pictures-v2/manual.html')).href, { waitUntil: 'load' });
await page.evaluate(() => document.fonts.ready);
if (forSite) {
  await page.evaluate(() => {
    const appendices = document.getElementById('c20');
    while (appendices.nextSibling) appendices.nextSibling.remove();
    appendices.remove();
    document.querySelector('.toc a[href="#c20"]').remove();
  });
}
const missing = await page.evaluate(() => [...document.images].filter((i) => !i.naturalWidth).map((i) => i.src));
if (missing.length) throw new Error(`Missing pictures: ${missing}`);

// Header and page number: every chapter gets its own named page, with its title at the top right.
await page.evaluate(() => {
  const text = 'font:8.5pt Inter,sans-serif;color:#52525c;vertical-align:bottom;margin-bottom:20pt;padding-bottom:3.5pt;border-bottom:1.2pt solid #facc15';
  let css = `@page{@top-left{content:"EcoSync User Manual";text-align:left;${text}}@top-right{content:"";${text}}
    @bottom-center{content:counter(page);font:9pt Inter,sans-serif}}
    @page:first{@top-left{content:none}@top-right{content:none}@bottom-center{content:none}}`;
  for (const h1 of document.querySelectorAll('h1[id]')) {
    const chapter = document.createElement('section');
    h1.before(chapter);
    for (let n = h1, next; n && (n === h1 || n.nodeName !== 'H1'); n = next) {
      next = n.nextSibling;
      chapter.append(n);
    }
    chapter.style.page = h1.id;
    const title = `${h1.firstChild.textContent}  ${[...h1.childNodes].slice(1).map((n) => n.textContent).join('')}`;
    css += `@page ${h1.id}{@top-right{content:${JSON.stringify(title)};white-space:pre;text-align:right}}`;
  }
  document.head.append(Object.assign(document.createElement('style'), { textContent: css }));
});

const print = () => page.pdf({ path: pdf, preferCSSPageSize: true, printBackground: true, outline: true, tagged: true });

// Reads the page of every link target from the printed file: { which: 3, c3: 4, ... }
function pagesOf(bytes) {
  const s = bytes.toString('latin1');
  const objects = new Map([...s.matchAll(/(?:^|\n)(\d+) 0 obj\n([\s\S]*?)\nendobj/g)].map((m) => [m[1], m[2]]));
  const refs = (o) => [...(o.match(/\/Kids \[([^\]]*)\]/)?.[1] ?? '').matchAll(/(\d+) 0 R/g)].map((m) => m[1]);
  const walk = (id) => (/\/Type \/Pages\b/.test(objects.get(id)) ? refs(objects.get(id)).flatMap(walk) : [id]);
  const order = walk(s.match(/\/Type \/Catalog\s*\/Pages (\d+) 0 R/)[1]);
  const dests = objects.get(s.match(/\/Dests (\d+) 0 R/)[1]);
  return Object.fromEntries([...dests.matchAll(/\/(\w+) \[(\d+) 0 R/g)].map((m) => [m[1], order.indexOf(m[2]) + 1]));
}

const first = pagesOf(await print());
await page.evaluate((pages) => {
  for (const a of document.querySelectorAll('.toc a')) a.querySelector('b').textContent = pages[a.hash.slice(1)] || '?';
}, first);
const second = pagesOf(await print());
await browser.close();
if (JSON.stringify(first) !== JSON.stringify(second)) throw new Error('The page numbers moved between the two prints.');
console.log('chapters start on pages', second);

try {
  execFileSync('python', [join(here, 'shrink-pdf.py'), pdf], { stdio: 'inherit' });
} catch {
  console.warn('The PDF is right but larger than it has to be: shrink-pdf.py needs Python with pymupdf, pillow and numpy.');
}
