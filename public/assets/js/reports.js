'use strict';

// Savings report (SCRUM-38). Built on GET api/savings.php: { automation_available, latest, runs }.
const $ = (id) => document.getElementById(id);
const ROLE_NAMES = { SUPER_ADMIN: 'Super Admin', ADMIN: 'Admin/Operator' };
let chart = null;
let ruleChart = null;
let canRun = true; // false while automation is unavailable (no new runs possible)
let lastRuns = null; // kept so the charts can be redrawn in the other theme (SCRUM-95)
let lastLatest = null;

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

function renderKpis(run) {
  $('kpi-kwh').textContent = `${fmt(run.saved_kwh, 2)} kWh`;
  $('kpi-kwh-sub').textContent = `${fmt(run.baseline_kwh, 2)} baseline, ${fmt(run.automated_kwh, 2)} automated`;
  $('kpi-co2').textContent = `${fmt(run.co2_saved_kg, 2)} kg`;
  $('kpi-bdt').textContent = `BDT ${fmt(run.bdt_saved, 2)}`;
}

function renderTable(runs) {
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
  const rows = split.rules.map((r) => ({ name: r.name, decisions: String(r.decisions), kwh: r.kwh, kg: r.kg, bdt: r.bdt }));
  if (split.combined) {
    rows.push({ name: 'Combined effects', decisions: '-', ...split.combined });
  }
  $('rule-rows').replaceChildren(...rows.map((r) => {
    const row = el('tr');
    const td = (className, text, label) => {
      const cell = el('td', className, text);
      if (label) cell.dataset.label = label;
      return cell;
    };
    row.append(
      el('td', '', r.name),
      td('num', r.decisions, 'Decisions'),
      td('num', fmt(r.kwh, 3), 'Saved kWh'),
      td('num', fmt(r.kg, 3), 'CO2 saved kg'),
      td('num', fmt(r.bdt, 2), 'BDT saved'),
    );
    return row;
  }));
  $('split-note').textContent = split.combined
    ? 'Combined effects: devices that more than one rule changed. Their saving is not split between the rules.'
    : 'Each device saving belongs to the one rule that changed it.';

  const data = {
    labels: rows.map((r) => r.name),
    datasets: [{ label: 'Saved kWh', data: rows.map((r) => r.kwh), backgroundColor: cssVar('--primary') }],
  };
  if (ruleChart) {
    ruleChart.data = data;
    ruleChart.update();
    return;
  }
  ruleChart = new Chart($('rule-chart'), {
    type: 'bar',
    data,
    options: {
      indexAxis: 'y',
      responsive: true,
      maintainAspectRatio: false,
      scales: { x: { beginAtZero: true, ...scaleStyle('kWh saved') } },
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

async function refresh() {
  const data = await Api.get('api/savings.php');
  const note = $('note');
  note.hidden = data.automation_available;
  canRun = data.automation_available;
  $('run-savings').disabled = !canRun;
  if (!data.automation_available) {
    note.textContent = 'Automation is not available right now, so new savings runs cannot be made. Earlier runs are shown below.';
  }
  const hasRuns = data.runs.length > 0;
  $('empty').hidden = hasRuns;
  $('content').hidden = !hasRuns;
  if (hasRuns) {
    lastRuns = data.runs;
    lastLatest = data.latest;
    renderKpis(data.latest);
    renderSplit(data.latest);
    renderChart(data.runs);
    renderTable(data.runs);
  }
  $('updated').textContent = `Updated at ${new Date().toTimeString().slice(0, 5)}`;
}

// Redraw the charts with the other theme's colours (theme.js dispatches 'themechange').
document.addEventListener('themechange', () => {
  if (chart) { chart.destroy(); chart = null; }
  if (ruleChart) { ruleChart.destroy(); ruleChart = null; }
  if (lastRuns) renderChart(lastRuns);
  if (lastLatest) renderSplit(lastLatest);
});

$('refresh').addEventListener('click', () => refresh().catch((error) => showMessage(error.message, true)));

// Super Admin only (the API answers 403 to anyone else). 409 while the simulation plays.
$('run-savings').addEventListener('click', async () => {
  const button = $('run-savings');
  button.disabled = true;
  button.textContent = 'Running...';
  try {
    const run = await Api.post('api/savings/run.php', {});
    await refresh();
    showMessage(`Saved ${fmt(run.saved_kwh, 2)} kWh in this run.`, false);
  } catch (error) {
    showMessage(error.message, true);
  } finally {
    button.disabled = !canRun;
    button.textContent = 'Run savings comparison';
  }
});

$('logout').addEventListener('click', async () => {
  try {
    await Api.post('api/auth/logout.php');
    window.location.assign('login.html');
  } catch (error) {
    showMessage(error.message, true);
  }
});

(async () => {
  const me = await Api.me();
  $('who').textContent = me.full_name;
  $('role').textContent = ROLE_NAMES[me.role];
  $('users-link').hidden = me.role !== 'SUPER_ADMIN';
  $('run-row').hidden = me.role !== 'SUPER_ADMIN';
  await refresh();
})().catch((error) => showMessage(error.message, true));
