'use strict';

// Weekly energy report (SCRUM-92). Built on GET api/reports/weekly.php?week=YYYY-Www.
const $ = (id) => document.getElementById(id);
const ROLE_NAMES = { SUPER_ADMIN: 'Super Admin', ADMIN: 'Admin', USER: 'User' };
const ALERT_NAMES = {
  OVER_RATED: 'Over rated power',
  LONG_RUNTIME: 'Long runtime',
  EMPTY_ZONE: 'Device on in an empty room',
  AFTER_HOURS: 'On after hours',
  SAFETY_BLOCKED: 'Safety device kept on',
  API_DOWN: 'External data down',
  ANOMALY: 'Unusual use',
  SENSOR_SILENT: 'Sensor is quiet',
  DEVICE_UNREACHABLE: 'Real device did not answer',
};
const BASIS_NAMES = { measured: 'Measured by a sensor', estimated: 'Estimated from rated watts' };
let chart = null;
let operator = true; // the savings comparison is the UIU building's
let lastReport = null; // kept so the chart can be redrawn in the other theme or for print

// Chart colours come from the theme tokens, so the chart follows light and dark.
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

// "2026-12-21" -> "21 Dec 2026", built from the parts so the browser's time zone cannot shift the day.
function longDate(ymd) {
  const [y, m, d] = ymd.split('-').map(Number);
  return new Date(y, m - 1, d).toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric' });
}

function renderDays(report) {
  const data = {
    labels: report.days.map((d) => d.weekday),
    datasets: [{ label: 'kWh', data: report.days.map((d) => d.kwh), backgroundColor: cssVar('--primary') }],
  };
  if (chart) {
    chart.destroy();
    chart = null;
  }
  chart = new Chart($('day-chart'), {
    type: 'bar',
    data,
    options: {
      responsive: true,
      maintainAspectRatio: false,
      animation: false, // draws at once, so a redraw for print is ready before the page is printed
      scales: { x: scaleStyle('Day'), y: { beginAtZero: true, ...scaleStyle('kWh') } },
      plugins: { legend: { display: false } },
    },
  });
  $('day-rows').replaceChildren(...report.days.map((d) => {
    const row = el('tr', d.kwh === 0 ? 'idle' : ''); // a day with no use is muted
    row.append(cell('', `${d.weekday} ${longDate(d.date)}`), cell('num', fmt(d.kwh, 3), 'kWh'), netCell(d));
    return row;
  }));
  $('busiest').textContent = report.busiest_day
    ? `Busiest day: ${report.busiest_day.weekday} ${longDate(report.busiest_day.date)}, ${fmt(report.busiest_day.kwh, 2)} kWh.`
    : '';
}

// SCRUM-111: a label's watts are a maximum, so energy without a sensor is an estimate.
// Older answers have no by_device; the section then stays empty.
function renderDevices(report) {
  const basis = report.energy_basis;
  $('basis-summary').textContent = !basis ? ''
    : basis.measured_kwh > 0
      ? `${fmt(basis.measured_kwh, 2)} kWh measured by sensors, ${fmt(basis.estimated_kwh, 2)} kWh estimated from rated watts.`
      : 'No sensor reported this week, so every figure is an estimate from rated watts (in the UIU building, from its simulated day).';
  $('device-rows').replaceChildren(...(report.by_device || []).map((d) => {
    const row = el('tr');
    row.append(el('td', '', d.name), cell('num', fmt(d.kwh, 3), 'kWh'), cell('', BASIS_NAMES[d.energy_basis] || d.energy_basis, 'Basis'));
    return row;
  }));
  // The summary line above already says how the figures were found: the Basis column only shows when the
  // devices differ (one says "measured", another "estimated").
  $('device-rows').closest('table').classList.toggle('one-basis', new Set((report.by_device || []).map((d) => d.energy_basis)).size <= 1);
}

function renderSavings(savings) {
  const latest = savings.latest;
  $('split').hidden = true;
  $('savings-note').hidden = latest === null;
  if (latest === null) {
    $('savings-summary').textContent = operator ? 'No savings comparison yet.' : 'The comparison with and without automation is made for the UIU building only.';
    return;
  }
  $('savings-summary').textContent = `Latest savings comparison, run on ${latest.created_at.slice(0, 10)}: `
    + `saved ${fmt(latest.saved_kwh, 2)} kWh, ${fmt(latest.co2_saved_kg, 2)} kg CO2 and BDT ${fmt(latest.bdt_saved, 2)}${latest.price_note ? ` (at ${latest.price_note})` : ''}. ${Format.heldBack(latest.held_back)}`.trim();
  const split = latest.by_rule;
  if (!split) {
    $('savings-summary').textContent += ' The per-rule split is not available for this run.';
    return;
  }
  const rows = split.rules.map((r) => ({ name: r.name, decisions: String(r.decisions), kwh: r.kwh, kg: r.kg, bdt: r.bdt, held: r.held_back }));
  if (split.combined) rows.push({ name: 'Combined effects', decisions: '-', ...split.combined });
  if (rows.length === 0) {
    $('savings-summary').textContent += ' No rule acted in that run.';
    return;
  }
  $('rule-rows').replaceChildren(...rows.map((r) => {
    const row = el('tr');
    row.append(
      el('td', '', r.held ? `${r.name} ${Format.HELD_BACK}` : r.name),
      cell('num', r.decisions, 'Decisions'),
      cell('num', fmt(r.kwh, 3), 'Saved kWh'),
      cell('num', fmt(r.kg, 3), 'CO2 saved kg'),
      cell('num', fmt(r.bdt, 2), 'BDT saved'),
    );
    return row;
  }));
  $('split').hidden = false;
}

