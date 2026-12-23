'use strict';

// Dashboard "Solar" panel (SCRUM-124), from GET api/solar.php. Shown only when a site has a solar size
// or inverter readings. For each such site: solar now, the part of the load it covers, and what is
// taken from the grid (load minus solar, never below 0), each marked measured or estimated.
// It reloads whenever the dashboard does (its "Updated at" line changes) and on Refresh.
(() => {
  const $ = (id) => document.getElementById(id);
  const BASIS = { measured: 'measured', estimated: 'estimated' };
  const MIN_GAP_MS = 5000; // at 60x the dashboard reloads every second; the panel needs less
  let loading = false;
  let lastLoad = 0;
  let pending = null; // a reload held back by MIN_GAP_MS still happens, once, when the gap is over

  function el(tag, className, text) {
    const node = document.createElement(tag);
    if (className) node.className = className;
    if (text !== undefined) node.textContent = text; // never innerHTML
    return node;
  }

  const kw = (n) => (n === null ? '-' : `${Number(n).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })} kW`);

  function card(title, value, basis, sub) {
    const article = el('article', 'kpi');
    const head = el('h3', '', title);
    article.append(head, el('p', 'value', value));
    const line = el('p', 'sub');
    line.append(el('span', `badge${basis === 'measured' ? ' active' : ''}`, BASIS[basis] || basis));
    if (sub) line.append(` ${sub}`);
    article.append(line);
    return article;
  }

  // A place the Energy flow card already shows (solar, battery, grid, with the same figures) is left out
  // here, so the dashboard never shows it twice; the panel stays for other places with solar. The API is
  // still read on every dashboard reload, because it also records the hour's sunlight for the reports.
  let lastData = null;
  function shownByEnergyCard() {
    const card = $('energy');
    return card && !card.hidden && card.dataset.siteId ? Number(card.dataset.siteId) : null;
  }

  function render(data) {
    lastData = data;
    // Until the Energy flow card has answered (it sets data-site-id), wait, so the panel never shows and
    // then hides again (no layout shift). A page without that card renders at once.
    if ($('energy') && $('energy').dataset.siteId === undefined) return;
    const skip = shownByEnergyCard();
    const sites = data.sites.filter((s) => s.now !== null && s.site_id !== skip);
    $('solar').hidden = sites.length === 0;
    if (sites.length === 0) return;
    const radiation = data.radiation_w_m2 === null
      ? 'Sunlight unknown right now'
      : `Sunlight ${Math.round(data.radiation_w_m2)} W/m² (${data.radiation_source === 'scenario' ? 'simulated' : 'weather service'})`;
    $('solar-sub').textContent = radiation;
    $('solar-sites').replaceChildren(...sites.map((s) => {
      const box = el('section', 'solar-site');
      box.setAttribute('aria-label', `Solar at ${s.name}`);
      const size = s.solar_kw === null ? 'size not set' : `${s.solar_kw} kW system${s.battery_kwh ? `, ${s.battery_kwh} kWh battery` : ''}`;
      box.append(el('p', 'muted', `${s.name}: ${size}`));
      const n = s.now;
      const kpis = el('div', 'kpis');
      kpis.append(
        card('Solar now', kw(n.solar_kw), n.solar_basis, n.solar_basis === 'measured' ? 'inverter reading' : `size x sunlight x ${data.performance_ratio}`),
        card('Used from solar', kw(n.used_from_solar_kw), n.flow_basis, `of ${kw(n.load_kw)} load`),
        card('Taken from the grid', kw(n.grid_kw), n.flow_basis, 'load minus solar'),
      );
      box.append(kpis);
      return box;
    }));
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
      render(await Api.get('api/solar.php'));
    } catch {
      $('solar').hidden = true; // a server without the solar API (or a failed call) just shows no panel
    } finally {
      loading = false;
    }
  }

  document.addEventListener('ecosync:energy-shown', () => { if (lastData) render(lastData); });
  document.addEventListener('DOMContentLoaded', () => {
    if (!$('solar')) return;
    // dashboard.js rewrites "Updated at ..." after every reload: follow it, so the panel keeps up with the clock.
    const updated = $('updated');
    if (updated) new MutationObserver(() => load(false)).observe(updated, { childList: true, characterData: true, subtree: true });
    const refresh = $('refresh');
    if (refresh) refresh.addEventListener('click', () => load(true));
    load(true);
  });
})();
