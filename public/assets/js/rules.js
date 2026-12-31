'use strict';

// Rules page (FR-11). The UIU building's account changes its rules here; everybody else gets their own places' (own-rules.js).
// The server checks the role again on every write.
// SCRUM-79: every rule reads as one sentence ("When ... for at least ... then ..."), in the list
// and while it is being built, so nobody needs to know the condition and action codes.
const $ = (id) => document.getElementById(id);
const ROLE_NAMES = { SUPER_ADMIN: 'Super Admin', ADMIN: 'Admin', USER: 'User' };
// CONDITIONS and ACTIONS (the rule words) come from rule-words.js, shared with the Planner (SCRUM-84).
let me = null;
let rules = [];
let editingId = null;

const isSuperAdmin = () => me.role === 'SUPER_ADMIN';
// CR-002: the building operator (the owner of the UIU Space) changes rules; other Users read them.
const isOperator = () => me.operator === true;
// The online demo says nothing about an operator: its visitors read the UIU building's rules.
const hasOwnRules = () => me.operator === false;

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

function button(label, className, ariaLabel, onClick) {
  const b = el('button', className, label);
  b.type = 'button';
  b.setAttribute('aria-label', ariaLabel);
  b.addEventListener('click', onClick);
  return b;
}

const words = (labels, key) => labels[key] ?? 'an unknown setting (contact the developers)';
const graceText = (minutes) => (minutes > 0 ? `${minutes} ${minutes === 1 ? 'minute' : 'minutes'}` : '');

// The rule as one sentence, with its three parts marked so they stand out. Built with nodes, never HTML.
function sentence(rule) {
  const p = el('p', 'rule-sentence');
  // The comma or full stop after a term goes inside its highlight, so no gap opens before it (SCRUM-105).
  const term = (text, mark) => el('span', 'term', `${text}${mark}`);
  const grace = rule.grace_minutes > 0;
  p.append(el('strong', null, 'When '), term(words(CONDITIONS, rule.condition_key), grace ? '' : ','));
  if (grace) {
    p.append(' for at least ', term(graceText(rule.grace_minutes), ','));
  }
  p.append(' ', el('strong', null, 'then '), term(words(ACTIONS, rule.action_key), '.'));
  return p;
}

// Plain-text version for the live preview under the form.
function preview() {
  const grace = Number($('rule-grace').value);
  const lasting = Number.isInteger(grace) && grace > 0 ? ` for at least ${graceText(grace)}` : '';
  $('rule-preview').textContent = `This rule will ${words(ACTIONS, $('rule-action').value)} `
    + `whenever ${words(CONDITIONS, $('rule-condition').value)}${lasting}.`;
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
  const canWrite = isOperator();
  $('rule-add').hidden = !canWrite;
  $('rule-how').hidden = !canWrite;
  $('rules-read-only').hidden = canWrite; // SCRUM-129: say why an Admin/Operator sees no Add or Edit
  $('rule-rows').replaceChildren(...rules.map((rule) => {
    const li = el('li', `rule-card${rule.enabled ? '' : ' off'}`);
    li.id = `rule-${rule.id}`;
    li.tabIndex = -1; // focus target after saving
    const head = el('div', 'rule-head');
    const order = el('span', 'rule-priority', String(rule.priority)); // the priority, once (D-35)
    order.prepend(el('span', 'sr-only', 'Priority '));
    order.title = `Priority ${rule.priority}`;
    head.append(order, el('h3', 'rule-name', rule.name));
    if (canWrite) {
      // On/off is a switch on the card (the same control as a device); Edit is a quiet text button.
      head.append(ruleSwitch(rule, li));
    } else {
      head.append(el('span', `badge ${rule.enabled ? 'active' : ''}`, rule.enabled ? 'On' : 'Off'));
    }
    li.append(head, sentence(rule));
    if (canWrite) {
      const actions = el('div', 'row-actions');
      actions.append(button('Edit', 'link-like', `Edit ${rule.name}`, () => openForm(rule)));
      li.append(actions);
    }
    return li;
  }));
}

// The switch updates the card in place (no redraw), so focus stays on it and the card dims smoothly.
function ruleSwitch(rule, card) {
  const label = el('label', 'switch rule-wire');
  const input = el('input');
  input.type = 'checkbox';
  input.setAttribute('role', 'switch');
  input.checked = rule.enabled;
  input.setAttribute('aria-label', `${rule.name} on`);
  input.addEventListener('change', async () => {
    const enabled = input.checked;
    input.disabled = true;
    const ok = await run(input, async () => {
      await Api.patch(`api/rules.php?id=${rule.id}`, { enabled });
    }, `${rule.name} is now ${enabled ? 'on' : 'off. Devices it switched off stay off until you switch them on'}.`);
    input.disabled = false;
    if (ok) {
      rule.enabled = enabled;
      card.classList.toggle('off', !enabled);
    } else {
      input.checked = !enabled;
    }
  });
  label.append(input, el('span', 'slider'), DeviceArt.wire(78));
  return label;
}

function openForm(rule) {
  editingId = rule ? rule.id : null;
  $('rule-form-title').textContent = rule ? `Edit ${rule.name}` : 'Add rule';
  $('rule-name').value = rule?.name ?? '';
  $('rule-condition').value = rule?.condition_key ?? Object.keys(CONDITIONS)[0];
  $('rule-action').value = rule?.action_key ?? Object.keys(ACTIONS)[0];
  $('rule-priority').value = rule?.priority ?? 50; // the middle, so a new rule can be saved without knowing the order
  $('rule-grace').value = rule?.grace_minutes ?? 0;
  $('rule-enabled').checked = rule ? rule.enabled : true;
  $('rule-form').hidden = false;
  preview();
  $('rule-condition').focus();
}

$('rule-add').addEventListener('click', () => openForm(null));
$('rule-cancel').addEventListener('click', () => {
  $('rule-form').hidden = true;
  // SCRUM-81: back to the Add rule button (or the rule being edited), not the top of the page.
  ((editingId ? $(`rule-${editingId}`) : null) ?? $('rule-add')).focus();
});
['rule-condition', 'rule-action', 'rule-grace'].forEach((id) => $(id).addEventListener('input', preview));

$('rule-form').addEventListener('submit', async (event) => {
  event.preventDefault();
  const priority = Number($('rule-priority').value);
  const grace = Number($('rule-grace').value);
  const name = $('rule-name').value.trim();
  if (name === '') return Fields.fail($('rule-name'), 'Enter a name for the rule.');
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
  let savedRule = null;
  const saved = await run($('rule-save'), async () => {
    savedRule = await (editingId === null
      ? Api.post('api/rules.php', body)
      : Api.put(`api/rules.php?id=${editingId}`, body));
  }, `${name} was saved.`);
  if (saved) {
    $('rule-form').hidden = true;
    await load();
    const id = savedRule?.id ?? editingId;
    (id ? $(`rule-${id}`) : null)?.focus(); // keyboard users land on the rule they just saved
  }
});

$('refresh').addEventListener('click', () => (hasOwnRules() ? OwnRules.load() : load()).catch((error) => showMessage(error.message, true)));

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
  if (hasOwnRules()) {
    $('uiu-rules').hidden = true;
    await OwnRules.start();
    return;
  }
  fillSelect($('rule-condition'), CONDITIONS);
  fillSelect($('rule-action'), Object.fromEntries(Object.entries(ACTIONS).filter(([key]) => key !== 'TURN_OFF' && key !== 'TURN_ON'))); // own places only
  await load();
})().catch((error) => showMessage(error.message, true));
