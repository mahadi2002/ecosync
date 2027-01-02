'use strict';

// Dashboard "Energy flow" card (CR-003), from GET api/energy.php: where the place's power comes from
// and goes to now (solar, battery, grid), with the lines that carry power animated, and the day so far:
// solar made, used on site, sold and bought, the peak grid draw against the limit, and the money.
// Shows the first place with solar or a battery. Reloads with the dashboard, like the Solar panel.
(() => {
  const $ = (id) => document.getElementById(id);
  const MIN_GAP_MS = 2000;
  const ON_KW = 0.05; // below this a line is idle
  let loading = false;
  let lastLoad = 0;
  let pending = null;

  const fmt = (n, digits = 2) => Number(n).toLocaleString('en-US', { minimumFractionDigits: digits, maximumFractionDigits: digits });
  const size = (n) => Number(n).toLocaleString('en-US', { maximumFractionDigits: 2 }); // 200, 4.5 or 0.35, never a small one as 0
  const kw = (n) => `${fmt(n)} kW`;
  const kwh = (n) => `${fmt(n)} kWh`;
  const bdt = (n) => `BDT ${fmt(n)}`;
  const pct = (n) => (n === null ? '-' : `${Math.round(n * 100)}%`);

  // A line carrying power turns its colour and its pulses travel from source to use. More power makes the line
  // thicker and the pulses quicker, measured against the place's own size (scale, kW), so 17 kW and 60 kW look
  // different in a campus and 0.5 kW and 2 kW in a home. updatePlaybackRate keeps each pulse where it is.
  function line(id, value, scale) {
    const on = value > ON_KW;
    const share = Math.min(1, Math.sqrt(Math.max(0, value) / scale));
    $(id).classList.toggle('on', on);
    $(id).style.strokeWidth = String((2.5 + 4 * share).toFixed(2));
    const pulses = $(id.replace('ef-', 'ep-'));
    pulses.classList.toggle('on', on);
    pulses.querySelectorAll('.ep').forEach((dot) => dot.getAnimations().forEach((a) => a.updatePlaybackRate(0.5 + 1.7 * share)));
  }

  // The real state behind the "power dip": grid import above the place's limit in the peak hours. The grid
  // node and the import line turn red, and the place flickers once when the state starts.
  let wasOver = false;
  function overload(over) {
    const card = $('energy');
    card.classList.toggle('over-limit', over);
    if (over && !wasOver) {
      card.classList.remove('dip');
      void card.offsetWidth; // restart the one-shot flicker
      card.classList.add('dip');
    }
    wasOver = over;
  }

  function stat(term, value, sub) {
    const box = document.createElement('div');
    const dt = document.createElement('dt');
    dt.textContent = term;
    const dd = document.createElement('dd');
    dd.textContent = value; // never innerHTML
    box.append(dt, dd);
    if (sub) {
      // inside the dd: a dl's groups may hold only dt and dd (axe definition-list)
      const note = document.createElement('span');
      note.className = 'muted stat-sub';
      note.textContent = sub;
      dd.append(note);
    }
    return box;
  }

  // Where the solar figure comes from, in the words of the reports.
  const SOLAR_BASIS = { measured: ' Solar now is measured by the inverter.', estimated: ' Solar now is estimated from sunlight.' };

  // What the battery is doing now and what comes next, in one sentence.
  function batterySays(site, data) {
    const n = site.now;
    const { start, end } = data.peak;
    if (site.power_cut_since) {
      if (n.unserved_kw > ON_KW) return `The grid is down and ${kw(n.unserved_kw)} of the load has no power.`;
      return `The grid is down since ${site.power_cut_since.slice(11, 16)}. ${n.battery_discharge_kw > ON_KW ? `The battery is giving ${kw(n.battery_discharge_kw)}.` : n.load_kw > ON_KW ? 'The sun runs the place.' : 'Nothing is using power.'}`;
    }
    const solar = n.battery_charge_kw - n.battery_from_grid_kw;
    if (n.battery_discharge_kw > ON_KW) return `The battery is giving ${kw(n.battery_discharge_kw)}, so the place buys less at the peak price.`;
    if (n.battery_from_grid_kw > ON_KW) {
      return `The battery is filling for the peak: ${solar > ON_KW ? `${kw(solar)} from the sun and ` : ''}${kw(n.battery_from_grid_kw)} from the grid at the lower price.`;
    }
    if (solar > ON_KW) return `The battery is storing ${kw(solar)} of spare sun for the peak at ${start}.`;
    if (n.peak) return `The battery has given what it can; it keeps ${pct(n.battery_share)} for a power cut.`;
    if (n.battery_share > 0.99) return `The battery is full and waits for the peak at ${start}.`;
    return data.top_up_from
      ? `The battery is waiting. Spare sun fills it first; from ${data.top_up_from} the grid adds what is missing, and it is used from ${start} to ${end}.`
      : `The battery is waiting. Spare sun fills it, and it is used from ${start} to ${end}.`;
  }

  let lastFlows = '';

  function render(data) {
    const site = data.sites.find((s) => (s.solar_kw > 0 || s.battery_kwh > 0) && s.now !== null);
    const was = $('energy').dataset.siteId;
    $('energy').hidden = !site;
    $('energy').dataset.siteId = site ? String(site.site_id) : '';
    // The Solar panel leaves out the place shown here (solar.js); it waits for this first answer.
    if ($('energy').dataset.siteId !== was) document.dispatchEvent(new Event('ecosync:energy-shown'));
    if (!site) return;
    const n = site.now;
    const t = site.totals;
    const m = site.money;

    $('energy-sub').textContent = `${site.name}: ${size(site.solar_kw)} kW solar`
      + `${site.battery_kwh > 0 ? `, ${size(site.battery_kwh)} kWh battery` : ''}`
      + `${site.exports ? ', sells surplus to the grid' : ''}. Solar first, then the battery, then the grid.${SOLAR_BASIS[n.solar_basis] ?? ''}${data.running ? '' : ' The clock is paused.'}`;
    $('energy').querySelector('.energy-map').classList.toggle('still', !data.running);
    $('energy').classList.toggle('no-grid', site.power_cut_since !== null);
    const scale = Math.max(site.solar_kw, site.peak_limit_kw ?? 0, n.load_kw, 1);
    const limit = site.peak_limit_kw;
    const over = n.peak && limit !== null && n.import_kw > limit;
    const peak = $('energy-peak');
    peak.textContent = over
      ? `Over the peak limit: ${kw(n.import_kw)} of ${kw(limit)}`
      : n.peak ? `Peak hours ${data.peak.start}-${data.peak.end}` : `Peak hours from ${data.peak.start}`;
    peak.classList.toggle('on', n.peak);
    peak.classList.toggle('over', over);
    overload(over);
    // Selling to the grid is a setting of the place: when it is off, the export breaker is drawn open.
    $('ef-breaker').classList.toggle('open', !site.exports);

    line('ef-sun-home', n.solar_used_kw, scale);
    line('ef-sun-batt', n.battery_charge_kw - n.battery_from_grid_kw, scale);
    line('ef-grid-batt', n.battery_from_grid_kw, scale);
    line('ef-sun-grid', n.export_kw, scale);
    line('ef-grid-home', n.import_kw - n.battery_from_grid_kw, scale);
    line('ef-batt-home', n.battery_discharge_kw, scale);
    // Tell motion.js when what flows changes (a line starts or stops, or the place goes over its peak limit).
    const flows = ['ef-sun-home', 'ef-sun-batt', 'ef-sun-grid', 'ef-grid-home', 'ef-grid-batt', 'ef-batt-home']
      .map((id) => ($(id).classList.contains('on') ? '1' : '0')).join('') + (over ? 'x' : '');
    if (flows !== lastFlows) {
      lastFlows = flows;
      if (typeof EcoMotion !== 'undefined') EcoMotion.wake($('energy').querySelector('[data-motion-loop]'));
    }
    $('ev-solar').textContent = kw(n.solar_kw);
    $('ev-home').textContent = kw(n.load_kw);
    $('ev-grid').textContent = site.power_cut_since ? 'power cut' : n.import_kw > ON_KW ? `${kw(n.import_kw)} in` : 'idle';
    $('ev-export').textContent = !site.exports ? 'export off' : n.export_kw > ON_KW ? `${kw(n.export_kw)} sold` : '';
    $('ev-batt').textContent = site.battery_kwh > 0
      ? `${pct(n.battery_share)}${n.battery_charge_kw > ON_KW ? ' charging' : n.battery_discharge_kw > ON_KW ? ' covering' : ''}`
      : 'none';
    $('energy-battery').hidden = site.battery_kwh <= 0;
    $('energy-battery').textContent = site.battery_kwh > 0 ? batterySays(site, data) : '';
    // The battery's charge: the level grows or shrinks to it (transform, set through the CSSOM).
    $('ef-batt-level').style.setProperty('--level', String(Math.max(0, Math.min(1, n.battery_share ?? 0))));

    $('energy-stats').replaceChildren(
      stat('Solar today', kwh(t.solar_kwh), `${pct(t.self_consumption)} kept on site`),
      stat('Covered without the grid', pct(t.self_sufficiency), `of ${kwh(t.load_kwh)} used`),
      ...(site.battery_kwh > 0 ? [
        stat('Battery took in', kwh(t.battery_in_kwh), `${kwh(t.battery_from_grid_kwh)} from the grid`),
        stat('Battery gave', kwh(t.battery_out_kwh), 'in the peak hours'),
      ] : []),
      stat('Sold to the grid', kwh(t.export_kwh), `${bdt(m.export_bdt)} at BDT ${fmt(data.prices.export_rate)}/kWh`),
      stat('Bought from the grid', kwh(t.import_kwh), `${bdt(m.import_bdt)}, ${kwh(t.import_peak_kwh)} in the peak`),
      stat('Highest draw in peak hours', kw(t.peak_import_kw), limit === null ? 'no limit set' : `limit ${kw(limit)}`),
      stat('Net grid bill today', bdt(m.net_bdt), `bought minus sold, at ${site.price_note}`),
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
    } catch (error) {
      // One lost answer never takes the card away in the middle of a demo: the last figures stay until the next refresh.
      if ($('energy').dataset.siteId && (error.status === 0 || error.status >= 500)) return;
      $('energy').hidden = true; // an older server without the energy API just shows no card
      if ($('energy').dataset.siteId !== '') { $('energy').dataset.siteId = ''; document.dispatchEvent(new Event('ecosync:energy-shown')); }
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
    document.addEventListener('ecosync:power-cut', () => load(true));
    load(true);
  });
})();
