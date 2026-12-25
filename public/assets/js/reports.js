'use strict';

// Savings report (SCRUM-38). Built on GET api/savings.php: { automation_available, latest, runs }.
const $ = (id) => document.getElementById(id);
const ROLE_NAMES = { SUPER_ADMIN: 'Super Admin', ADMIN: 'Admin', USER: 'User' };
let chart = null;
let ruleChart = null;
let canRun = true; // false while automation is unavailable (no new runs possible)
let savings = true; // CR-002: the savings report belongs to the building operator; others get the summaries only
let lastRuns = null; // kept so the charts can be redrawn in the other theme (SCRUM-95)
let lastLatest = null;
let lastRules = []; // every rule, so the split also shows the ones that saved nothing (SCRUM-105)
const NOTHING_YET = 'nothing to act on yet';

// Chart colours come from the theme tokens, so the charts follow light and dark (SCRUM-95).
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

const fmt = (n, digits) => Number(n).toLocaleString('en-US', { minimumFractionDigits: digits, maximumFractionDigits: digits });

let justRan = false; // set by the Run button: the new figures count up once (motion tied to a finished run)

// CALC-13: a comparison counts only the devices its day has readings for.
const count = (n) => Number(n).toLocaleString('en-US');
const coverageText = (name, c) => (c ? `"${name}" has readings for ${count(c.devices)} of the building's ${count(c.total)} devices; only those are counted.` : '');

function renderKpis(run) {
  const put = (id, value, format) => {
    if (justRan && typeof EcoMotion !== 'undefined') EcoMotion.countTo($(id), value, format, 900);
    else $(id).textContent = format(value);
  };
  put('kpi-kwh', run.saved_kwh, (n) => `${fmt(n, 2)} kWh`);
  $('kpi-kwh-sub').textContent = run.baseline_kwh > 0 ? `${fmt((100 * run.saved_kwh) / run.baseline_kwh, 1)}% of ${fmt(run.baseline_kwh, 2)} kWh with the rules off` : '';
  put('kpi-co2', run.co2_saved_kg, (n) => `${fmt(n, 2)} kg`);
  put('kpi-bdt', run.bdt_saved, (n) => `BDT ${fmt(n, 2)}`);
  $('kpi-bdt-sub').textContent = `Latest run${run.price_note ? `, at ${run.price_note}` : ''}`;
  $('held-back').hidden = !(run.held_back?.kwh > 0);
  $('held-back').textContent = Format.heldBack(run.held_back);
}

// A run keeps the price it was counted at, so runs of different prices are marked under the table.
function renderPrices(runs) {
  const latest = runs[0]?.price_note;
  const older = runs.filter((r) => r.price_note !== latest);
  $('price-note').hidden = older.length === 0;
  $('price-note').textContent = older.length === 0 ? '' : `BDT saved cannot be compared between all these runs. ${older.map((r) => `#${r.id}`).join(', ')}: ${[...new Set(older.map((r) => r.price_note))].join('; ')}. The others: ${latest}.`;
}

function renderTable(runs) {
  renderPrices(runs);
  $('rows').replaceChildren(...runs.map((run) => {
    const row = el('tr');
    const td = (className, text, label) => {
      const cell = el('td', className, text);
      if (label) cell.dataset.label = label; // shown first when the table stacks on a phone
      return cell;
    };
    row.append(
      el('td', '', `#${run.id}`),
      td('', run.scenario ? run.scenario.name : '-', 'Scenario'),
      td('', run.created_at ? run.created_at.slice(0, 16) : '-', 'Date'),
      td('num', fmt(run.baseline_kwh, 3), 'Baseline kWh'),
      td('num', fmt(run.automated_kwh, 3), 'Automated kWh'),
      td('num', fmt(run.saved_kwh, 3), 'Saved kWh'),
      td('num', fmt(run.co2_saved_kg, 3), 'CO2 saved kg'),
      td('num', fmt(run.bdt_saved, 2), 'BDT saved'),
    );
    return row;
  }));
}

