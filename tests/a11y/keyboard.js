// SCRUM-81 keyboard-only pass: every page's main task is done with Tab/Shift+Tab/Enter/Space only,
// and every Tab stop is checked for a visible focus indicator.
const { chromium } = require('playwright');
const base = process.env.BASE || 'http://127.0.0.1:8090/';
const token = process.argv[2];
const out = {};
(async () => {
  const b = await chromium.launch();
  const ctx = await b.newContext({ viewport: { width: 1280, height: 800 } });
  const p = await ctx.newPage();
  const errors = [];
  p.on('pageerror', e => errors.push(String(e)));
  // Press Tab until the focused element matches sel. Returns the number of presses, or -1.
  async function tabTo(sel, max = 120) {
    for (let i = 1; i <= max; i++) {
      await p.keyboard.press('Tab');
      if (await p.evaluate(s => document.activeElement && document.activeElement.matches(s), sel)) return i;
    }
    return -1;
  }
  // Walk all Tab stops; for each, compare its look focused vs not focused.
  async function focusAudit() {
    await p.evaluate(() => { document.activeElement && document.activeElement.blur(); window.scrollTo(0, 0); });
    const stops = [];
    for (let i = 0; i < 150; i++) {
      await p.keyboard.press('Tab');
      const info = await p.evaluate(() => {
        const el = document.activeElement;
        if (!el || el === document.body) return null;
        const cs = getComputedStyle(el);
        const k = el.dataset.kbd || (el.dataset.kbd = String(Math.random()).slice(2));
        const r = el.getBoundingClientRect();
        return { k, name: (el.getAttribute('aria-label') || el.textContent || el.id || el.tagName).trim().slice(0, 40), tag: el.tagName,
          on: [cs.outlineStyle, cs.outlineWidth, cs.outlineColor, cs.boxShadow, cs.borderColor, cs.backgroundColor].join('|'),
          visible: r.width > 0 && r.height > 0 && cs.visibility !== 'hidden' };
      });
      if (!info) break;
      if (stops.length && stops[0].k === info.k) break; // wrapped around
      // A date or week field takes several Tab presses (one per part): count it once, at its first stop.
      if (!stops.some((s) => s.k === info.k)) stops.push(info);
    }
    await p.evaluate(() => document.activeElement && document.activeElement.blur());
    const bad = [];
    for (const s of stops) {
      const off = await p.evaluate(k => { const el = document.querySelector(`[data-kbd="${k}"]`); if (!el) return null; const cs = getComputedStyle(el); return [cs.outlineStyle, cs.outlineWidth, cs.outlineColor, cs.boxShadow, cs.borderColor, cs.backgroundColor].join('|'); }, s.k);
      if (off === s.on) bad.push(s.name + ' (no visible change)');
      if (!s.visible) bad.push(s.name + ' (focused but not visible)');
    }
    return { stops: stops.length, bad };
  }
  async function go(page, q = '') { await p.goto(base + page + '.html' + q, { waitUntil: 'networkidle' }); await p.waitForTimeout(500); }
  async function record(name, task, ok, note = '') { const f = await focusAudit(); out[name] = { task, ok, note, ...f }; console.log(name, JSON.stringify(out[name])); }

  // signup (anonymous)
  await go('signup');
  let n = await tabTo('#full_name'); await p.keyboard.type('Keyboard Tester'); await p.keyboard.press('Tab'); await p.keyboard.type('kbd@ecosync.local');
  await p.keyboard.press('Tab'); await p.keyboard.type('Keyboard#2026'); await p.keyboard.press('Enter'); await p.waitForTimeout(800);
  let msg = await p.evaluate(() => document.body.innerText.match(/(waiting|approv|created)[^\n]*/i)?.[0] ?? '');
  await go('signup'); await record('signup', 'create an account', n > 0 && msg !== '', msg);

  // checkin (anonymous)
  await go('checkin', '?token=' + token);
  n = await tabTo('#check-in'); await p.keyboard.press('Enter'); await p.waitForTimeout(800);
  msg = await p.evaluate(() => document.querySelector('[role=status], .message')?.textContent?.trim() ?? '');
  await go('checkin', '?token=' + token); await record('checkin', 'check in to the room', n > 0 && /thank|checked|occupied|using/i.test(msg), msg);

  // login
  await go('login');
  n = await tabTo('#email'); await p.keyboard.type('superadmin@ecosync.local'); await p.keyboard.press('Tab'); await p.keyboard.type('EcoSync@2026'); await p.keyboard.press('Enter');
  await p.waitForURL(/dashboard/, { timeout: 5000 }).catch(() => {});
  const loggedIn = p.url().includes('dashboard');
  await ctx.clearCookies(); await go('login'); await record('login', 'log in', loggedIn);
  await go('login'); await p.fill('#email', 'superadmin@ecosync.local'); await p.fill('#password', 'EcoSync@2026'); await Promise.all([p.waitForURL(/dashboard/), p.press('#password', 'Enter')]);

  // dashboard: switch a device, press Play, then Pause
  await go('dashboard');
  n = await tabTo('input[type=checkbox]:not(:disabled)'); const before = await p.evaluate(() => document.activeElement.checked);
  await p.keyboard.press('Space'); await p.waitForTimeout(800);
  const after = await p.evaluate(() => document.querySelector('[data-kbd]') ? null : null);
  const changed = await p.evaluate(b => { const el = document.activeElement; return el && el.type === 'checkbox' ? el.checked !== b : 'focus lost'; }, before);
  await p.evaluate(() => document.activeElement.blur()); await p.evaluate(() => window.scrollTo(0, 0));
  const n2 = await tabTo('#sim-play'); await p.keyboard.press('Enter'); await p.waitForTimeout(600);
  const playing = await p.evaluate(() => document.getElementById('sim-play').textContent.trim());
  const playFocus = await p.evaluate(() => document.activeElement.id);
  await p.keyboard.press('Enter'); await p.waitForTimeout(800);
  const paused = await p.evaluate(() => document.getElementById('sim-play').textContent.trim());
  await go('dashboard'); await record('dashboard', 'switch a device and press Play', n > 0 && n2 > 0 && changed === true && /pause/i.test(playing) && playFocus === 'sim-play' && /play/i.test(paused), `device switched with Space, focus stayed on it: ${changed}; Play pressed, button read "${playing}", focus on #${playFocus}; Enter again read "${paused}"`);

  // zones: Add zone, then Cancel
  await go('zones');
  n = await tabTo('#zone-add'); await p.keyboard.press('Enter'); await p.waitForTimeout(300);
  const open = await p.evaluate(() => !document.getElementById('zone-form').hidden);
  const focusIn = await p.evaluate(() => document.activeElement.id);
  const nc = await tabTo('#zone-cancel', 20); await p.keyboard.press('Enter'); await p.waitForTimeout(300);
  const closed = await p.evaluate(() => document.getElementById('zone-form').hidden);
  const back = await p.evaluate(() => document.activeElement.id);
  await go('zones'); await record('zones', 'add a zone, then cancel', n > 0 && open && nc > 0 && closed, `form opened: ${open}, focus moved to #${focusIn}; closed: ${closed}, focus back on #${back}`);

  // reports: run the savings comparison
  await go('reports');
  n = await tabTo('#run-savings'); await p.keyboard.press('Enter'); await p.waitForTimeout(6000);
  msg = await p.evaluate(() => document.getElementById('message')?.textContent?.trim() ?? '');
  await go('reports'); await record('reports', 'run the savings comparison', n > 0 && /saved/i.test(msg), msg);

  // alerts: mark all read
  await go('alerts');
  const enabled = await p.evaluate(() => !document.getElementById('mark-all').disabled);
  n = enabled ? await tabTo('#mark-all') : -2; if (n > 0) { await p.keyboard.press('Enter'); await p.waitForTimeout(600); }
  const after2 = await p.evaluate(() => document.getElementById('mark-all').disabled);
  await go('alerts'); await record('alerts', 'mark all read', n > 0 && after2, enabled ? 'Mark all read pressed with Enter; button then disabled' : 'no unread alerts to mark');

  // rules: Add rule, then Cancel
  await go('rules');
  n = await tabTo('#rule-add'); await p.keyboard.press('Enter'); await p.waitForTimeout(300);
  const ropen = await p.evaluate(() => !document.getElementById('rule-form').hidden);
  const rfocus = await p.evaluate(() => document.activeElement.id);
  const rc = await tabTo('#rule-cancel', 30); await p.keyboard.press('Enter'); await p.waitForTimeout(300);
  const rclosed = await p.evaluate(() => document.getElementById('rule-form').hidden);
  const rback = await p.evaluate(() => document.activeElement.id);
  await go('rules'); await record('rules', 'add a rule, then cancel', n > 0 && ropen && rc > 0 && rclosed, `form opened: ${ropen}, focus on #${rfocus}; closed: ${rclosed}, focus back on #${rback}`);

  // planner: tick all, compare
  await go('planner');
  n = await tabTo('#tick-all'); await p.keyboard.press('Enter');
  const nc2 = await tabTo('#compare', 40); await p.keyboard.press('Enter'); await p.waitForTimeout(8000);
  msg = await p.evaluate(() => document.getElementById('result').hidden ? (document.getElementById('message').textContent || 'no result') : document.getElementById('result').innerText.replace(/\s+/g, ' ').slice(0, 160) + ' | focus on #' + document.activeElement.id);
  await go('planner'); await record('planner', 'tick all rules and compare', n > 0 && nc2 > 0 && msg !== '', msg.slice(0, 120));

  // users: approve the pending account
  await go('users');
  n = await tabTo('button[aria-label^="Approve"]'); const who = n > 0 ? await p.evaluate(() => document.activeElement.getAttribute('aria-label')) : '';
  if (n > 0) { await p.keyboard.press('Enter'); await p.waitForTimeout(800); }
  msg = await p.evaluate(() => document.getElementById('message')?.textContent?.trim() ?? '');
  await go('users'); await record('users', 'approve a pending account', n > 0 && /approved|activated/i.test(msg), `${who}: ${msg}`);

  // weekly: reach Print
  await go('weekly');
  n = await tabTo('#print');
  await go('weekly'); await record('weekly', 'reach Print or save as PDF', n > 0, 'Print opens the browser print dialog (not pressed)');

  // monthly: reach Print
  await go('monthly');
  n = await tabTo('#print');
  await go('monthly'); await record('monthly', 'reach Print or save as PDF', n > 0, 'Print opens the browser print dialog (not pressed)');

  // setup: the whole wizard with the sample flat, then Save my place
  await go('setup');
  n = await tabTo('#sample'); await p.keyboard.press('Enter'); await p.waitForTimeout(400);
  let steps = 0;
  while (steps < 6 && await p.isVisible('#next')) {
    const k = await tabTo('#next', 200); if (k < 0) break;
    await p.keyboard.press('Enter'); await p.waitForTimeout(400); steps++;
  }
  const ns = await tabTo('#save', 200); if (ns > 0) { await p.keyboard.press('Enter'); await p.waitForTimeout(1500); }
  const saved = await p.evaluate(() => !document.getElementById('done').hidden);
  const doneLine = await p.evaluate(() => document.getElementById('done-line')?.textContent?.trim() ?? '');
  const doneFocus = await p.evaluate(() => document.activeElement.id);
  await go('setup'); await record('setup', 'set up a place with the sample flat and save it', n > 0 && ns > 0 && saved, `${steps} x Next, then Save my place: ${doneLine} Focus on #${doneFocus}`);

  // ecoboard: read only
  await go('ecoboard');
  await record('ecoboard', 'read the numbers (nothing to press)', true);

  console.log('page errors:', errors.length ? errors : 'none');
  if (process.argv[3]) require('fs').writeFileSync(process.argv[3], JSON.stringify(out, null, 1));
  await b.close();
})();
