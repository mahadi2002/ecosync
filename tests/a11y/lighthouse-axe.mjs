// SCRUM-81: Lighthouse (accessibility, mobile) + axe-core on every app page, signed in as the Super Admin.
const { chromium } = (await import('node:module')).createRequire(import.meta.url)('playwright');
import lighthouse from 'lighthouse';
import fs from 'node:fs';
import os from 'node:os';
import { createRequire } from 'node:module';
const require = createRequire(import.meta.url);
const axeSrc = fs.readFileSync(require.resolve('axe-core/axe.min.js'), 'utf8');
const [base, outDir, token] = process.argv.slice(2);
const pages = ['login', 'signup', 'dashboard', 'zones', 'reports', 'alerts', 'rules', 'planner', 'users', 'weekly', 'monthly', 'setup', 'ecoboard', 'checkin'];
const only = process.env.ONLY ? process.env.ONLY.split(',') : pages;
const port = 9333;
fs.rmSync(process.env.A11Y_PROFILE || (os.tmpdir() + '/ecosync-a11y-profile'), { recursive: true, force: true });
const ctx = await chromium.launchPersistentContext(process.env.A11Y_PROFILE || (os.tmpdir() + '/ecosync-a11y-profile'), { args: [`--remote-debugging-port=${port}`] });
const page = ctx.pages()[0] ?? await ctx.newPage();
const OPEN = { zones: ['#zone-add', '#device-add'], rules: ['#rule-add'] };
async function axeRun(label) {
  await page.addScriptTag({ content: axeSrc });
  return page.evaluate(async () => (await window.axe.run(document, { runOnly: ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa'] })).violations.map(v => ({ id: v.id, impact: v.impact, n: v.nodes.length, t: v.nodes.slice(0, 3).map(x => x.target.join(' ')) })));
}
async function login() {
  await page.goto(base + 'login.html', { waitUntil: 'networkidle' });
  await page.fill('#email', 'superadmin@ecosync.local');
  await page.fill('#password', 'EcoSync@2026');
  await Promise.all([page.waitForURL(/dashboard/), page.click('button[type=submit]')]);
}
const results = {};
for (const name of only) {
  const anon = name === 'login' || name === 'signup' || name === 'checkin';
  if (anon) { await ctx.clearCookies(); } else { const c = await ctx.cookies(); if (!c.some(x => x.name === 'ecosync_session')) await login(); else { await page.goto(base + 'dashboard.html'); if (page.url().includes('login')) await login(); } }
  const url = base + name + '.html' + (name === 'checkin' ? '?token=' + token : '');
  const audit = () => lighthouse(url, { port, output: 'html', onlyCategories: ['accessibility'], disableStorageReset: true, logLevel: 'error' }, undefined);
  let lh = await audit();
  // Lighthouse opens its own tab: if it was sent to the login page, sign in again and redo it once.
  if (!anon && lh.lhr.finalDisplayedUrl.includes('login')) { await login(); lh = await audit(); }
  if (!lh.lhr.finalDisplayedUrl.startsWith(url.split('?')[0])) throw new Error(`${name}: Lighthouse ended on ${lh.lhr.finalDisplayedUrl}`);
  const failed = Object.values(lh.lhr.audits).filter(a => a.score === 0 && a.scoreDisplayMode === 'binary').map(a => a.id);
  fs.writeFileSync(`${outDir}/${name}.html`, lh.report);
  await page.goto(url, { waitUntil: 'networkidle' });
  await page.waitForTimeout(800);
  const axe = await axeRun();
  for (const sel of OPEN[name] ?? []) { const b = await page.$(sel); if (b && await b.isVisible()) await b.click(); }
  let axeOpen = OPEN[name] ? await axeRun() : [];
  if (name === 'setup') {
    // The wizard: every step, filled in with the sample flat. Not saved, so the data stays as it was.
    await page.click('#sample'); await page.waitForTimeout(400);
    for (let step = 0; step < 6; step++) {
      axeOpen = axeOpen.concat((await axeRun()).map((v) => ({ ...v, step })));
      if (!(await page.isVisible('#next'))) break;
      await page.click('#next'); await page.waitForTimeout(400);
    }
  }
  await page.evaluate(() => localStorage.setItem('ecosync-theme', 'dark'));
  await page.reload({ waitUntil: 'networkidle' }); await page.waitForTimeout(800);
  for (const sel of OPEN[name] ?? []) { const b = await page.$(sel); if (b && await b.isVisible()) await b.click(); }
  const axeDark = await axeRun();
  await page.evaluate(() => localStorage.removeItem('ecosync-theme'));
  results[name] = { score: Math.round(lh.lhr.categories.accessibility.score * 100), lhUrl: lh.lhr.finalDisplayedUrl, failed, axe, axeOpen, axeDark, final: page.url() };
  console.log(name, JSON.stringify(results[name]));
}
fs.writeFileSync(`${outDir}/results.json`, JSON.stringify(results, null, 1));
await ctx.close();
