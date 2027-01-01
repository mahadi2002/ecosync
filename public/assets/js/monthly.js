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
  ANOMALY: 'Unusual use',
  SENSOR_SILENT: 'Sensor is quiet',
  DEVICE_UNREACHABLE: 'Real device did not answer',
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
    : 'No sensor reported this month, so every figure is an estimate from rated watts (in the UIU building, from its simulated day).';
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
    ? 'No alerts this month.'
    : `${alerts.total} ${alerts.total === 1 ? 'alert' : 'alerts'} this month.`;
  $('alert-rows').replaceChildren(...Object.entries(alerts.by_type).map(([type, count]) => {
    const row = el('tr');
    row.append(el('td', '', ALERT_NAMES[type] || type), cell('num', String(count), 'Alerts'));
    return row;
  }));
}

// SCRUM-124: rooftop solar for the month, at the report's own prices and carbon factor.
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
    + 'BDT saved is the grid price of the hour the solar was used in; the net bill also counts solar sold and power bought for the battery.';
}

// The User's own budget against the month on screen, and how the month ends at this pace (api/budget.php, which also
// decides the warnings in the bell). Undefined: the recorded demo, no budget there.
let budget;
let spent = null; // the answer for the month on screen
const bdt = (n) => `BDT ${fmt(n, 0)}`;
const shortDay = (ymd) => new Date(`${ymd}T12:00:00`).toLocaleDateString('en-GB', { day: 'numeric', month: 'long' });

// How the cost was found: the price steps of homes, or the net bill of the report below.
function budgetBasis() {
  const kinds = new Set(spent.places.map((p) => p.basis));
  if (kinds.size === 0) return '';
  if (kinds.size > 1) return ' Homes count by the official price steps with VAT, your other places by their net bill.';
  if (kinds.has('steps')) return ' By the official price steps for homes, with VAT.';
  return kinds.has('net') ? ' The net bill of the report below.' : ' The cost of all energy in the report below.';
}

function forecastText(f) {
  const parts = [`At this pace the month ends at about ${bdt(f.bdt)}`];
  if (budget !== null) parts[0] += f.bdt > budget ? `, ${bdt(f.bdt - budget)} over your budget` : ', within your budget';
  parts[0] += '.';
  if (f.budget_on) parts.push(`The budget would be used up on ${shortDay(f.budget_on)}.`);
  if (f.budget_on && f.stay_under_per_day_bdt !== null) parts.push(`To stay within it, use at most ${bdt(f.stay_under_per_day_bdt)} a day (now ${bdt(f.per_day_bdt)}).`);
  if (f.days < 7) parts.push(`An early guess, from ${f.days} ${f.days === 1 ? 'day' : 'days'} of data.`);
  return parts.join(' ');
}

function renderBudget() {
  $('budget').hidden = budget === undefined;
  if (budget === undefined || spent === null) return;
  $('budget-remove').hidden = budget === null;
  $('budget-bar').style.visibility = budget === null ? 'hidden' : ''; // keeps its room, so nothing moves
  if (document.activeElement !== $('budget-input')) $('budget-input').value = budget ?? '';
  $('budget-forecast').hidden = spent.forecast === null;
  $('budget-forecast').textContent = spent.forecast === null ? '' : forecastText(spent.forecast);
  if (budget === null) {
    $('budget-line').textContent = `${spent.has_data ? `${bdt(spent.used_bdt)} used. ` : ''}Set what you want to spend in a month, and EcoSync warns you at 80% and at 100% of it.`;
    return;
  }
  const over = spent.used_bdt >= budget;
  $('budget-line').textContent = `BDT ${fmt(spent.used_bdt, 2)} of ${fmt(budget, 0)} used (${spent.share}%). `
    + `${over ? `That is BDT ${fmt(spent.used_bdt - budget, 2)} over your budget.` : `BDT ${fmt(budget - spent.used_bdt, 2)} left.`}${budgetBasis()}`;
  $('budget-bar').setAttribute('aria-valuenow', String(Math.min(spent.share, 100)));
  $('budget-bar').setAttribute('aria-valuetext', `${spent.share}% of the budget used`);
  $('budget-fill').style.transform = `scaleX(${Math.min(spent.used_bdt / budget, 1)})`;
  $('budget-bar').classList.toggle('near', spent.share >= 80 && !over);
  $('budget-bar').classList.toggle('over', over);
}

async function loadBudget(month) {
  if (budget === undefined) return;
  const answer = await Api.get(`api/budget.php?month=${encodeURIComponent(month)}`);
  if (lastReport && lastReport.month !== month) return; // another month was chosen meanwhile
  spent = answer;
  renderBudget();
}

async function saveBudget(value, done) {
  try {
    budget = (await Api.patch('api/account.php', { action: 'budget', monthly_budget_bdt: value })).monthly_budget_bdt;
    $('budget-input').value = budget ?? '';
    await loadBudget(lastReport.month);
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

csvButton('month', () => lastReport, (report) => [
  ['EcoSync monthly report', report.month],
  ...csvTotals(report),
  [],
  ['Day', 'kWh', 'Net bill (BDT)'],
  ...report.days.map((d) => [d.date, d.kwh, csvNet(d)]),
  [],
  ['Device', 'kWh', 'Basis'],
  ...report.by_device.map((d) => [d.name, d.kwh, BASIS_NAMES[d.energy_basis] || d.energy_basis]),
]);

function render(report) {
  lastReport = report;
  $('report').hidden = false;
  renderNet(report, 'month');
  $('range').textContent = `${longDate(report.start)} to ${longDate(report.end)}`;
  choosePeriod('month', report.month, 24, monthBefore, monthWords);
  $('empty').hidden = report.has_data;
  $('energy').hidden = !report.has_data;
  if (report.has_data) {
    $('kpi-kwh').textContent = `${fmt(report.totals.kwh, 2)} kWh`;
    $('kpi-kwh-sub').textContent = `Total for the month${report.two_clocks ? `. ${Format.TWO_CLOCKS}` : ''}`;
    $('kpi-co2').textContent = `${fmt(report.totals.co2_kg, 2)} kg`;
    $('kpi-co2-sub').textContent = `At ${fmt(report.carbon_factor_kg_per_kwh, 2)} kg per kWh for all energy used, before solar`;
    $('kpi-bdt').textContent = `BDT ${fmt(report.totals.bdt, 2)}`;
    $('kpi-bdt-sub').textContent = `${report.price_note ? `At ${report.price_note}, for` : 'For'} all energy used, before solar`;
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
    const report = await Api.get(`api/reports/monthly.php${query}`);
    render(report);
    await loadBudget(report.month);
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
  load($('month').value);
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
  if (budget) $('budget-line').textContent = `BDT ${fmt(budget, 2)} of ${fmt(budget, 0)} used (100%). BDT ${fmt(budget, 2)} left. By the official price steps for homes, with VAT.`;
  nameSavingsLink(me);
  await load(null);
})().catch((error) => showMessage(error.message, true));
