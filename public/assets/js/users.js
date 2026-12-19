'use strict';

const $ = (id) => document.getElementById(id);
const ROLE_NAMES = { SUPER_ADMIN: 'Super Admin', ADMIN: 'Admin/Operator' };
const STATUS_NAMES = { PENDING: 'Pending', ACTIVE: 'Active', INACTIVE: 'Inactive' };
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

function actionButton(user) {
  if (user.role === 'SUPER_ADMIN') return '';
  const { action, label, done } = ACTIONS[user.status];
  const button = document.createElement('button');
  button.type = 'button';
  button.className = action === 'deactivate' ? 'danger' : '';
  button.textContent = label;
  button.setAttribute('aria-label', `${label} ${user.full_name}`);
  button.addEventListener('click', async () => {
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
      cell(actionButton(user)),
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
  const me = await Api.me();
  $('who').textContent = me.full_name;
  $('role').textContent = ROLE_NAMES[me.role];
  $('users-link').hidden = me.role !== 'SUPER_ADMIN';
  if (me.role !== 'SUPER_ADMIN') {
    showMessage('Only the Super Admin can manage users.', true);
    return;
  }
  mayManage = true;
  await load();
})().catch((error) => showMessage(error.message, true));