// SCRUM-78: which rule saved how much in the latest run. A device changed by two rules is
// shown as "Combined effects" rather than guessed, so the rows always add up to the total.
function renderSplit(run) {
  const split = run.by_rule;
  const has = split !== null && split !== undefined && (split.rules.length > 0 || split.combined !== null);
  $('split').hidden = !has;
  $('split-empty').hidden = has;
  if (!has) {
    $('split-empty').textContent = split
      ? 'No rule acted in this run, so there is nothing to split.'
      : 'Split not available for this run. Run a new savings comparison to see it.';
    return;
  }
  const rows = split.rules.map((r) => ({ name: r.name, decisions: String(r.decisions), kwh: r.kwh, kg: r.kg, bdt: r.bdt, held: r.held_back }));
  if (split.combined) {
    rows.push({ name: 'Combined effects', decisions: '-', ...split.combined });
  }
  // A rule that did not act still gets a row and a zero bar, so all of them are on the chart.
  const acted = new Set(split.rules.map((r) => r.rule_id));
  lastRules.filter((rule) => !acted.has(rule.id)).forEach((rule) => {
    rows.push({ name: rule.name, decisions: '0', kwh: 0, kg: 0, bdt: 0, note: rule.enabled ? NOTHING_YET : 'switched off' });
  });
  $('rule-rows').replaceChildren(...rows.map((r) => {
    // A rule that saved nothing stays listed but quiet: muted text and a dash for each zero.
    const idle = r.kwh === 0 && r.kg === 0 && r.bdt === 0;
    const row = el('tr', idle ? 'idle' : '');
    const td = (className, text, label) => {
      const cell = el('td', className, text);
      if (label) cell.dataset.label = label;
      return cell;
    };
    const name = el('td', '', r.name);
    if (r.held) name.append(' ', el('span', 'muted', Format.HELD_BACK));
    if (r.note) name.append(' ', el('span', 'muted', `(${r.note})`));
    const n = (value, digits) => (value === 0 ? '–' : fmt(value, digits));
    row.append(
      name,
      td('num', r.decisions, 'Decisions'),
      td(idle ? 'num zero' : 'num', n(r.kwh, 2), 'Saved kWh'),
      td(idle ? 'num zero' : 'num', n(r.kg, 2), 'CO2 saved kg'),
      td(idle ? 'num zero' : 'num', n(r.bdt, 2), 'BDT saved'),
    );
    return row;
  }));
  $('split-note').textContent = split.combined
    ? 'Combined effects: devices that more than one rule changed. Their saving is not split between the rules.'
    : 'Each device saving belongs to the rule that changed it.';

  // SCRUM-126: the chart shows only the rules that saved something, with short names, as the planner
  // does; with every rule on a 200 px chart the library skipped most labels. All rows stay in the table.
  if (ruleChart) { ruleChart.destroy(); ruleChart = null; }
  const bars = rows.filter((r) => r.kwh !== 0 && !r.held);
  $('rule-chart').closest('.chart-box').hidden = bars.length === 0;
  if (bars.length === 0 || typeof Chart === 'undefined') return;
  const maxChars = window.innerWidth < 600 ? 22 : 40;
  const short = (name) => (name.length > maxChars ? `${name.slice(0, maxChars - 1)}…` : name);
  ruleChart = new Chart($('rule-chart'), {
    type: 'bar',
    data: { labels: bars.map((r) => short(r.name)), datasets: [{ label: 'Saved kWh', data: bars.map((r) => r.kwh), backgroundColor: cssVar('--primary') }] },
    options: {
      indexAxis: 'y',
      responsive: true,
      maintainAspectRatio: false,
      scales: { x: { beginAtZero: true, ...scaleStyle('kWh saved') }, y: { ...scaleStyle(''), title: { display: false }, ticks: { color: cssVar('--text-2'), autoSkip: false } } },
      plugins: { legend: { display: false } },
    },
  });
}

