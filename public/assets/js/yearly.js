'use strict';

// Yearly energy report (SCRUM-124). Built on GET api/reports/yearly.php?year=YYYY: each month row is
// that month's monthly report, and the year's totals are the sums of the months, so this page and
// the monthly page always agree. Rooftop solar is shown month by month and per place.
const $ = (id) => document.getElementById(id);
const ROLE_NAMES = { SUPER_ADMIN: 'Super Admin', ADMIN: 'Admin', USER: 'User' };
const SOLAR_BASIS = { measured: 'Measured by the inverter', estimated: 'Estimated from sunlight', mixed: 'Partly measured' };
let chart = null;
let lastReport = null; // kept so the chart can be redrawn in the other theme or for print

function cssVar(name) {
  return getComputedStyle(document.documentElement).getPropertyValue(name).trim();
}

function scaleStyle(title) {
  const text = cssVar('--text-2');
  const grid = cssVar('--border');
  return { title: { display: true, text: title, color: text }, ticks: { color: text }, grid: { color: grid }, border: { color: grid } };
}

function showMessage(text, isError) {
  $('message').textContent = text;
  $('message').classList.toggle('error', isError);
  $('message').hidden = text === '';
}

function el(tag, className, text) {
  const node = document.createElement(tag);
  if (className) node.className = className;
  if (text !== undefined) node.textContent = text; // never innerHTML
  return node;
}

function cell(className, text, label) {
  const node = el('td', className, text);
  if (label) node.dataset.label = label; // shown first when the table stacks on a phone
  return node;
}

const fmt = (n, digits) => Number(n).toLocaleString('en-US', { minimumFractionDigits: digits, maximumFractionDigits: digits });

// "2026-03" -> "March 2026", built from the parts so the browser's time zone cannot shift the month.
function monthName(ym) {
  const [y, m] = ym.split('-').map(Number);
  return new Date(y, m - 1, 1).toLocaleDateString('en-GB', { month: 'long', year: 'numeric' });
}

function renderChart(report) {
  if (chart) {
    chart.destroy();
    chart = null;
  }
  if (typeof Chart === 'undefined') return;
  chart = new Chart($('month-chart'), {
    type: 'bar',
    data: {
      labels: report.months.map((m) => monthName(m.month).slice(0, 3)),
      datasets: [{ label: 'kWh', data: report.months.map((m) => m.kwh), backgroundColor: cssVar('--primary') }],
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      animation: false, // draws at once, so a redraw for print is ready before the page is printed
      scales: { x: scaleStyle('Month'), y: { beginAtZero: true, ...scaleStyle('kWh') } },
      plugins: { legend: { display: false } },
    },
  });
}

function totalRow(label, cells) {
  const row = el('tr');
  const head = el('th', '', label);
  head.scope = 'row';
  row.append(head, ...cells);
  return row;
}

function renderMonths(report) {
  $('month-rows').replaceChildren(...report.months.map((m) => {
    const row = el('tr', m.kwh === 0 ? 'idle' : ''); // a month with no use is muted, so the months that count stand out
    row.append(
      el('td', '', monthName(m.month)),
      cell('num', fmt(m.kwh, 3), 'kWh'),
      cell('num', fmt(m.co2_kg, 3), 'CO2 kg'),
      cell('num', fmt(m.bdt, 2), 'BDT'),
      netCell(m),
    );
    return row;
  }));
  const t = report.totals;
  $('month-total').replaceChildren(totalRow('Year', [cell('num', fmt(t.kwh, 3), 'kWh'), cell('num', fmt(t.co2_kg, 3), 'CO2 kg'), cell('num', fmt(t.bdt, 2), 'BDT'),
    netCell({ kwh: t.kwh, net_bdt: report.net ? report.net.bdt : null })]));
  const b = report.energy_basis;
  $('basis-summary').textContent = b.measured_kwh > 0
    ? `${fmt(b.measured_kwh, 2)} kWh measured by sensors, ${fmt(b.estimated_kwh, 2)} kWh estimated from rated watts.`
    : 'No sensor reported this year, so every figure is an estimate from rated watts (in the UIU building, from its simulated day).';
}

function solarCells(s) {
  return [
    cell('num', fmt(s.solar_kwh, 3), 'Solar kWh'),
    cell('num', fmt(s.grid_avoided_kwh, 3), 'Grid kWh avoided'),
    cell('num', fmt(s.bdt_saved, 2), 'BDT saved'),
    cell('num', fmt(s.co2_avoided_kg, 3), 'CO2 avoided kg'),
  ];
}

