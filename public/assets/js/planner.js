'use strict';

// What-if planner (SCRUM-84): tick rules, pick a kind of day, compare. Built on
// POST api/savings/whatif.php (SCRUM-83), which replays the day and changes nothing.
// "Turn these rules on" is for the Super Admin; the server checks the role again.
const $ = (id) => document.getElementById(id);
const ROLE_NAMES = { SUPER_ADMIN: 'Super Admin', ADMIN: 'Admin', USER: 'User' };
const fmt = (n, digits) => Number(n).toLocaleString('en-US', { minimumFractionDigits: digits, maximumFractionDigits: digits });

let me = null;
let rules = [];
let scenarios = [];
let ruleChart = null;
let lastResult = null; // { answer, ids, scenario } of the shown comparison
const currentRuns = new Map(); // scenario file -> what-if of the rules that are on now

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

function cssVar(name) {
  return getComputedStyle(document.documentElement).getPropertyValue(name).trim();
}

const ticked = () => [...document.querySelectorAll('#rule-list input:checked')].map((box) => Number(box.value)).sort((a, b) => a - b);
const enabledIds = () => rules.filter((r) => r.enabled).map((r) => r.id).sort((a, b) => a - b);
const sameSet = (a, b) => a.length === b.length && a.every((id, i) => id === b[i]);

function renderRules() {
  $('rule-list').replaceChildren(...rules.map((rule) => {
    const label = el('label', 'check rule-check');
    const box = el('input');
    box.type = 'checkbox';
    box.value = String(rule.id);
    box.checked = rule.enabled;
    const text = el('span', 'rule-check-text');
    text.append(el('strong', null, rule.name), el('span', 'muted', ` ${ruleSentenceText(rule)}${rule.enabled ? '' : ' (off now)'}`));
    label.append(box, text);
    return label;
  }));
}

function renderScenarios() {
  const keep = $('scenario').value;
  $('scenario').replaceChildren(...scenarios.map((s) => {
    const option = el('option', null, s.name);
    option.value = s.file;
    return option;
  }));
  if (scenarios.some((s) => s.file === keep)) $('scenario').value = keep;
  renderCoverage();
}

// CALC-13: a comparison counts only the devices the chosen day has readings for.
const count = (n) => Number(n).toLocaleString('en-US');
function renderCoverage() {
  const day = scenarios.find((s) => s.file === $('scenario').value);
  $('coverage').hidden = !day || !day.coverage;
  if (day && day.coverage) {
    $('coverage').textContent = `This day has readings for ${count(day.coverage.devices)} of the building's ${count(day.coverage.total)} devices. Only those are counted.`;
  }
}

function setBusy(busy) {
  $('compare').disabled = busy;
  $('apply').disabled = busy;
  $('wait').hidden = !busy;
}

function renderSplit(split) {
  const rows = split.rules.map((r) => ({ name: r.name, decisions: String(r.decisions), kwh: r.kwh, kg: r.kg, bdt: r.bdt, held: r.held_back }));
  if (split.combined) rows.push({ name: 'Combined effects', decisions: '-', ...split.combined });
  $('rule-rows').replaceChildren(...rows.map((r) => {
    const row = el('tr');
    const td = (className, text, label) => {
      const cell = el('td', className, text);
      if (label) cell.dataset.label = label;
      return cell;
    };
    row.append(el('td', '', r.held ? `${r.name} ${Format.HELD_BACK}` : r.name), td('num', r.decisions, 'Decisions'), td('num', fmt(r.kwh, 3), 'Saved kWh'),
      td('num', fmt(r.kg, 3), 'CO2 saved kg'), td('num', fmt(r.bdt, 2), 'BDT saved'));
    return row;
  }));
  $('split-note').textContent = rows.length === 0
    ? 'None of the ticked rules acted on this day.'
    : 'A rule that gives comfort back (one that switches on, restarts or restores) shows 0: what it gives back is counted in the saving rule it undoes.';
  if (ruleChart) { ruleChart.destroy(); ruleChart = null; }
  // The chart shows the rules that saved something; the 0 kWh comfort rules are in the table.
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
      scales: { x: { beginAtZero: true, title: { display: true, text: 'kWh saved', color: cssVar('--text-2') }, ticks: { color: cssVar('--text-2') }, grid: { color: cssVar('--border') } },
        y: { ticks: { color: cssVar('--text-2') }, grid: { color: cssVar('--border') } } },
      plugins: { legend: { display: false } },
    },
  });
}

function renderVs(answer, current) {
  if (current === null) {
    $('vs').textContent = 'These are the rules that are on now.';
    return;
  }
  const diff = answer.saved_kwh - current.saved_kwh;
  const sign = diff > 0 ? '+' : (diff < 0 ? '−' : '±');
  $('vs').textContent = `Compared with the rules that are on now: ${sign}${fmt(Math.abs(diff), 2)} kWh (${fmt(current.saved_kwh, 2)} kWh with those).`;
}

