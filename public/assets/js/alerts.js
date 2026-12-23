'use strict';

// Alerts page (FR-14): list, filter all/unread, mark one or all read.
const $ = (id) => document.getElementById(id);
const ROLE_NAMES = { SUPER_ADMIN: 'Super Admin', ADMIN: 'Admin', USER: 'User' };
const SEVERITY_NAMES = { INFO: 'Info', WARNING: 'Warning', CRITICAL: 'Critical' };
// SCRUM-91: an alert that compares a device with its own normal use gets its own label
const TYPE_LABELS = { ANOMALY: '\u26A0 Unusual use' };

let filter = 'all';
let alerts = [];

function showMessage(text, isError) {
  $('message').textContent = text;
  $('message').classList.toggle('error', isError);
  $('message').hidden = text === '';
}

function el(tag, className, text) {
  const node = document.createElement(tag);
  if (className) node.className = className;
  if (text !== undefined) node.textContent = text; // never innerHTML: messages contain device names
  return node;
}

// SCRUM-122: what happened to an after-hours alert. The buttons to answer one are on the banner.
function answerText(alert) {
  const hhmm = (t) => (t ? t.slice(11, 16) : '');
  const by = alert.answered_by ? ` by ${alert.answered_by}` : '';
  switch (alert.action_status) {
    case 'PENDING':
      return alert.deadline
        ? `Waiting for an answer: it switches off at ${hhmm(alert.deadline)} unless someone keeps it on.`
        : 'Waiting for an answer: Keep on or Turn off on the banner above.';
    case 'KEPT_ON': return `Kept on until ${alert.keep_until ? alert.keep_until.slice(0, 16) : 'later'}${by}.`;
    case 'TURNED_OFF': return `Turned off${by}.`;
    case 'AUTO_OFF': return 'Switched off: nobody answered in time.';
    case 'RESOLVED': return 'No longer needed: switched off or back in working hours.';
    default: return '';
  }
}

// Ids already drawn once: a row that arrives later (a real new alert) slides in; a redraw (filter,
// mark read) or the first load animates nothing.
let drawnIds = null;

function row(alert) {
  const fresh = drawnIds !== null && !drawnIds.has(alert.id);
  const li = el('li', `alert-row${alert.is_read ? ' read' : ''}${fresh ? ' is-new' : ''}`);
  const badge = el('span', `badge sev-${alert.severity.toLowerCase()}`, (SEVERITY_NAMES[alert.severity] || alert.severity).toUpperCase());
  const body = el('div', 'alert-body');
  const message = el('p', 'alert-message');
  // The kind of alert ("Unusual use") sits on the message's line, not on a line of its own.
  if (TYPE_LABELS[alert.type]) message.append(el('span', 'badge type-label', TYPE_LABELS[alert.type]), ' ');
  message.append(alert.message);
  body.append(message);
  const answer = answerText(alert);
  if (answer) body.append(el('p', 'alert-answer', answer));
  const meta = [];
  if (alert.device_name) meta.push(`Device: ${alert.device_name}`);
  if (alert.sim_time) meta.push(`Sim time ${alert.sim_time.slice(0, 16)}`);
  if (!alert.is_read) meta.push('Unread');
  // Each part stays on one line, so a date never breaks at its hyphens; the text is the same as before.
  const metaLine = el('p', 'alert-meta muted');
  meta.forEach((part, i) => metaLine.append(...(i > 0 ? [' · '] : []), el('span', part.startsWith('Device: ') ? '' : 'nowrap', part)));
  body.append(metaLine);
  li.append(badge, body);
  if (!alert.is_read) {
    const button = el('button', 'secondary', 'Mark read');
    button.type = 'button';
    button.setAttribute('aria-label', `Mark read: ${alert.message}`);
    button.addEventListener('click', () => markRead({ ids: [alert.id] }, button));
    li.append(button);
  }
  return li;
}

function render() {
  const unread = alerts.filter((a) => !a.is_read).length;
  const shown = filter === 'unread' ? alerts.filter((a) => !a.is_read) : alerts;
  $('unread-count').textContent = `${unread} unread`;
  $('mark-all').disabled = unread === 0;
  NavAlerts.set(unread);
  $('alert-list').replaceChildren(...shown.map(row));
  drawnIds = new Set([...(drawnIds ?? []), ...alerts.map((a) => a.id)]);
  $('empty').textContent = filter === 'unread' ? 'No unread alerts.' : 'No alerts yet.';
  $('empty').hidden = shown.length > 0;
}

async function load() {
  alerts = await Api.get('api/alerts.php?limit=200');
  render();
}

async function markRead(body, button) {
  button.disabled = true;
  try {
    await Api.post('api/alerts.php', body);
    showMessage('', false);
    await load();
  } catch (error) {
    button.disabled = false;
    showMessage(error.message, true);
  }
}

document.querySelectorAll('#filters button').forEach((button) => {
  button.addEventListener('click', () => {
    filter = button.dataset.filter;
    document.querySelectorAll('#filters button').forEach((b) => b.setAttribute('aria-pressed', String(b === button)));
    render();
  });
});
$('mark-all').addEventListener('click', (event) => markRead({ all: true }, event.currentTarget));
$('refresh').addEventListener('click', () => load().catch((error) => showMessage(error.message, true)));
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
  await load();
})().catch((error) => showMessage(error.message, true));

// SCRUM-122: an answer on the banner changes the alert's status here.
document.addEventListener('ecosync:after-hours-answered', () => load().catch((error) => showMessage(error.message, true)));
