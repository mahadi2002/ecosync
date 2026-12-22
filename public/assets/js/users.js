'use strict';

const $ = (id) => document.getElementById(id);
const ROLE_NAMES = { SUPER_ADMIN: 'Super Admin', ADMIN: 'Admin', USER: 'User' };
const STATUS_NAMES = { PENDING: 'Pending', ACTIVE: 'Active', INACTIVE: 'Inactive' };
// CR-002: the Super Admin and Admins manage accounts, never what is in a Space. The table shows each account's
// status, dates and how many Spaces and rooms it owns; never their names or contents.
// The one action that fits each status.
const ACTIONS = {
  PENDING: { action: 'approve', label: 'Approve', done: 'approved' },
  ACTIVE: { action: 'deactivate', label: 'Deactivate', done: 'deactivated' },
  INACTIVE: { action: 'reactivate', label: 'Reactivate', done: 'reactivated' },
};

function showMessage(text, isError) {
  $('message').textContent = text;
  $('message').classList.toggle('error', isError);
  $('message').hidden = text === '';
}

// textContent only, so a name such as <script> shows as plain text.
function cell(content) {
  const td = document.createElement('td');
  if (content instanceof Node) td.append(content);
  else td.textContent = content;
  return td;
}

function statusBadge(status) {
  const badge = document.createElement('span');
  badge.className = `badge ${status.toLowerCase()}`;
  badge.textContent = STATUS_NAMES[status];
  return badge;
}

// CR-002, the Super Admin only: make an active User an Admin, or an Admin a User again.
const ROLE_ACTIONS = {
  USER: { action: 'make_admin', label: 'Make Admin', done: 'made an Admin' },
  ADMIN: { action: 'make_user', label: 'Make User', done: 'made a User' },
};

let me = null;

function actionButtons(user) {
  if (user.role === 'SUPER_ADMIN' || user.id === me.id) return '';
  const box = document.createElement('div');
  box.className = 'row-actions';
  box.append(makeButton(user, ACTIONS[user.status]));
  if (me.role === 'SUPER_ADMIN' && ROLE_ACTIONS[user.role] && (user.role === 'ADMIN' || user.status === 'ACTIVE')) {
    box.append(makeButton(user, ROLE_ACTIONS[user.role]));
  }
  return box;
}

function makeButton(user, { action, label, done }) {
  const button = document.createElement('button');
  button.type = 'button';
  button.className = action === 'deactivate' ? 'danger' : 'secondary';
  if (action === 'approve' || action === 'reactivate') button.className = '';
  button.textContent = label;
  button.setAttribute('aria-label', `${label} ${user.full_name}`);
  button.addEventListener('click', async () => {
    if (action === 'make_admin' && !window.confirm(`Make ${user.full_name} an Admin? Admins manage User accounts and cannot have a Space of their own.`)) return;
    button.disabled = true;
    try {
      await Api.patch(`api/users.php?id=${user.id}`, { action });
      await load();
      showMessage(`${user.full_name} was ${done}.`, false);
    } catch (error) {
      showMessage(error.message, true);
      button.disabled = false;
    }
  });
  return button;
}

async function load() {
  const users = await Api.get('api/users.php');
  const pending = users.filter((user) => user.status === 'PENDING').length;
  $('summary').textContent = pending === 0 ? 'No accounts are waiting for approval.' : `Waiting for approval: ${pending}`;
  $('rows').replaceChildren(...users.map((user) => {
    const row = document.createElement('tr');
    row.append(
      cell(user.full_name),
      cell(user.email),
      cell(ROLE_NAMES[user.role]),
      cell(statusBadge(user.status)),
      cell(user.created_at.slice(0, 10)),
      cell(user.last_login_at ? user.last_login_at.slice(0, 16) : 'Never'),
      cell(String(user.spaces ?? 0)),
      cell(String(user.rooms ?? 0)),
      cell(actionButtons(user)),
    );
    return row;
  }));
  $('table').hidden = false;
}

let mayManage = false;
$('refresh').addEventListener('click', () => {
  if (mayManage) load().catch((error) => showMessage(error.message, true));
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
  if (me.role !== 'SUPER_ADMIN' && me.role !== 'ADMIN') {
    window.location.replace('dashboard.html'); // a User's place is their own Space
    return;
  }
  $('scope-note').textContent = me.role === 'SUPER_ADMIN'
    ? 'You manage every account: approve, deactivate or reactivate it, and make a User an Admin or back. You never see what is inside a Space.'
    : 'You manage User accounts: approve, deactivate or reactivate them. You never see what is inside a Space.';
  mayManage = true;
  await load();
})().catch((error) => showMessage(error.message, true));