function renderAlerts(alerts) {
  $('alerts-summary').textContent = alerts.total === 0
    ? 'No alerts this week.'
    : `${alerts.total} ${alerts.total === 1 ? 'alert' : 'alerts'} this week.`;
  $('alert-rows').replaceChildren(...Object.entries(alerts.by_type).map(([type, count]) => {
    const row = el('tr');
    row.append(el('td', '', ALERT_NAMES[type] || type), cell('num', String(count), 'Alerts'));
    return row;
  }));
}

function render(report) {
  lastReport = report;
  $('report').hidden = false;
  renderNet(report, 'week');
  $('range').textContent = `${longDate(report.start)} to ${longDate(report.end)} (${report.week})`;
  choosePeriod('week', report.week, 52, weekBefore, weekWords);
  $('empty').hidden = report.has_data;
  $('energy').hidden = !report.has_data;
  if (report.has_data) {
    $('kpi-kwh').textContent = `${fmt(report.totals.kwh, 2)} kWh`;
    $('kpi-kwh-sub').textContent = `Total for the week${report.two_clocks ? `. ${Format.TWO_CLOCKS}` : ''}`;
    $('kpi-co2').textContent = `${fmt(report.totals.co2_kg, 2)} kg`;
    $('kpi-co2-sub').textContent = `At ${fmt(report.carbon_factor_kg_per_kwh, 2)} kg per kWh for all energy used, before solar`;
    $('kpi-bdt').textContent = `BDT ${fmt(report.totals.bdt, 2)}`;
    $('kpi-bdt-sub').textContent = `${report.price_note ? `At ${report.price_note}, for` : 'For'} all energy used, before solar`;
    renderDays(report);
    renderDevices(report);
    renderPrintSummary(report, 'The weekly report on screen');
  } else if (chart) {
    chart.destroy();
    chart = null;
  }
  renderSavings(report.savings);
  renderAlerts(report.alerts);
}

csvButton('week', () => lastReport, (report) => [
  ['EcoSync weekly report', report.week],
  ...csvTotals(report),
  [],
  ['Day', 'kWh', 'Net bill (BDT)'],
  ...report.days.map((d) => [d.date, d.kwh, csvNet(d)]),
  [],
  ['Device', 'kWh', 'Basis'],
  ...(report.by_device || []).map((d) => [d.name, d.kwh, BASIS_NAMES[d.energy_basis] || d.energy_basis]),
  [],
  ['Alert', 'Count'],
  ...Object.entries(report.alerts.by_type).map(([type, count]) => [ALERT_NAMES[type] || type, count]),
]);

async function load(week) {
  const query = week ? `?week=${encodeURIComponent(week)}` : '';
  setBusy(true);
  try {
    render(await Api.get(`api/reports/weekly.php${query}`));
    showMessage('', false);
  } catch (error) {
    showMessage(error.message, true);
    if (!lastReport) $('report').hidden = true;
  }
  setBusy(false);
}

// Redraw the chart with the other theme's colours (theme.js dispatches 'themechange').
document.addEventListener('themechange', () => {
  if (lastReport && lastReport.has_data) renderDays(lastReport);
});

// Paper is white, so the chart is drawn with the light colours while printing (a dark theme
// would give light text on white). Some browsers send beforeprint/afterprint, some only change
// the print media query; both are handled and the first one to arrive wins.
let printing = false;
let themeBeforePrint = null;
function startPrint() {
  if (printing) return;
  printing = true;
  const root = document.documentElement;
  themeBeforePrint = root.getAttribute('data-theme');
  root.setAttribute('data-theme', 'light');
  if (lastReport && lastReport.has_data) renderDays(lastReport);
}
function endPrint() {
  if (!printing) return;
  printing = false;
  document.documentElement.setAttribute('data-theme', themeBeforePrint || 'light');
  if (lastReport && lastReport.has_data) renderDays(lastReport);
}
window.addEventListener('beforeprint', startPrint);
window.addEventListener('afterprint', endPrint);
if (window.matchMedia) {
  window.matchMedia('print').addEventListener('change', (event) => (event.matches ? startPrint() : endPrint()));
}

$('print').addEventListener('click', () => window.print());
$('week').addEventListener('change', () => {
  load($('week').value);
});
$('refresh').addEventListener('click', () => load($('week').value || null));

$('logout').addEventListener('click', async () => {
  try {
    await Api.post('api/auth/logout.php');
    window.location.assign('login.html');
  } catch (error) {
    showMessage(error.message, true);
  }
});

placeholderRows('day-rows', 7, 3);
placeholderRows('device-rows', 8, 3);

(async () => {
  const me = await Api.me();
  $('who').textContent = me.full_name;
  $('role').textContent = ROLE_NAMES[me.role];
  $('users-link').hidden = me.role !== 'SUPER_ADMIN';
  operator = me.operator !== false;
  nameSavingsLink(me);
  await load(null);
})().catch((error) => showMessage(error.message, true));
