'use strict';

// Monthly energy report (SCRUM-111). Built on GET api/reports/monthly.php?month=YYYY-MM, which uses
// the weekly report's calculation, so the same days show the same kWh on both pages.
const $ = (id) => document.getElementById(id);
const ROLE_NAMES = { SUPER_ADMIN: 'Super Admin', ADMIN: 'Admin', USER: 'User' };
const ALERT_NAMES = {
  OVER_RATED: 'Over rated power',
  LONG_RUNTIME: 'Long runtime',
  EMPTY_ZONE: 'Device on in an empty room',
  AFTER_HOURS: 'On after hours',
  SAFETY_BLOCKED: 'Safety device kept on',
  API_DOWN: 'External data down',
};
const BASIS_NAMES = { measured: 'Measured by a sensor', estimated: 'Estimated from rated watts' };
let chart = null;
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
    labels: report.days.map((d) => Number(d.date.slice(8))),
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
      scales: { x: scaleStyle('Day of the month'), y: { beginAtZero: true, ...scaleStyle('kWh') } },
      plugins: { legend: { display: false } },
    },
  });
  // On a phone, days with no energy are left out of the table (the chart above still shows every
  // day), so a month with a few busy days is not 31 rows long. Screens wider than a phone and print
  // keep every day.
  const anyUse = report.days.some((d) => d.kwh > 0);
  $('day-rows').replaceChildren(...report.days.map((d) => {
    const row = el('tr', anyUse && d.kwh === 0 ? 'zero-day' : '');
    row.append(cell('', `${d.weekday} ${longDate(d.date)}`), cell('num', fmt(d.kwh, 3), 'kWh'), netCell(d));
    return row;
  }));
  const zeroDays = report.days.filter((d) => d.kwh === 0).length;
  $('zero-days').hidden = zeroDays === 0 || zeroDays === report.days.length;
  $('zero-days').textContent = `${zeroDays} ${zeroDays === 1 ? 'day' : 'days'} with no energy used are not listed here; the chart shows every day.`;
  $('busiest').textContent = report.busiest_day
    ? `Busiest day: ${report.busiest_day.weekday} ${longDate(report.busiest_day.date)}, ${fmt(report.busiest_day.kwh, 2)} kWh.`
    : '';
}

function renderWeeks(report) {
  $('week-rows').replaceChildren(...report.weeks.map((w) => {
    const row = el('tr', w.kwh === 0 ? 'idle' : ''); // a week with no use is muted
    const days = w.days === 7 ? '' : ` (${w.days} ${w.days === 1 ? 'day' : 'days'} in this month)`;
    row.append(
      cell('', `${longDate(w.start)} to ${longDate(w.end)}${days}`),
      cell('num', fmt(w.kwh, 3), 'kWh'),
      cell('num', fmt(w.co2_kg, 3), 'CO2 kg'),
      cell('num', fmt(w.bdt, 2), 'BDT'),
    );
    return row;
  }));
}

// SCRUM-111: a label's watts are a maximum, so energy without a sensor is an estimate.
function renderDevices(report) {
  const basis = report.energy_basis;
  $('basis-summary').textContent = basis.measured_kwh > 0
    ? `${fmt(basis.measured_kwh, 2)} kWh measured by sensors, ${fmt(basis.estimated_kwh, 2)} kWh estimated from rated watts.`
    : 'No sensor reported this month, so every figure comes from the simulated day and rated watts.';
  $('device-rows').replaceChildren(...report.by_device.map((d) => {
    const row = el('tr');
    row.append(el('td', '', d.name), cell('num', fmt(d.kwh, 3), 'kWh'), cell('', BASIS_NAMES[d.energy_basis] || d.energy_basis, 'Basis'));
    return row;
  }));
  // The summary line above already says how the figures were found: the Basis column only shows when the
  // devices differ (one says "measured", another "estimated").
  $('device-rows').closest('table').classList.toggle('one-basis', new Set(report.by_device.map((d) => d.energy_basis)).size <= 1);
}

