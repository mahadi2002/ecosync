'use strict';

// Dashboard "Car ready by" panel, from api/charge-jobs.php: how far each request is, and one form for a new one.
(() => {
  const $ = (id) => document.getElementById(id);
  const hm = (dateTime) => dateTime.slice(11, 16);
  const label = (c) => `${c.name}, ${c.room}`;
  let shown = '';
  let picks = '';
  let busy = false;

  function el(tag, className, text) {
    const node = document.createElement(tag);
    if (className) node.className = className;
    if (text !== undefined) node.textContent = text; // never innerHTML: names come from users
    return node;
  }

  function co2(job) {
    const less = job.carbon ? job.carbon.kg_at_once - job.carbon.kg : 0;
    return Math.abs(less) > 0.005 // also said when it did not pay off
      ? ` ${Math.abs(less).toFixed(2)} kg CO2 ${less > 0 ? 'less' : 'more'} than charging at once.` : '';
  }

  function says(job) {
    if (job.status === 'DONE' || job.status === 'ENDED') return `Ready.${co2(job)}`;
    if (job.status === 'MISSED') return `Not full at ${hm(job.ready_at)}. Was the car plugged in?`;
    if (job.no_grid) return 'The power is out. It goes on when the grid is back.';
    if (job.by_hand_until) return `Switched by hand: EcoSync leaves this charger alone until ${hm(job.by_hand_until)}.`;
    if (job.must_run) return `Charging now, whatever the grid is like, to be ready by ${hm(job.ready_at)}.`;
    return job.charging
      ? `Charging: the grid is fine now. Ready by ${hm(job.ready_at)}.`
      : `Waiting for a better hour. It starts at ${hm(job.latest_start)} at the latest, to be ready by ${hm(job.ready_at)}.`;
  }

  function row(charger) {
    const { job } = charger;
    const node = el('li');
    const share = Math.min(1, job.delivered_kwh / job.target_kwh);
    const amount = `${Math.min(job.delivered_kwh, job.target_kwh).toFixed(1)} of ${job.target_kwh.toFixed(1)} kWh`;
    const bar = el('div', `budget-bar${job.status === 'MISSED' ? ' over' : job.must_run ? ' near' : ''}`);
    bar.setAttribute('role', 'progressbar');
    bar.setAttribute('aria-label', `Charge of ${label(charger)}`);
    bar.setAttribute('aria-valuemin', '0');
    bar.setAttribute('aria-valuemax', '100');
    bar.setAttribute('aria-valuenow', String(Math.round(share * 100)));
    bar.setAttribute('aria-valuetext', amount);
    const fill = el('span');
    fill.style.transform = `scaleX(${share})`;
    bar.append(fill);
    const head = el('div', 'ready-by-head');
    head.append(el('strong', '', label(charger)), el('span', 'ready-by-amount', amount));
    const foot = el('div', 'ready-by-foot');
    foot.append(el('p', '', says(job)));
    if (charger.can_manage && job.status === 'ACTIVE') {
      const cancel = el('button', 'secondary small', 'Cancel');
      cancel.type = 'button';
      cancel.setAttribute('aria-label', `Cancel the request for ${label(charger)}`);
      cancel.addEventListener('click', () => send('delete', `api/charge-jobs.php?id=${charger.id}`));
      foot.append(cancel);
    }
    node.append(head, bar, foot);
    return node;
  }

  function show({ chargers }) {
    const mine = chargers.filter((c) => c.can_manage);
    const asked = chargers.filter((c) => c.job);
    $('ready-by').hidden = mine.length === 0 && asked.length === 0;
    $('ready-by-form').hidden = mine.length === 0;
    const names = JSON.stringify(mine.map((c) => [c.id, label(c)]));
    if (names !== picks) { // only then: a refresh must not undo what somebody is choosing
      picks = names;
      const before = $('ready-by-charger').value;
      $('ready-by-charger').replaceChildren(...mine.map((c) => new Option(label(c), String(c.id))));
      if (mine.some((c) => String(c.id) === before)) $('ready-by-charger').value = before;
      $('ready-by-pick').hidden = mine.length < 2;
    }
    const state = JSON.stringify(asked.map((c) => [c.id, c.can_manage, c.job]));
    if (state === shown) return;
    shown = state;
    $('ready-by-list').replaceChildren(...asked.map(row));
  }

  async function send(method, url, body) {
    if (busy) return;
    busy = true;
    $('ready-by-message').hidden = true;
    try {
      show(await Api[method](url, body));
    } catch (error) {
      $('ready-by-message').textContent = error.message;
      $('ready-by-message').hidden = false;
    } finally {
      busy = false;
    }
  }

  async function load() {
    try {
      const data = await Api.get('api/charge-jobs.php');
      if (!busy) show(data);
    } catch { /* an older server without the requests shows no panel */ }
  }

  document.addEventListener('DOMContentLoaded', () => {
    if (!$('ready-by') || typeof Api === 'undefined') return;
    $('ready-by-form').addEventListener('submit', (event) => {
      event.preventDefault();
      send('post', 'api/charge-jobs.php', {
        device_id: Number($('ready-by-charger').value), kwh: Number($('ready-by-kwh').value), ready_by: $('ready-by-time').value,
      });
    });
    let last = 0;
    new MutationObserver(() => { // with every refresh of the dashboard, at most every 2 s
      if (Date.now() - last < 2000 || busy) return;
      last = Date.now();
      load();
    }).observe($('updated'), { childList: true, characterData: true, subtree: true });
  });
})();
