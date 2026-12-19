// SCRUM-81 zoom: 1280x800 at 200% is a 640x400 CSS-pixel viewport. Look for sideways scroll and clipped text.
const { chromium } = require('playwright');
const base = process.env.BASE || 'http://127.0.0.1:8090/'; const token = process.argv[2];
(async () => {
  const b = await chromium.launch(); const ctx = await b.newContext({ viewport: { width: 640, height: 400 }, deviceScaleFactor: 2 }); const p = await ctx.newPage();
  const pages = ['login', 'signup', 'checkin', 'dashboard', 'zones', 'reports', 'alerts', 'rules', 'planner', 'users', 'weekly', 'monthly', 'setup', 'ecoboard'];
  for (const pg of pages) {
    if (pg === 'dashboard') { await p.goto(base + 'login.html'); await p.fill('#email', 'superadmin@ecosync.local'); await p.fill('#password', 'EcoSync@2026'); await Promise.all([p.waitForURL(/dashboard/), p.press('#password', 'Enter')]); }
    await p.goto(base + pg + '.html' + (pg === 'checkin' ? '?token=' + token : ''), { waitUntil: 'networkidle' }); await p.waitForTimeout(700);
    const r = await p.evaluate(() => {
      const over = document.documentElement.scrollWidth - innerWidth;
      const clipped = [];
      for (const el of document.querySelectorAll('body *')) {
        const cs = getComputedStyle(el); if (cs.display === 'none' || cs.visibility === 'hidden') continue;
        const rect = el.getBoundingClientRect(); if (!rect.width) continue;
        const scrollable = /(auto|scroll)/.test(cs.overflowX);
        if (!scrollable && el.scrollWidth > el.clientWidth + 2 && el.clientWidth > 0 && /hidden|clip/.test(cs.overflowX) && el.textContent.trim() && !el.closest('.sr-only') && !el.matches('.sr-only, canvas')) clipped.push((el.id ? '#' + el.id : el.tagName + '.' + el.className) + ' ' + el.textContent.trim().slice(0, 30));
        if (rect.right > innerWidth + 2 && !el.closest('[style*=overflow], .table-wrap, .tbl-wrap') && !scrollable && cs.position !== 'fixed' && el.textContent.trim() && !el.closest('.sr-only') && !el.matches('.sr-only') && !el.closest('table.stack thead')) { const sc = el.closest('*'); let a = el.parentElement, inScroll = false; while (a) { if (/(auto|scroll)/.test(getComputedStyle(a).overflowX)) { inScroll = true; break; } a = a.parentElement; } if (!inScroll) clipped.push('OFFSCREEN ' + (el.id ? '#' + el.id : el.tagName + '.' + el.className) + ' ' + el.textContent.trim().slice(0, 30)); }
      }
      return { sideways: over, problems: [...new Set(clipped)].slice(0, 8) };
    });
    await p.screenshot({ path: (process.env.SHOTS || require('os').tmpdir()) + `/zoom-${pg}.png`, fullPage: false });
    console.log(pg, JSON.stringify(r));
  }
  await b.close();
})();
