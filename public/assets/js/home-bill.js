'use strict';

// Monthly summary, "Home bill by price step", from GET api/home-bill.php?month=: for each home the steps the month reached,
// when it reaches the next one, and each room's fair share next to a plain share by kWh.
(() => {
  const $ = (id) => document.getElementById(id);
  const n = (v, digits = 0) => Number(v).toLocaleString('en-US', { minimumFractionDigits: digits, maximumFractionDigits: digits });
  const day = (ymd) => new Date(`${ymd}T12:00:00`).toLocaleDateString('en-GB', { day: 'numeric', month: 'long' });

  function el(tag, className, text) {
    const node = document.createElement(tag);
    if (className) node.className = className;
    if (text !== undefined) node.textContent = text; // never innerHTML: names come from users
    return node;
  }

  function warning(f) {
    if (!f) return null;
    const next = f.next_step;
    if (!next) return el('p', 'message error', `This month is already on the dearest step. At this pace it ends at ${n(f.kwh)} kWh, about BDT ${n(f.total_bdt)}.`);
    const ends = `The month would end at about BDT ${n(f.total_bdt)}.`;
    const under = `To stay below that, use at most ${n(next.stay_under_per_day_kwh, 1)} kWh a day (now ${n(f.per_day_kwh, 1)}).`;
    return next.on
      ? el('p', 'message error', `At this pace the month passes ${n(next.at)} kWh on ${day(next.on)}. ${next.whole ? `Then every kWh of the month costs BDT ${n(next.rate, 2)} instead of the lifeline price.` : `Every kWh after that costs BDT ${n(next.rate, 2)}.`} ${ends} ${under}`)
      : el('p', 'message', `At this pace the month ends at ${n(f.kwh)} kWh, about BDT ${n(f.total_bdt)}, below the next price step at ${n(next.at)} kWh.`);
  }

  function table(headings, rows) {
    const wrap = el('div', 'table-wrap');
    const t = el('table', 'compact');
    const head = el('tr');
    head.append(...headings.map((h, i) => { const th = el('th', i ? 'num' : '', h); th.scope = 'col'; return th; }));
    const body = el('tbody');
    body.append(...rows.map((cells) => {
      const tr = el('tr');
      tr.append(...cells.map((c, i) => { const td = el('td', i ? 'num' : '', c); td.dataset.label = headings[i]; return td; }));
      return tr;
    }));
    const thead = el('thead');
    thead.append(head);
    t.append(thead, body);
    wrap.append(t);
    return wrap;
  }

  function home(h) {
    const box = el('div');
    box.append(el('h3', '', `${h.name}: ${n(h.kwh, 1)} kWh, BDT ${n(h.total_bdt, 2)} so far`));
    const warn = warning(h.forecast);
    if (warn) box.append(warn);
    box.append(table(['Step', 'kWh', 'BDT per kWh', 'BDT'], h.steps.map((s, i) => [`Step ${i + 1}`, n(s.kwh, 1), n(s.rate, 2), n(s.bdt, 2)])));
    if (h.rooms.length > 1) {
      box.append(
        el('h4', '', 'If the rooms share this bill (BDT)'),
        table(['Room', 'kWh', 'Fair share', 'By kWh'], h.rooms.map((r) => [r.name, n(r.kwh, 1), n(r.fair_bdt), n(r.by_kwh_bdt)])),
        el('p', 'muted', 'Fair share: whoever pushes the meter into a dearer step pays for it. By kWh: every kWh costs the same, so light users pay part of it.'),
        ...(h.common_kwh > 0 ? [el('p', 'muted', `The common rooms used ${n(h.common_kwh, 1)} kWh. Everybody pays an equal part of that.`)] : []),
      );
    }
    return box;
  }

  async function load() {
    try {
      const { homes } = await Api.get(`api/home-bill.php?month=${encodeURIComponent($('month').value)}`);
      const used = homes.filter((h) => h.kwh > 0);
      $('home-bill').hidden = used.length === 0;
      $('home-bill-list').replaceChildren(...used.map(home));
    } catch {
      $('home-bill').hidden = true; // the report itself says what is wrong
    }
  }

  document.addEventListener('DOMContentLoaded', () => {
    if (!$('home-bill') || typeof Api === 'undefined') return;
    $('month').addEventListener('change', load);
    // monthly.js fills the month list first; its first answer sets the report free (aria-busy)
    new MutationObserver((_, watch) => {
      if ($('month').value === '') return;
      watch.disconnect();
      load();
    }).observe($('report'), { attributes: true, attributeFilter: ['aria-busy'] });
  });
})();