function renderChart(runs) {
  // Oldest on the left. The API gives newest first; this is an ordering of runs, not a time series.
  const ordered = runs.slice(0, 10).reverse();
  const labels = ordered.map((run) => `#${run.id}`);
  const data = {
    labels,
    datasets: [
      { label: 'Baseline kWh', data: ordered.map((r) => r.baseline_kwh), backgroundColor: cssVar('--grid-fill') },
      { label: 'Automated kWh', data: ordered.map((r) => r.automated_kwh), backgroundColor: cssVar('--primary') },
    ],
  };
  if (chart) {
    chart.data = data;
    chart.update();
    return;
  }
  chart = new Chart($('chart'), {
    type: 'bar',
    data,
    options: {
      responsive: true,
      maintainAspectRatio: false,
      scales: {
        x: scaleStyle('Run'),
        y: { beginAtZero: true, ...scaleStyle('kWh') },
      },
      plugins: { legend: { position: 'bottom', labels: { color: cssVar('--text') } } },
    },
  });
}

// The real time, as on the dashboard: when the figures were read, not where the simulated day is.
const clockText = () => new Date().toTimeString().slice(0, 5);

// CR-002: under the three cards, the month so far in the places of a User who has no savings comparison.
function renderOwnMonth(report) {
  const { totals, busiest_day: day } = report;
  $('own-kwh').textContent = `${fmt(totals.kwh, 2)} kWh`;
  $('own-day').textContent = day ? `Most on ${Number(day.date.slice(8))} ${monthWords(report.month).split(' ')[0]}: ${fmt(day.kwh, 2)} kWh` : 'No busy day yet';
  $('own-bdt').textContent = `BDT ${fmt(totals.bdt, 2)}`;
  $('own-price').textContent = 'For all energy used, before solar';
  $('own-co2').textContent = `${fmt(totals.co2_kg, 2)} kg`;
  $('own-factor').textContent = `At ${fmt(report.carbon_factor_kg_per_kwh, 2)} kg per kWh`;
  const top = report.by_device.filter((d) => d.kwh > 0).sort((a, b) => b.kwh - a.kwh).slice(0, 5);
  $('own-devices').replaceChildren(...top.map((d) => {
    const row = document.createElement('li');
    const name = Object.assign(document.createElement('span'), { textContent: d.name });
    const bar = Object.assign(document.createElement('i'), { ariaHidden: 'true' });
    bar.style.setProperty('--part', d.kwh / top[0].kwh);
    row.append(name, bar, Object.assign(document.createElement('b'), { textContent: `${fmt(d.kwh, 2)} kWh` }));
    return row;
  }));
  $('own-devices').hidden = top.length === 0;
  $('own-none').hidden = top.length > 0;
  $('own-month').hidden = false;
}

async function refresh() {
  if (!savings) {
    renderOwnMonth(await Api.get('api/reports/monthly.php'));
    $('updated').textContent = `Updated at ${clockText()}`;
    return;
  }
  const [data, rules] = await Promise.all([
    Api.get('api/savings.php'),
    Api.get('api/rules.php').catch(() => []), // the split still shows without them
  ]);
  lastRules = Array.isArray(rules) ? rules : [];
  const note = $('note');
  note.hidden = data.automation_available;
  canRun = data.automation_available;
  $('run-savings').disabled = !canRun;
  if (!data.automation_available) {
    note.textContent = 'Automation is not available right now, so new savings runs cannot be made. Earlier runs are shown below.';
  }
  $('day-coverage').textContent = data.day ? coverageText(data.day.name, data.day.coverage) : '';
  const hasRuns = data.runs.length > 0;
  $('empty').hidden = hasRuns;
  $('content').hidden = !hasRuns;
  $('csv-row').hidden = !hasRuns;
  if (hasRuns) {
    lastRuns = data.runs;
    lastLatest = data.latest;
    renderKpis(data.latest);
    $('run-coverage').textContent = data.latest.scenario ? coverageText(data.latest.scenario.name, data.latest.coverage) : '';
    renderSplit(data.latest);
    renderChart(data.runs);
    renderTable(data.runs);
  }
  $('updated').textContent = `Updated at ${clockText()}`;
}