function renderSolar(report) {
  const solar = report.solar;
  $('solar').hidden = !solar || solar.totals === null || solar.sites.length === 0;
  if ($('solar').hidden) return;
  const t = solar.totals;
  $('solar-summary').textContent = `Over the year the panels gave ${fmt(t.solar_kwh, 2)} kWh and replaced ${fmt(t.grid_avoided_kwh, 2)} kWh from the grid: `
    + `BDT ${fmt(t.bdt_saved, 2)} saved and ${fmt(t.co2_avoided_kg, 2)} kg CO2 avoided.`;
  const empty = { solar_kwh: 0, grid_avoided_kwh: 0, bdt_saved: 0, co2_avoided_kg: 0, basis: 'estimated' };
  $('solar-rows').replaceChildren(...report.months.map((m) => {
    const s = m.solar || empty;
    const row = el('tr');
    row.append(el('td', '', monthName(m.month)), ...solarCells(s), cell('', SOLAR_BASIS[s.basis] || s.basis, 'Basis'));
    return row;
  }));
  $('solar-total').replaceChildren(totalRow('Year', [...solarCells(t), cell('', SOLAR_BASIS[t.basis] || t.basis, 'Basis')]));
  $('solar-site-rows').replaceChildren(...solar.sites.map((s) => {
    const row = el('tr');
    row.append(el('td', '', s.name), cell('num', s.solar_kw === null ? '-' : fmt(s.solar_kw, 2), 'Size kW'), ...solarCells(s));
    return row;
  }));
  $('solar-note').textContent = 'Each month is that month\'s report; the year is their sum. Grid energy avoided is the solar used on the site, '
    + 'directly or from its battery, at the report\'s prices and carbon factor.';
}

function render(report) {
  lastReport = report;
  $('report').hidden = false;
  renderNet(report, 'year');
  $('range').textContent = `January to December ${report.year}`;
  $('year').value = report.year;
  $('empty').hidden = report.has_data;
  $('energy').hidden = !report.has_data;
  if (report.has_data) {
    $('kpi-kwh').textContent = `${fmt(report.totals.kwh, 2)} kWh`;
    $('kpi-kwh-sub').textContent = `Total for the year${report.two_clocks ? `. ${Format.TWO_CLOCKS}` : ''}`;
    $('kpi-co2').textContent = `${fmt(report.totals.co2_kg, 2)} kg`;
    $('kpi-co2-sub').textContent = report.carbon_factor_varies
      ? 'Carbon factor varies by month'
      : `At ${fmt(report.carbon_factor_kg_per_kwh, 2)} kg per kWh for all energy used, before solar`;
    $('kpi-bdt').textContent = `BDT ${fmt(report.totals.bdt, 2)}`;
    $('kpi-bdt-sub').textContent = `${report.price_note ? `At ${report.price_note}, for` : 'For'} all energy used, before solar`;
    renderMonths(report);
    renderChart(report);
  } else if (chart) {
    chart.destroy();
    chart = null;
  }
  renderSolar(report);
}

csvButton('year', () => lastReport, (report) => [
  ['EcoSync yearly report', String(report.year)],
  ...csvTotals(report),
  [],
  ['Month', 'kWh', 'CO2 (kg)', 'BDT', 'Net bill (BDT)', 'Solar kWh'],
  ...report.months.map((m) => [m.month, m.kwh, m.co2_kg, m.bdt, csvNet(m), m.solar ? m.solar.solar_kwh : 0]),
]);

async function load(year) {
  const query = year ? `?year=${encodeURIComponent(year)}` : '';
  setBusy(true);
  try {
    render(await Api.get(`api/reports/yearly.php${query}`));
    showMessage('', false);
  } catch (error) {
    showMessage(error.message, true);
    if (!lastReport) $('report').hidden = true;
  }
  setBusy(false);
}

document.addEventListener('themechange', () => {
  if (lastReport && lastReport.has_data) renderChart(lastReport);
});

// Paper is white, so the chart is drawn with the light colours while printing (as on the monthly page).
let printing = false;
let themeBeforePrint = null;
function startPrint() {
  if (printing) return;
  printing = true;
  const root = document.documentElement;
  themeBeforePrint = root.getAttribute('data-theme');
  root.setAttribute('data-theme', 'light');
  if (lastReport && lastReport.has_data) renderChart(lastReport);
}
function endPrint() {
  if (!printing) return;
  printing = false;
  document.documentElement.setAttribute('data-theme', themeBeforePrint || 'light');
  if (lastReport && lastReport.has_data) renderChart(lastReport);
}
window.addEventListener('beforeprint', startPrint);
window.addEventListener('afterprint', endPrint);
if (window.matchMedia) {
  window.matchMedia('print').addEventListener('change', (event) => (event.matches ? startPrint() : endPrint()));
}

$('print').addEventListener('click', () => window.print());
$('year').addEventListener('change', () => {
  if (/^\d{4}$/.test($('year').value)) load($('year').value);
});
$('refresh').addEventListener('click', () => load($('year').value || null));

$('logout').addEventListener('click', async () => {
  try {
    await Api.post('api/auth/logout.php');
    window.location.assign('login.html');
  } catch (error) {
    showMessage(error.message, true);
  }
});

placeholderRows('month-rows', 12, 5);
placeholderRows('month-total', 1, 5);

(async () => {
  const me = await Api.me();
  $('who').textContent = me.full_name;
  $('role').textContent = ROLE_NAMES[me.role];
  $('users-link').hidden = me.role !== 'SUPER_ADMIN';
  nameSavingsLink(me);
  await load(null);
})().catch((error) => showMessage(error.message, true));
