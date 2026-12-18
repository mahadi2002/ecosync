'use strict';

// Public Eco Board (SCRUM-39). Reads GET api/public/ecoboard.php every 15 s. No login, no Api helper
// (that one is for the logged-in pages). Text is set with textContent only.
const REFRESH_MS = 15000;
const $ = (id) => document.getElementById(id);
const num = (value, digits) => (value === null || value === undefined ? '-' : Number(value).toFixed(digits));

function render(data) {
  $('load').textContent = num(data.active_load_kw, 2);
  $('load-sub').textContent = `${data.devices_on} of ${data.devices_total} devices on`;
  $('zones').textContent = `${data.zones_occupied} / ${data.zones_total}`;
  $('zones-sub').textContent = 'rooms with people in them';
  $('carbon').textContent = data.carbon_intensity_g_per_kwh === null ? '-' : String(data.carbon_intensity_g_per_kwh);
  $('carbon-sub').textContent = data.carbon_intensity_g_per_kwh === null ? 'No grid data yet' : 'CO2 per kWh of grid power';

  $('saved-kwh').textContent = num(data.saved_kwh, 1);
  $('saved-co2').textContent = num(data.saved_co2_kg, 1);
  $('saved-bdt').textContent = num(data.saved_bdt, 0);
  $('saved-note').textContent = data.saved_kwh === null
    ? 'Savings appear after the first automation report.'
    : 'Savings from the latest automation report.';
}

function showError(text) {
  $('error').textContent = text;
  $('error').hidden = text === '';
  $('updated').classList.toggle('stale', text !== '');
}

async function refresh() {
  try {
    const response = await fetch('api/public/ecoboard.php', { headers: { Accept: 'application/json' } });
    const result = await response.json();
    if (!result.ok) throw new Error(result.error);
    render(result.data);
    $('updated').textContent = `Last updated: ${new Date().toLocaleTimeString([], { hour: '2-digit', minute: '2-digit', second: '2-digit' })}`;
    showError('');
  } catch {
    // Keep the last numbers on screen and say they may be old.
    showError('Cannot load the latest figures. The numbers below may be out of date. Retrying...');
  }
}

refresh();
setInterval(refresh, REFRESH_MS);
