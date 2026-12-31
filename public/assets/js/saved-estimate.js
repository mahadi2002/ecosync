'use strict';

// Reports, "Saved by EcoSync this month, an estimate", from GET api/estimated-savings.php: for each place other than the
// UIU building what the switch-offs saved, and by what. The UIU building has its savings comparison instead.
(() => {
  const $ = (id) => document.getElementById(id);
  const WHAT = {
    RULE: 'Your rules',
    SCHEDULE: 'Schedules',
    AFTER_HOURS: 'After hours',
    COMFORT: 'Comfort settings',
    EVERYONE_LEFT: '"Everyone has left"',
  };

  function el(tag, className, text) {
    const node = document.createElement(tag);
    if (className) node.className = className;
    if (text !== undefined) node.textContent = text; // never innerHTML: names come from users
    return node;
  }

  function table(place) {
    const headings = ['Switched off by', 'Times', 'kWh', 'BDT'];
    const row = (tag, cells) => {
      const tr = el('tr');
      tr.append(...cells.map((text, i) => {
        const cell = el(tag, i ? 'num' : '', text);
        if (tag === 'th') cell.scope = 'col';
        else cell.dataset.label = headings[i];
        return cell;
      }));
      return tr;
    };
    const [head, body, all, wrap] = [el('thead'), el('tbody'), el('table', 'compact'), el('div', 'table-wrap')];
    head.append(row('th', headings));
    body.append(...place.by.map((b) => row('td', [WHAT[b.by] ?? b.by, Format.number(b.switch_offs, 0), Format.number(b.kwh, 2), Format.number(b.bdt, 2)])));
    all.append(head, body);
    wrap.append(all);
    return wrap;
  }

  function place(p) {
    const box = el('div', 'saved-place');
    if (p.switch_offs === 0) {
      box.append(el('h3', '', p.name), el('p', 'muted', 'Nothing counted yet this month. It starts when EcoSync switches off something a person had switched on.'));
      return box;
    }
    box.append(
      el('h3', '', `${p.name}: about ${Format.number(p.kwh, 2)} kWh, BDT ${Format.number(p.bdt, 2)}, ${Format.number(p.co2_kg, 2)} kg CO2`),
      table(p),
      el('p', 'muted', `Price: ${p.price_note}.`),
    );
    return box;
  }

  document.addEventListener('DOMContentLoaded', async () => {
    if (!$('saved') || typeof Api === 'undefined') return;
    try {
      const { places } = await Api.get('api/estimated-savings.php');
      $('saved-list').replaceChildren(...places.map(place));
      $('saved').hidden = places.length === 0;
      if (places.length && location.hash === '#saved') $('saved').scrollIntoView();
    } catch {
      $('saved').hidden = true; // the page itself says what is wrong
    }
  });
})();