function render(answer, ids, scenarioFile, current) {
  lastResult = { answer, ids, scenario: scenarioFile };
  $('result').hidden = false;
  $('result-detail').hidden = false;
  $('result-what').textContent = `${ids.length} ${ids.length === 1 ? 'rule' : 'rules'} on "${answer.scenario.name}": `
    + `${fmt(answer.baseline_kwh, 2)} kWh with automation off, ${fmt(answer.automated_kwh, 2)} kWh with these rules.`
    + (answer.coverage ? ` Counted: ${count(answer.coverage.devices)} of ${count(answer.coverage.total)} devices, the ones this day has readings for.` : '');
  $('kpi-kwh').textContent = `${fmt(answer.saved_kwh, 2)} kWh`;
  $('kpi-kwh-sub').textContent = answer.baseline_kwh > 0 ? `${fmt((100 * answer.saved_kwh) / answer.baseline_kwh, 1)}% of the day` : '';
  $('kpi-co2').textContent = `${fmt(answer.kg, 2)} kg`;
  $('kpi-bdt').textContent = `BDT ${fmt(answer.bdt, 2)}`;
  $('kpi-bdt-sub').textContent = answer.price_note ? `At ${answer.price_note}` : 'On that day';
  $('held-back').hidden = !(answer.held_back?.kwh > 0);
  $('held-back').textContent = Format.heldBack(answer.held_back);
  renderVs(answer, current);
  renderSplit(answer.by_rule);
  $('apply-row').hidden = me.operator !== true || sameSet(ids, enabledIds()); // CR-002: the building operator changes rules
}

async function compare() {
  const ids = ticked();
  const scenarioFile = $('scenario').value;
  showMessage('', false);
  setBusy(true);
  try {
    const answer = await Api.post('api/savings/whatif.php', { rule_ids: ids, scenario: scenarioFile });
    let current = null;
    if (!sameSet(ids, enabledIds())) {
      if (!currentRuns.has(scenarioFile)) {
        currentRuns.set(scenarioFile, await Api.post('api/savings/whatif.php', { rule_ids: enabledIds(), scenario: scenarioFile }));
      }
      current = currentRuns.get(scenarioFile);
    }
    render(answer, ids, scenarioFile, current);
    // The result is beside the choices, or right under the button on a phone: the page moves only as far as it takes to show it.
    $('result-title').focus({ preventScroll: true });
    $('result-figures').scrollIntoView({ block: 'nearest' });
  } catch (error) {
    showMessage(error.message, true);
  } finally {
    setBusy(false);
  }
}

async function apply() {
  if (!lastResult) return;
  const want = new Set(lastResult.ids);
  const changes = rules.filter((r) => r.enabled !== want.has(r.id));
  if (changes.length === 0) {
    showMessage('These rules are already the ones that are on.', false);
    return;
  }
  const list = changes.map((r) => `${want.has(r.id) ? 'Turn on' : 'Turn off'}: ${r.name}`).join('\n');
  if (!window.confirm(`Change ${changes.length} ${changes.length === 1 ? 'rule' : 'rules'}?\n\n${list}`)) return;
  setBusy(true);
  try {
    for (const rule of changes) {
      await Api.patch(`api/rules.php?id=${rule.id}`, { enabled: want.has(rule.id) });
    }
    currentRuns.clear();
    await load();
    $('apply-row').hidden = true;
    $('vs').textContent = 'These are now the rules that are on.';
    showMessage(`Done: ${changes.length} ${changes.length === 1 ? 'rule' : 'rules'} changed. The Rules page shows them.`, false);
  } catch (error) {
    showMessage(error.message, true);
    await load().catch(() => {});
  } finally {
    setBusy(false);
  }
}

async function load() {
  [rules, scenarios] = await Promise.all([Api.get('api/rules.php'), Api.get('api/scenarios.php')]);
  rules.sort((a, b) => a.priority - b.priority || a.id - b.id);
  const keep = new Set(ticked());
  renderRules();
  if (keep.size > 0) document.querySelectorAll('#rule-list input').forEach((box) => { box.checked = keep.has(Number(box.value)); });
  renderScenarios();
}

$('planner').addEventListener('submit', (event) => {
  event.preventDefault();
  compare();
});
$('tick-all').addEventListener('click', () => document.querySelectorAll('#rule-list input').forEach((box) => { box.checked = true; }));
$('tick-current').addEventListener('click', () => {
  const on = new Set(enabledIds());
  document.querySelectorAll('#rule-list input').forEach((box) => { box.checked = on.has(Number(box.value)); });
});
$('scenario').addEventListener('change', renderCoverage);
$('apply').addEventListener('click', apply);
$('refresh').addEventListener('click', () => { currentRuns.clear(); load().catch((error) => showMessage(error.message, true)); });
$('logout').addEventListener('click', async () => {
  try {
    await Api.post('api/auth/logout.php');
    window.location.assign('login.html');
  } catch (error) {
    showMessage(error.message, true);
  }
});
// Redraw the chart in the other theme's colours (theme.js dispatches 'themechange').
document.addEventListener('themechange', () => {
  if (lastResult) renderSplit(lastResult.answer.by_rule);
});

(async () => {
  me = await Api.me();
  $('who').textContent = me.full_name;
  $('role').textContent = ROLE_NAMES[me.role];
  $('users-link').hidden = me.role !== 'SUPER_ADMIN';
  if (me.operator === false) {
    // CR-002: the what-if replays the UIU building's scenario day, so it is the building operator's. No form that cannot work.
    $('planner').hidden = true;
    $('refresh').hidden = true;
    showMessage('Only the UIU building\'s account can compare rules here: the planner replays that building\'s day. Your own energy is under Reports.', false);
    return;
  }
  await load();
})().catch((error) => showMessage(error.message, true));