// Redraw the charts with the other theme's colours (theme.js dispatches 'themechange').
document.addEventListener('themechange', () => {
  if (chart) { chart.destroy(); chart = null; }
  if (ruleChart) { ruleChart.destroy(); ruleChart = null; }
  if (lastRuns) renderChart(lastRuns);
  if (lastLatest) renderSplit(lastLatest);
});

$('refresh').addEventListener('click', () => refresh().catch((error) => showMessage(error.message, true)));

// The building operator only (the API answers 403 to anyone else). 409 while the simulation plays.
$('run-savings').addEventListener('click', async () => {
  const button = $('run-savings');
  button.disabled = true;
  button.textContent = 'Running...';
  button.classList.add('running'); // a fill creeps across the button while the replay runs
  try {
    const run = await Api.post('api/savings/run.php', {});
    justRan = true;
    await refresh();
    justRan = false;
    showMessage(`Saved ${fmt(run.saved_kwh, 2)} kWh in this run.`, false);
  } catch (error) {
    showMessage(error.message, true);
  } finally {
    justRan = false;
    button.classList.remove('running');
    button.disabled = !canRun;
    button.textContent = 'Run savings comparison';
  }
});

$('csv').addEventListener('click', () => {
  const split = lastLatest.by_rule;
  const rules = split ? [...split.rules, ...(split.combined ? [{ name: 'Combined effects', ...split.combined }] : [])] : [];
  downloadCsv(`ecosync-savings-run-${lastLatest.id}.csv`, [
    ['EcoSync savings report', `Run ${lastLatest.id}`],
    [],
    ['Rule (latest run)', 'Saved kWh', 'CO2 saved (kg)', 'BDT saved'],
    ...rules.map((r) => [r.held_back ? `${r.name} ${Format.HELD_BACK}` : r.name, r.kwh, r.kg, r.bdt]),
    [],
    ['Run', 'Day', 'Date', 'Baseline kWh', 'Automated kWh', 'Saved kWh', 'CO2 saved (kg)', 'BDT saved', 'Price', 'Charge held back kWh'],
    ...lastRuns.map((r) => [r.id, r.scenario ? r.scenario.name : '', r.created_at ? r.created_at.slice(0, 16) : '', r.baseline_kwh, r.automated_kwh, r.saved_kwh, r.co2_saved_kg, r.bdt_saved, r.price_note ?? '', r.held_back?.kwh ?? 0]),
  ]);
});

$('logout').addEventListener('click', async () => {
  try {
    await Api.post('api/auth/logout.php');
    window.location.assign('login.html');
  } catch (error) {
    showMessage(error.message, true);
  }
});

const nameHere = () => { $('here').textContent = document.documentElement.hasAttribute('data-own-reports') ? 'All reports' : 'Savings'; };
nameHere();

(async () => {
  const me = await Api.me();
  $('who').textContent = me.full_name;
  $('role').textContent = ROLE_NAMES[me.role];
  $('users-link').hidden = me.role !== 'SUPER_ADMIN';
  $('run-row').hidden = me.operator !== true; // CR-002: the savings run is the building operator's
  savings = me.operator !== false;
  nameSavingsLink(me); // everyone but the UIU building's operator sees the list of reports instead of the comparison
  nameHere();
  await refresh();
  // The dashboard links to #by-rule, which is hidden until the figures are in.
  if (window.location.hash === '#by-rule' && !$('content').hidden) $('by-rule').scrollIntoView();
})().catch((error) => showMessage(error.message, true));
