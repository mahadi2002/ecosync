// Browser test of signing up with the link in the email.
// Usage: MAIL_LOG=<the server's MAIL_LOG file> node tests/browser/sign-up-link.mjs http://127.0.0.1:8090/ [folder for pictures]
//   It makes one account with a fresh address (APP_URL may point anywhere: only the part after the last / of the link is used).
//   1. after signing up the card says where the link went, and can send it again;
//   2. signing in without the link says why it does not work and offers the link;
//   3. the link fills in the address, leaves the address bar, survives a refresh, and with the password opens the set-up wizard;
//   4. the same link later, and a broken one, say what they are;
//   5. on a laptop, a 375 and a 320 px phone, in both themes, the card fits and nothing is wider than the screen.
import { createRequire } from 'node:module';
import { execSync } from 'node:child_process';
import { readFileSync } from 'node:fs';
import { join } from 'node:path';

let chromium;
try {
  ({ chromium } = await import('playwright'));
} catch {
  ({ chromium } = createRequire(join(execSync('npm root -g').toString().trim(), 'x.js'))('playwright'));
}

const BASE = (process.argv[2] ?? 'http://127.0.0.1:8090/').replace(/\/?$/, '/');
const PICTURES = process.argv[3];
const email = `link-${Date.now()}@signup.test`;
const password = 'Browser@Link27';
const problems = [];
const check = (ok, what) => { console.log(`${ok ? 'ok  ' : 'FAIL'} ${what}`); if (!ok) problems.push(what); };
const links = () => [...readFileSync(process.env.MAIL_LOG, 'utf8').split(`To: ${email}`).slice(1).join('').matchAll(/\/(login\.html#confirm=[0-9a-f]{64})/g)].map((m) => m[1]);
const browser = await chromium.launch();
const open = async (width = 1280, scheme = 'light') => {
  const context = await browser.newContext({ viewport: { width, height: width < 500 ? 740 : 800 }, colorScheme: scheme });
  const page = await context.newPage();
  page.on('pageerror', (e) => check(false, `script error: ${e.message}`));
  return page;
};
const message = (page) => page.locator('#message').innerText();
const lastStep = (page) => page.waitForFunction(() => /One last step/.test(document.querySelector('#panel-signin h1').textContent));
const says = (page, text) => page.waitForFunction((t) => new RegExp(t).test(document.getElementById('message').textContent), text);

// 1
const page = await open();
await page.goto(`${BASE}signup.html`);
check(/email you a link/.test(await page.locator('#intro').innerText()), 'the form says that an email comes');
await page.fill('#full_name', 'Link Tester');
await page.fill('#signup-email', email);
await page.fill('#signup-password', password);
await page.click('#signup-form button[type=submit]');
await page.waitForSelector('#signup-done');
check((await page.locator('#panel-signup h1').innerText()) === 'Check your email' && (await page.locator('#signup-done').innerText()).includes(email), 'the card says where the link went');
await page.waitForTimeout(700);
if (PICTURES) await page.screenshot({ path: join(PICTURES, 'link-sent.png') });
check(links().length === 1, 'one link was sent');
await page.click('#signup-done .link-button');
await says(page, 'new link is on its way');
check(links().length === 2, 'and another one on request');

// 2
await page.click('#tab-signin');
await page.fill('#email', email);
await page.fill('#password', password);
await page.click('#login-form button[type=submit]');
await says(page, 'not confirmed yet');
check(await page.locator('#resend-box').isVisible(), 'signing in without the link offers the link');
if (PICTURES) await page.screenshot({ path: join(PICTURES, 'link-needed.png') });

// 5, while the link is still open: never higher than the sign-in page itself
const plain = {};
for (const width of [1280, 375, 320]) {
  const p = await open(width);
  await p.goto(`${BASE}login.html`);
  await p.waitForTimeout(600);
  plain[width] = await p.evaluate(() => Math.max(0, document.documentElement.scrollHeight - window.innerHeight));
  await p.context().close();
}
const link = links().at(-1);
for (const scheme of ['light', 'dark']) {
  for (const width of [1280, 375, 320]) {
    const p = await open(width, scheme);
    await p.goto(BASE + link);
    await lastStep(p);
    await p.waitForTimeout(900); // the card has come in
    const size = await p.evaluate(() => [document.documentElement.scrollWidth - document.documentElement.clientWidth, document.documentElement.scrollHeight - window.innerHeight]);
    check(size[0] <= 0 && size[1] <= plain[width], `${width} px, ${scheme}: the card fits (${size.join(', ')})`);
    if (PICTURES) await p.screenshot({ path: join(PICTURES, `link-${width}-${scheme}.png`) });
    await p.context().close();
  }
}

// 3
const phone = await open(375);
await phone.goto(BASE + link);
await lastStep(phone);
check((await phone.inputValue('#email')) === email && !phone.url().includes('confirm'), 'the link fills in the address and leaves the address bar');
await phone.reload();
await lastStep(phone);
await phone.fill('#password', 'Wrong@Pass2027');
await phone.click('#login-form button[type=submit]');
await says(phone, 'Invalid');
await phone.fill('#password', password);
await phone.click('#login-form button[type=submit]');
await phone.waitForURL(/setup/);
check(true, 'after a refresh and one wrong password the right one opens the set-up wizard');

// 4
const later = await open();
await later.goto(BASE + link);
await says(later, 'Your account is open');
check(!(await later.locator('#message').getAttribute('class')).includes('error'), 'the same link again says that the account is open');
await later.goto(`${BASE}ecoboard.html`);
await later.goto(`${BASE}login.html#confirm=${'0'.repeat(64)}`);
await says(later, 'expired or was already used');
check(true, `a broken link says so: ${await message(later)}`);

await browser.close();
console.log(problems.length === 0 ? 'ALL OK' : `${problems.length} PROBLEMS`);
process.exit(problems.length === 0 ? 0 : 1);
