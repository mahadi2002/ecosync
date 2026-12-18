'use strict';

// Rules page (FR-11). Super Admin can create, edit, enable/disable; Admin/Operator reads only.
// The server checks the role again on every write.
const $ = (id) => document.getElementById(id);
const ROLE_NAMES = { SUPER_ADMIN: 'Super Admin', ADMIN: 'Admin/Operator' };
const CONDITIONS = {
  CARBON_HIGH: 'carbon intensity is high',
  ZONE_EMPTY: 'a zone is empty',
  SOLAR_HIGH: 'solar output is high',
};
const ACTIONS = {
  PAUSE_EV_CHARGERS: 'pause the EV chargers',
  RAISE_AC_SETPOINT_2C: 'raise the AC setpoint by 2 C',
  LIGHTS_OFF: 'switch the lights off',
  START_DEFERRED_LOADS: 'start the delayed heavy loads',
};

let me = null;
let rules = [];
let editingId = null;

const isSuperAdmin = () => me.role === 'SUPER_ADMIN';

function showMessage(text, isError) {
  $('message').textContent = text;
  $('message').classList.toggle('error', isError);
  $('message').hidden = text === '';
}

function el(tag, className, text) {
  const node = document.createElement(tag);
  if (className) node.className = className;
  if (text !== undefined && text !== null) node.textContent = text; // never innerHTML
  return node;
}

// label: shown before the value when the table stacks into cards on a phone (app.css .stack).
function cell(content, label) {
  const td = el('td');
  if (label) td.dataset.label = label;
  if (content instanceof Node) td.append(content);
  else td.textContent = content ?? '';
  return td;
}

function button(label, className, ariaLabel, onClick) {
  const b = el('button', className, label);
  b.type = 'button';
  b.setAttribute('aria-label', ariaLabel);
  b.addEventListener('click', onClick);
  return b;
}

function describe(rule) {
  const when = CONDITIONS[rule.condition_key] ?? rule.condition_key;
  const then = ACTIONS[rule.action_key] ?? rule.action_key;
  const grace = rule.grace_minutes > 0 ? ` for ${rule.grace_minutes} minutes` : '';
  return `When ${when}${grace}, ${then}.`;
}

function fillSelect(select, labels) {
  select.replaceChildren(...Object.entries(labels).map(([value, label]) => {
    const option = el('option', null, label);
    option.value = value;
    return option;
  }));
}

async function run(trigger, action, successText) {
  trigger.disabled = true;
  try {
    await action();
    showMessage(successText, false);
    return true;
  } catch (error) {
    showMessage(error.message, true);
    return false;
  } finally {
    trigger.disabled = false;
  }
}

async function load() {
  rules = await Api.get('api/rules.php');
  render();
}

function render() {
  const canWrite = isSuperAdmin();
  $('actions-head').hidden = !canWrite;
  $('rule-add').hidden = !canWrite;
  $('rule-rows').replaceChildren(...rules.map((rule) => {
    const tr = el('tr');
    tr.append(cell(String(rule.priority), 'Priority'), cell(el('strong', null, rule.name)), cell(describe(rule)),
      cell(rule.grace_minutes === 0 ? 'None' : `${rule.grace_minutes} min`, 'Grace'));
    tr.append(cell(el('span', `badge ${rule.enabled ? 'active' : ''}`, rule.enabled ? 'Enabled' : 'Disabled')));
    if (canWrite) {
      const actions = el('div', 'row-actions');
      actions.append(button('Edit', 'secondary', `Edit ${rule.name}`, () => openForm(rule)));
      const toggle = button(rule.enabled ? 'Disable' : 'Enable', 'secondary',
        `${rule.enabled ? 'Disable' : 'Enable'} ${rule.name}`, () => {
          run(toggle, async () => {
            await Api.patch(`api/rules.php?id=${rule.id}`, { enabled: !rule.enabled });
            await load();
          }, `${rule.name} is now ${rule.enabled ? 'disabled' : 'enabled'}.`);
        });
      actions.append(toggle);
      tr.append(cell(actions));
    }
    return tr;
  }));
}

function openForm(rule) {
  editingId = rule ? rule.id : null;
  $('rule-form-title').textContent = rule ? `Edit ${rule.name}` : 'Add rule';
  $('rule-name').value = rule?.name ?? '';
  $('rule-condition').value = rule?.condition_key ?? Object.keys(CONDITIONS)[0];
  $('rule-action').value = rule?.action_key ?? Object.keys(ACTIONS)[0];
  $('rule-priority').value = rule?.priority ?? '';
  $('rule-grace').value = rule?.grace_minutes ?? 0;
  $('rule-enabled').checked = rule ? rule.enabled : true;
  $('rule-form').hidden = false;
  $('rule-name').focus();
}

$('rule-add').addEventListener('click', () => openForm(null));
$('rule-cancel').addEventListener('click', () => { $('rule-form').hidden = true; });

$('rule-form').addEventListener('submit', async (event) => {
  event.preventDefault();
  const priority = Number($('rule-priority').value);
  const grace = Number($('rule-grace').value);
  const name = $('rule-name').value.trim();
  if (name === '') return showMessage('Rule name is required.', true);
  if (!Number.isInteger(priority) || $('rule-priority').value === '' || priority < 1 || priority > 100) {
    return showMessage('Priority must be a whole number from 1 to 100.', true);
  }
  if (!Number.isInteger(grace) || $('rule-grace').value === '' || grace < 0 || grace > 1440) {
    return showMessage('Grace minutes must be a whole number from 0 to 1440.', true);
  }
  const body = {
    name,
    condition_key: $('rule-condition').value,
    action_key: $('rule-action').value,
    priority,
    grace_minutes: grace,
    enabled: $('rule-enabled').checked,
  };
  const saved = await run($('rule-save'), () => (editingId === null
    ? Api.post('api/rules.php', body)
    : Api.put(`api/rules.php?id=${editingId}`, body)), `${name} was saved.`);
  if (saved) {
    $('rule-form').hidden = true;
    await load();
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
  me = await Api.me();
  $('who').textContent = me.full_name;
  $('role').textContent = ROLE_NAMES[me.role];
  $('users-link').hidden = !isSuperAdmin();
  fillSelect($('rule-condition'), CONDITIONS);
  fillSelect($('rule-action'), ACTIONS);
  await load();
})().catch((error) => showMessage(error.message, true));
