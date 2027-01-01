'use strict';

// Public page: one meter's bill, split between the rooms of a shared flat. The numbers go to api/public/bill-split.php,
// the names never leave the page.
(() => {
  const MAX_ROOMS = 20;
  const $ = (id) => document.getElementById(id);
  const n = (v, digits = 0) => Number(v).toLocaleString('en-US', { minimumFractionDigits: digits, maximumFractionDigits: digits });
  const units = (v) => `${Number(v).toLocaleString('en-US', { maximumFractionDigits: 1 })} units`;
  // Some phone keyboards type Bengali digits (U+09E6 to U+09EF): the server gets 0-9.
  // "1,200" and "1,20,000" are one number. Any other comma could mean two things, so it is asked about, never guessed.
  const number = (text) => {
    const typed = text.trim().replace(/[\u09e6-\u09ef]/g, (d) => String(d.charCodeAt(0) - 0x09e6));
    const plain = /^\d{1,3}(,\d{2,3})*,\d{3}(\.\d+)?$/.test(typed) ? typed.replaceAll(',', '') : typed;
    if (plain.includes(',')) throw Object.assign(new Error(`Write "${typed}" without a comma, with a point for decimals, such as 12.5`), { status: 400 });
    return plain || '0';
  };
  let copyText = '';
  let asked = 0;

  function el(tag, className, text) {
    const node = document.createElement(tag);
    if (className) node.className = className;
    if (text !== undefined) node.textContent = text; // never innerHTML
    return node;
  }

  // Each field says which room it belongs to, also after a room above it is gone.
  function label() {
    const rows = [...$('rooms').children];
    rows.forEach((row, i) => {
      const [name, kwh] = row.querySelectorAll('input');
      name.placeholder = `Room ${i + 1}`;
      name.setAttribute('aria-label', `Name of room ${i + 1}`);
      kwh.setAttribute('aria-label', `Units of room ${i + 1}`);
      const remove = row.querySelector('button');
      remove.setAttribute('aria-label', `Remove room ${i + 1}`);
      remove.disabled = rows.length === 1;
    });
    $('add-room').disabled = rows.length >= MAX_ROOMS;
  }

  function addRoom(name, kwh) {
    const row = el('div', 'split-room');
    const who = el('input');
    who.value = name;
    who.maxLength = 40;
    who.autocomplete = 'off';
    const used = el('input');
    used.value = kwh;
    used.inputMode = 'decimal';
    used.autocomplete = 'off';
    const remove = el('button', 'secondary', '\u00d7');
    remove.type = 'button';
    remove.addEventListener('click', () => {
      const next = row.nextElementSibling ?? row.previousElementSibling;
      row.remove();
      label();
      next?.querySelector('input').focus();
    });
    row.append(who, used, remove);
    $('rooms').append(row);
    label();
    return who;
  }

  function compared(room) {
    const more = room.by_kwh_bdt - room.fair_bdt;
    if (Math.abs(more) < 1) return '';
    return more > 0 ? `, BDT ${n(more)} less than by units alone` : `, BDT ${n(-more)} more than by units alone`;
  }

  function show(data, names) {
    $('total').textContent = `${units(data.kwh)}: BDT ${n(data.total_bdt, 2)}`;
    $('steps').replaceChildren(...data.steps.map((s, i) => {
      const part = el('span', `s${i}`, n(s.rate, 2));
      part.style.flexGrow = String(s.kwh);
      return part;
    }));
    $('step-list').replaceChildren(...data.steps.map((s) => el('li', '', `${units(s.kwh)} at BDT ${n(s.rate, 2)}`)));
    $('shares').replaceChildren(...data.rooms.map((r, i) => {
      const row = el('div', 'split-share');
      const left = el('div', '', names[i]);
      left.append(el('small', '', `${units(r.kwh)}${compared(r)}`));
      row.append(left, el('strong', '', `BDT ${n(r.fair_bdt, 2)}`));
      return row;
    }));
    copyText = [`Electricity bill: ${units(data.kwh)}, BDT ${n(data.total_bdt, 2)}`,
      ...data.rooms.map((r, i) => `${names[i]}: ${units(r.kwh)}, BDT ${n(r.fair_bdt, 2)}`)].join('\n');
    $('copied').textContent = '';
    $('result').hidden = false;
  }

  async function calculate(event) {
    event?.preventDefault();
    const mine = ++asked;
    const rows = [...$('rooms').children].map((row) => row.querySelectorAll('input'));
    $('message').hidden = true;
    try {
      const query = new URLSearchParams({ kwh: rows.map(([, kwh]) => number(kwh.value)).join(','), common: number($('common').value), load_kw: number($('load').value) });
      const data = await Api.get(`api/public/bill-split.php?${query}`);
      if (mine === asked) show(data, rows.map(([name], i) => name.value.trim() || `Room ${i + 1}`));
    } catch (error) {
      if (mine !== asked) return;
      $('result').hidden = true;
      $('message').textContent = error.status === 400 ? `${error.message.replace(/\.$/, '')}.` : 'The server did not answer. Try again.';
      $('message').hidden = false;
    }
  }

  document.addEventListener('DOMContentLoaded', () => {
    addRoom('AC room', '300');
    addRoom('Room 2', '50');
    addRoom('Room 3', '50');
    $('add-room').addEventListener('click', () => addRoom('', '0').focus());
    $('split-form').addEventListener('submit', calculate);
    $('copy').addEventListener('click', async () => {
      try {
        await navigator.clipboard.writeText(copyText);
        $('copied').textContent = 'Copied. Paste it into your group.';
      } catch {
        $('copied').textContent = 'Your browser did not allow copying. Select the list and copy it by hand.';
      }
    });
    calculate();
  });
})();
