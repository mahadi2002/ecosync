'use strict';

// Dashboard "Energy flow" card (CR-003), from GET api/energy.php: where the place's power comes from
// and goes to now (solar, battery, grid), with the lines that carry power animated, and the day so far:
// solar made, used on site, sold and bought, the peak grid draw against the limit, and the money.
// Shows the first place with solar or a battery. Reloads with the dashboard, like the Solar panel.
(() => {
  const $ = (id) => document.getElementById(id);
  const MIN_GAP_MS = 5000;
  const ON_KW = 0.05; // below this a line is idle
  let loading = false;
  let lastLoad = 0;
  let pending = null;

  const fmt = (n, digits = 2) => Number(n).toLocaleString('en-US', { minimumFractionDigits: digits, maximumFractionDigits: digits });
  const kw = (n) => `${fmt(n)} kW`;
  const kwh = (n) => `${fmt(n)} kWh`;
  const bdt = (n) => `BDT ${fmt(n)}`;
  const pct = (n) => (n === null ? '-' : `${Math.round(n * 100)}%`);

  function line(id, value) {
    const path = $(id);
    const on = value > ON_KW;
    path.classList.toggle('on', on);
    // Faster power, faster dashes (1 to 4 s per cycle); idle lines stay still and grey.
    path.style.setProperty('--speed', `${Math.max(1, 4 - value / 3).toFixed(2)}s`);
    return on;
  }

  function stat(term, value, sub) {
    const box = document.createElement('div');
    const dt = document.createElement('dt');
    dt.textContent = term;
    const dd = document.createElement('dd');
    dd.textContent = value; // never innerHTML
    box.append(dt, dd);
    if (sub) {
      const p = document.createElement('p');
      p.className = 'muted';
      p.textContent = sub;
      box.append(p);
    }
    return box;
  }

  function render(data) {
    const site = data.sites.find((s) => (s.solar_kw > 0 || s.battery_kwh > 0) && s.now !== null);
    $('energy').hidden = !site;
    if (!site) return;
    const n = site.now;
    const t = site.totals;
    const m = site.money;

    $('energy-sub').textContent = `${site.name}: ${fmt(site.solar_kw, 0)} kW solar`
      + `${site.battery_kwh > 0 ? `, ${fmt(site.battery_kwh, 0)} kWh battery` : ''}`
      + `${site.exports ? ', sells surplus to the grid' : ''}. Solar first, then the battery, then the grid.`;
    const peak = $('energy-peak');
    peak.textContent = n.peak ? `Peak hours ${data.peak.start}-${data.peak.end}` : `Peak hours from ${data.peak.start}`;
    peak.classList.toggle('on', n.peak);

    line('ef-sun-home', n.solar_used_kw);
    line('ef-sun-batt', n.battery_charge_kw);
    line('ef-sun-grid', n.export_kw);
    line('ef-grid-home', n.import_kw);
    line('ef-batt-home', n.battery_discharge_kw);
    $('ev-solar').textContent = kw(n.solar_kw);
    $('ev-home').textContent = kw(n.load_kw);
    $('ev-grid').textContent = n.import_kw > ON_KW ? `${kw(n.import_kw)} in` : 'idle';
    $('ev-export').textContent = n.export_kw > ON_KW ? `${kw(n.export_kw)} sold` : '';
    $('ev-batt').textContent = site.battery_kwh > 0
      ? `${pct(n.battery_share)}${n.battery_charge_kw > ON_KW ? ' charging' : n.battery_discharge_kw > ON_KW ? ' covering' : ''}`
      : 'none';
    const level = $('ef-batt-level');
    level.setAttribute('width', String(Math.round(20 * (n.battery_share ?? 0))));

    const limit = site.peak_limit_kw;
    $('energy-stats').replaceChildren(
      stat('Solar today', kwh(t.solar_kwh), `${pct(t.self_consumption)} kept on site`),
      stat('Covered without the grid', pct(t.self_sufficiency), `of ${kwh(t.load_kwh)} used`),
      stat('Sold to the grid', kwh(t.export_kwh), `${bdt(m.export_bdt)} at BDT ${fmt(data.prices.export_rate)}/kWh`),
      stat('Bought from the grid', kwh(t.import_kwh), `${bdt(m.import_bdt)}, ${kwh(t.import_peak_kwh)} in the peak`),
      stat('Peak grid draw', kw(t.peak_import_kw), limit === null ? 'no limit set' : `limit ${kw(limit)}`),
      stat('Net grid bill today', bdt(m.net_bdt), 'bought minus sold'),
    );
  }

  async function load(force) {
    if (typeof Api === 'undefined') return;
    const wait = MIN_GAP_MS - (Date.now() - lastLoad);
    if (loading || (!force && wait > 0)) {
      if (pending === null) pending = window.setTimeout(() => { pending = null; load(true); }, Math.max(wait, 500));
      return;
    }
    loading = true;
    lastLoad = Date.now();
    try {
      render(await Api.get('api/energy.php'));
    } catch {
      $('energy').hidden = true; // an older server without the energy API just shows no card
    } finally {
      loading = false;
    }
  }

  document.addEventListener('DOMContentLoaded', () => {
    if (!$('energy')) return;
    const updated = $('updated');
    if (updated) new MutationObserver(() => load(false)).observe(updated, { childList: true, characterData: true, subtree: true });
    const refresh = $('refresh');
    if (refresh) refresh.addEventListener('click', () => load(true));
    load(true);
  });
})();