function renderSavings(savings) {
  const latest = savings.latest;
  $('split').hidden = true;
  $('savings-note').hidden = latest === null;
  if (latest === null) {
    $('savings-summary').textContent = 'No savings comparison yet.';
    return;
  }
  $('savings-summary').textContent = `Latest savings comparison, run on ${latest.created_at.slice(0, 10)}: `
    + `saved ${fmt(latest.saved_kwh, 2)} kWh, ${fmt(latest.co2_saved_kg, 2)} kg CO2 and BDT ${fmt(latest.bdt_saved, 2)}.`;
  const split = latest.by_rule;
  if (!split) {
    $('savings-summary').textContent += ' The per-rule split is not available for this run.';
    return;
  }
  const rows = split.rules.map((r) => ({ name: r.name, decisions: String(r.decisions), kwh: r.kwh, kg: r.kg, bdt: r.bdt }));
  if (split.combined) rows.push({ name: 'Combined effects', decisions: '-', ...split.combined });
  if (rows.length === 0) {
    $('savings-summary').textContent += ' No rule acted in that run.';
    return;
  }
  $('rule-rows').replaceChildren(...rows.map((r) => {
    const row = el('tr');
    row.append(
      el('td', '', r.name),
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
    ? 'No alerts this month.'
    : `${alerts.total} ${alerts.total === 1 ? 'alert' : 'alerts'} this month.`;
  $('alert-rows').replaceChildren(...Object.entries(alerts.by_type).map(([type, count]) => {
    const row = el('tr');
    row.append(el('td', '', ALERT_NAMES[type] || type), cell('num', String(count), 'Alerts'));
    return row;
  }));
}

// SCRUM-124: rooftop solar for the month, at the report's own tariff and carbon factor.
const SOLAR_BASIS = { measured: 'Measured by the inverter', estimated: 'Estimated from sunlight', mixed: 'Partly measured' };
function renderSolar(report) {
  const solar = report.solar;
  $('solar').hidden = !solar || solar.sites.length === 0;
  if ($('solar').hidden) return;
  const t = solar.totals;
  $('solar-summary').textContent = `The panels gave ${fmt(t.solar_kwh, 2)} kWh and replaced ${fmt(t.grid_avoided_kwh, 2)} kWh from the grid: `
    + `BDT ${fmt(t.bdt_saved, 2)} saved and ${fmt(t.co2_avoided_kg, 2)} kg CO2 avoided.`;
  $('solar-rows').replaceChildren(...solar.sites.map((s) => {
    const row = el('tr');
    row.append(
      el('td', '', s.name),
      cell('num', fmt(s.solar_kwh, 3), 'Solar kWh'),
      cell('num', fmt(s.grid_avoided_kwh, 3), 'Grid kWh avoided'),
      cell('num', fmt(s.bdt_saved, 2), 'BDT saved'),
      cell('num', fmt(s.co2_avoided_kg, 3), 'CO2 avoided kg'),
      cell('', SOLAR_BASIS[s.basis] || s.basis, 'Basis'),
    );
    return row;
  }));
  $('solar-note').textContent = `Estimates use size x sunlight x ${solar.performance_ratio}. Grid energy avoided is the solar used on the site, directly or from its battery; solar sent back to the grid is not counted. `
    + 'BDT saved is at the normal price; the net bill also counts the peak price, solar sold and power bought for the battery.';
}

// The User's own budget (api/account.php) against the month on screen. Undefined: the recorded demo, no budget there.
let budget;
function renderBudget() {
  $('budget').hidden = budget === undefined;
  if (budget === undefined || !lastReport) return;
  // The net bill when the month has one, else all energy used at the normal price.
  const net = lastReport.net;
  const hasNet = Boolean(net) && net.bdt !== null;
  const used = !lastReport.has_data ? 0 : hasNet ? Math.max(0, net.bdt) : lastReport.totals.bdt;
  const kind = hasNet ? (net.solar ? ', the net bill after solar and battery' : '') : ', before solar, because this month has no energy flow data';
  $('budget-remove').hidden = budget === null;
  $('budget-bar').style.visibility = budget === null ? 'hidden' : ''; // keeps its room, so nothing moves
  if (document.activeElement !== $('budget-input')) $('budget-input').value = budget ?? '';
  if (budget === null) {
    $('budget-line').textContent = 'Set what you want to spend on electricity in a month, and see here how much of it is used.';
    return;
  }
  const share = Math.round((used / budget) * 100);
  const over = used > budget;
  $('budget-line').textContent = `BDT ${fmt(used, 2)} of ${fmt(budget, 0)} used (${share}%)${lastReport.has_data ? kind : ''}. `
    + (over ? `That is BDT ${fmt(used - budget, 2)} over your budget.` : `BDT ${fmt(budget - used, 2)} left.`);
  $('budget-bar').setAttribute('aria-valuenow', String(Math.min(share, 100)));
  $('budget-bar').setAttribute('aria-valuetext', `${share}% of the budget used`);
  $('budget-fill').style.transform = `scaleX(${Math.min(used / budget, 1)})`;
  $('budget-bar').classList.toggle('near', share >= 80 && !over);
  $('budget-bar').classList.toggle('over', over);
}

async function saveBudget(value, done) {
  try {
    budget = (await Api.patch('api/account.php', { action: 'budget', monthly_budget_bdt: value })).monthly_budget_bdt;
    $('budget-input').value = budget ?? '';
    renderBudget();
    showMessage(done, false);
  } catch (error) {
    showMessage(error.message, true);
  }
}

$('budget-form').addEventListener('submit', (event) => {
  event.preventDefault();
  if (!$('budget-input').checkValidity()) {
    showMessage('Write the budget as a whole number of BDT, from 1 to 10,000,000.', true);
    return;
  }
  saveBudget(Number($('budget-input').value), 'Budget saved.');
});
$('budget-remove').addEventListener('click', () => saveBudget(null, 'Budget removed.'));

// The report's own figures as a CSV file, made in the browser. A leading =, +, - or @ in a device's name is kept as
// text, so a spreadsheet never runs it as a formula.
function csvField(value) {
  if (typeof value === 'number') return String(value);
  const text = /^[=+\-@\t\r]/.test(value) ? `'${value}` : value;
  return `"${text.replaceAll('"', '""')}"`;
}

function csvText(report) {
  const rows = [
    ['EcoSync monthly report', report.month],
    ['Energy used (kWh)', report.totals.kwh],
    ['CO2 (kg)', report.totals.co2_kg],
    ['Cost of all energy used (BDT)', report.totals.bdt],
    ...(report.net ? [['Net bill (BDT)', report.net.bdt ?? 'Not known']] : []),
    [],
    ['Day', 'kWh', 'Net bill (BDT)'],
    ...report.days.map((d) => [d.date, d.kwh, d.net_bdt ?? (d.kwh > 0 ? 'No flow data' : '')]),
    [],
    ['Device', 'kWh', 'Basis'],
    ...report.by_device.map((d) => [d.name, d.kwh, BASIS_NAMES[d.energy_basis] || d.energy_basis]),
  ];
  return `\uFEFF${rows.map((row) => row.map(csvField).join(',')).join('\r\n')}\r\n`; // the first mark tells Excel it is UTF-8
}

$('csv').addEventListener('click', () => {
  const link = el('a');
  link.href = URL.createObjectURL(new Blob([csvText(lastReport)], { type: 'text/csv;charset=utf-8' }));
  link.download = `ecosync-${lastReport.month}.csv`;
  link.click();
  setTimeout(() => URL.revokeObjectURL(link.href), 10000);
});

function render(report) {
  lastReport = report;
  $('csv').disabled = !report.has_data;
  renderBudget();
  $('report').hidden = false;
  renderNet(report, 'month');
  $('range').textContent = `${longDate(report.start)} to ${longDate(report.end)}`;
  $('month').value = report.month;
  $('empty').hidden = report.has_data;
  $('energy').hidden = !report.has_data;
  if (report.has_data) {
    $('kpi-kwh').textContent = `${fmt(report.totals.kwh, 2)} kWh`;
    $('kpi-kwh-sub').textContent = 'Total for the month';
    $('kpi-co2').textContent = `${fmt(report.totals.co2_kg, 2)} kg`;
    $('kpi-co2-sub').textContent = `At ${fmt(report.carbon_factor_kg_per_kwh, 2)} kg per kWh for all energy used, before solar`;
    $('kpi-bdt').textContent = `BDT ${fmt(report.totals.bdt, 2)}`;
    $('kpi-bdt-sub').textContent = `At BDT ${fmt(report.tariff_bdt_per_kwh, 2)} per kWh for all energy used, before solar`;
    renderWeeks(report);
    renderDays(report);
    renderDevices(report);
    renderPrintSummary(report, 'The CSV file or the monthly report on screen');
  } else if (chart) {
    chart.destroy();
    chart = null;
  }
  renderSolar(report);
  renderSavings(report.savings);
  renderAlerts(report.alerts);
}

async function load(month) {
  const query = month ? `?month=${encodeURIComponent(month)}` : '';
  setBusy(true);
  try {
    render(await Api.get(`api/reports/monthly.php${query}`));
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
$('month').addEventListener('change', () => {
  if ($('month').value) load($('month').value);
});
$('refresh').addEventListener('click', () => load($('month').value || null));

$('logout').addEventListener('click', async () => {
  try {
    await Api.post('api/auth/logout.php');
    window.location.assign('login.html');
  } catch (error) {
    showMessage(error.message, true);
  }
});

// About the rows a month needs: 5 weeks; on screen only its days with energy are listed.
placeholderRows('week-rows', 5, 4);
placeholderRows('day-rows', 3, 3);
placeholderRows('device-rows', 8, 3);

(async () => {
  const me = await Api.me();
  $('who').textContent = me.full_name;
  $('role').textContent = ROLE_NAMES[me.role];
  $('users-link').hidden = me.role !== 'SUPER_ADMIN';
  budget = me.monthly_budget_bdt;
  $('budget').hidden = budget === undefined;
  // The words a set budget will have, unseen until the report is here, so the line already has its final height.
  if (budget) $('budget-line').textContent = `BDT ${fmt(budget, 2)} of ${fmt(budget, 0)} used (100%), the net bill after solar and battery. BDT ${fmt(budget, 2)} left.`;
  await load(null);
})().catch((error) => showMessage(error.message, true));
