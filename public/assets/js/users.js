'use strict';

// CR-002: the account panel. The Super Admin and Admins manage accounts, never what is inside a place.
//   Super Admin: Admins (add by email, remove), pending approvals, every reported problem, all accounts,
//                and the last 20 account actions of everyone.
//   Admin:       pending approvals, the problems Users reported, User accounts, and the actions they took.
// Every rule is checked again on the server; text from accounts and reports is shown with textContent only.

const $ = (id) => document.getElementById(id);
const ROLE_NAMES = { SUPER_ADMIN: 'Super Admin', ADMIN: 'Admin', USER: 'User' };
const STATUS_NAMES = { PENDING: 'Pending', ACTIVE: 'Active', INACTIVE: 'Inactive', OPEN: 'Open', RESOLVED: 'Resolved' };
const EVENT_WORDS = {
  APPROVE: 'approved',
  DEACTIVATE: 'deactivated',
  REACTIVATE: 'reactivated',
  PROMOTE_ADMIN: 'made an Admin:',
  DEMOTE_ADMIN: 'made a User again:',
  REPORT_RESOLVE: 'resolved a report from',
  REPORT_REOPEN: 'reopened a report from',
  REPORT_REPLY: 'replied to a report from',
  RESET_LINK: 'sent a password reset link to',
  DELETE: 'deleted the account of',
  REJECT: 'rejected the sign-up of',
  ANNOUNCE: 'posted an announcement',
  ANNOUNCE_REMOVE: 'removed an announcement',
  SELF_CLOSE: 'closed their own account',
  SELF_DELETE: 'deleted their own account',
};
const ALONE_EVENTS = ['ANNOUNCE', 'ANNOUNCE_REMOVE', 'SELF_CLOSE', 'SELF_DELETE'];
// The one status action that fits each status in the accounts list.
const ACTIONS = {
  PENDING: { action: 'approve', label: 'Approve', done: 'approved' },
  ACTIVE: { action: 'deactivate', label: 'Deactivate', done: 'deactivated' },
  INACTIVE: { action: 'reactivate', label: 'Reactivate', done: 'reactivated' },
};

let me = null;
let accounts = [];
const drafts = new Map(); // report id: a reply being written, kept while the list is drawn again (A-5)

function showMessage(text, isError) {
  $('message').textContent = text;
  $('message').classList.toggle('error', isError);
  $('message').hidden = text === '';
}

function el(tag, className, text) {
  const node = document.createElement(tag);
  if (className) node.className = className;
  if (text !== undefined) node.textContent = text;
  return node;
}

function cell(content) {
  const td = document.createElement('td');
  if (content instanceof Node) td.append(content);
  else td.textContent = content;
  return td;
}

function badge(status) {
  return el('span', `badge ${status.toLowerCase()}`, STATUS_NAMES[status] ?? status);
}

function setCount(id, n) {
  $(id).textContent = String(n);
  $(id).hidden = n === 0;
}

// Runs a request, reloads the panel, says what happened and keeps the keyboard's place (D-26): the reload replaces
// the pressed button, so the focus goes to its row, to the next one if the row left the list, or to the heading.
// A request that answers false did nothing: the field it complained about has the focus.
async function act(button, request, done) {
  const item = button.closest('[data-key]');
  const list = item?.parentElement;
  const heading = button.closest('section')?.querySelector('h2');
  const keys = [item, item?.nextElementSibling, item?.previousElementSibling].map((node) => node?.dataset.key);
  button.disabled = true;
  try {
    if (await request() === false) return;
    await loadAll();
    showMessage(done, false);
    if (!list) return; // no row, or the lists were drawn again while the confirm dialog was open
    const next = keys.filter(Boolean).map((key) => list.querySelector(`[data-key="${key}"]`)).find(Boolean);
    if (next) next.tabIndex = -1;
    (next ?? heading)?.focus();
  } catch (error) {
    showMessage(error.message, true);
  } finally {
    button.disabled = false;
  }
}

function actionButton(label, className, ariaLabel, request, done) {
  const button = el('button', className, label);
  button.type = 'button';
  button.setAttribute('aria-label', ariaLabel);
  button.addEventListener('click', () => act(button, request, done));
  return button;
}

const keyed = (node, id) => {
  node.dataset.key = String(id);
  return node;
};

const patchUser = (user, action) => () => Api.patch(`api/users.php?id=${user.id}`, { action });

// The confirm step. With `email`, it must be typed first (deleting an account cannot be undone).
function confirmThen(text, run, email = null) {
  $('confirm-text').textContent = text;
  $('confirm-typed').hidden = email === null;
  $('confirm-email').value = '';
  $('confirm-yes').textContent = email === null ? 'Confirm' : 'Delete account';
  $('confirm-yes').className = email === null ? '' : 'danger';
  const matches = () => email === null || $('confirm-email').value.trim().toLowerCase() === email.toLowerCase();
  $('confirm-email').oninput = () => { $('confirm-yes').disabled = !matches(); };
  $('confirm-yes').disabled = !matches();
  $('confirm-form').onsubmit = (event) => {
    if (!matches()) event.preventDefault();
    else run();
  };
  $('confirm-no').onclick = () => $('confirm-panel').close();
  $('confirm-panel').showModal();
  (email === null ? $('confirm-yes') : $('confirm-email')).focus();
}

function renderAdmins() {
  const admins = accounts.filter((u) => u.role === 'ADMIN');
  $('admin-rows').replaceChildren(...admins.map((user) => {
    const remove = el('button', 'danger', 'Remove admin');
    remove.type = 'button';
    remove.setAttribute('aria-label', `Remove admin: ${user.full_name}`);
    remove.addEventListener('click', () => confirmThen(
      `Remove ${user.full_name} (${user.email}) as Admin? They become a User again.`,
      () => act(remove, patchUser(user, 'make_user'), `${user.full_name} is a User again.`),
    ));
    const row = keyed(el('tr'), user.id);
    row.append(cell(user.full_name), cell(user.email), cell(badge(user.status)), cell(Format.date(user.created_at)), cell(remove));
    return row;
  }));
}

function renderPending() {
  const pending = accounts.filter((u) => u.status === 'PENDING');
  setCount('pending-count', pending.length);
  $('pending-empty').hidden = pending.length > 0;
  $('pending-table').hidden = pending.length === 0;
  $('pending-rows').replaceChildren(...pending.map((user) => {
    const box = el('div', 'row-actions');
    box.append(
      actionButton('Approve', '', `Approve ${user.full_name}`, patchUser(user, 'approve'), `${user.full_name} was approved.`),
      actionButton('Reject', 'danger', `Reject ${user.full_name}`, patchUser(user, 'reject'), `${user.full_name} was rejected.`),
    );
    const row = keyed(el('tr'), user.id);
    row.append(cell(user.full_name), cell(user.email), cell(Format.date(user.created_at)), cell(box));
    return row;
  }));
}

// Days since the last sign-in; null when there was none. The server's times have no zone, so both sides are read the same way.
function daysSince(stamp) {
  return stamp ? (Date.now() - new Date(stamp.replace(' ', 'T')).getTime()) / 86400000 : null;
}

function renderTotals() {
  $('total-all').textContent = String(accounts.length);
  $('total-pending').textContent = String(accounts.filter((u) => u.status === 'PENDING').length);
  $('total-recent').textContent = String(accounts.filter((u) => u.last_login_at && daysSince(u.last_login_at) <= 7).length);
}

function matchesFilters(user) {
  const status = $('filter-status').value;
  const days = daysSince(user.last_login_at);
  const seen = { '': true, recent: days !== null && days <= 7, old: days !== null && days > 30, never: days === null }[$('filter-seen').value];
  return seen && (status === '' || user.status === status);
}

function renderNews(items) {
  $('news-empty').hidden = items.length > 0;
  $('news-list').replaceChildren(...items.map((item) => {
    const box = keyed(el('div', 'card-form'), item.id);
    box.append(el('p', 'report-message', item.message), el('p', 'muted', `${item.author ?? 'A removed account'}, ${Format.dateTime(item.created_at)}. Shown until ${Format.dateTime(item.ends_at)}.`));
    if (item.can_remove) {
      const row = el('div', 'row-actions');
      row.append(actionButton('Remove', 'secondary', `Remove the announcement: ${item.message.slice(0, 60)}`, () => Api.delete(`api/announcements.php?id=${item.id}`), 'The announcement was removed.'));
      box.append(row);
    }
    return box;
  }));
}

// On a phone each row is a card, with the column's name beside each value.
function labelCells() {
  document.querySelectorAll('table.accounts').forEach((table) => {
    const names = [...table.querySelectorAll('thead th')].map((th) => th.textContent);
    table.querySelectorAll('tbody tr').forEach((row) => [...row.cells].forEach((td, i) => { td.dataset.label = names[i]; }));
  });
}

function deleteButton(user) {
  const button = el('button', 'danger', 'Delete');
  button.type = 'button';
  button.setAttribute('aria-label', `Delete ${user.full_name}`);
  const rooms = user.rooms === 1 ? '1 room' : `${user.rooms} rooms`;
  button.addEventListener('click', () => confirmThen(
    `Delete the account of ${user.full_name} (${user.email}) for good? ${user.spaces > 0 ? `Its places with ${rooms}, all their devices and history go too. ` : ''}This cannot be undone. To block it for now, use Deactivate instead.`,
    () => act(button, () => Api.delete(`api/users.php?id=${user.id}`, { confirm: $('confirm-email').value }), `The account of ${user.full_name} was deleted.`),
    user.email,
  ));
  return button;
}

// Deactivating signs the person out at once, so it asks first.
function deactivateButton(user) {
  const button = el('button', 'danger', 'Deactivate');
  button.type = 'button';
  button.setAttribute('aria-label', `Deactivate ${user.full_name}`);
  button.addEventListener('click', () => confirmThen(
    `Deactivate ${user.full_name} (${user.email})? They are signed out at once and cannot sign in until you reactivate the account. Nothing is deleted.`,
    () => act(button, patchUser(user, 'deactivate'), `${user.full_name} was deactivated.`),
  ));
  return button;
}

function renderAccounts() {
  const query = $('account-search').value.trim().toLowerCase();
  const shown = accounts.filter(matchesFilters).filter((u) => query === '' || u.full_name.toLowerCase().includes(query) || u.email.toLowerCase().includes(query) || (u.username ?? '').includes(query));
  $('rows').replaceChildren(...shown.map((user) => {
    const action = el('div', 'row-actions');
    if (user.role !== 'SUPER_ADMIN' && user.id !== me.id) {
      const { action: name, label, done } = ACTIONS[user.status];
      if (name === 'deactivate') action.append(deactivateButton(user));
      else action.append(actionButton(label, '', `${label} ${user.full_name}`, patchUser(user, name), `${user.full_name} was ${done}.`));
      if (user.status === 'ACTIVE' && !user.email.endsWith('.local')) {
        action.append(actionButton('Send reset link', 'secondary', `Send reset link to ${user.full_name}`, patchUser(user, 'send_reset'), `A link to choose a new password was sent to ${user.email}. It works for 60 minutes.`));
      }
      if (user.deletable) action.append(deleteButton(user));
    }
    const row = keyed(el('tr'), user.id);
    const who = el('div', 'account-who');
    who.append(el('strong', '', user.full_name), el('span', 'muted', user.username ? `${user.email} · ${user.username}` : user.email));
    const seen = el('span', 'nowrap', Format.dateTime(user.last_login_at, 'Never'));
    seen.title = `Signed up ${Format.date(user.created_at)}`;
    row.append(cell(who), cell(ROLE_NAMES[user.role] ?? user.role), cell(badge(user.status)), cell(seen),
      cell(user.spaces > 0 ? `${user.rooms} in ${user.spaces} ${user.spaces === 1 ? 'place' : 'places'}` : 'None'), cell(action));
    return row;
  }));
  $('table').hidden = false;
  labelCells();
  $('accounts-shown').textContent = shown.length === accounts.length ? '' : `Showing ${shown.length} of ${accounts.length} accounts.`;
}

function reportItem(report) {
  const item = keyed(el('div', 'card-form'), report.id);
  const head = el('p');
  head.append(el('strong', '', report.subject), ' ', badge(report.status));
  const meta = el('p', 'muted', `${report.user_name} (${report.user_email}), ${Format.dateTime(report.created_at)}`);
  const message = el('p', 'report-message', report.message);
  item.append(head, meta, message);
  if (report.reply) item.append(el('p', 'muted', `Reply from ${report.replied_by ?? 'a manager'}: ${report.reply}`));

  const label = el('label', '', 'Reply to the user (optional)');
  const reply = el('textarea');
  reply.id = `reply-${report.id}`;
  label.htmlFor = reply.id;
  reply.maxLength = 2000;
  reply.rows = 2;
  reply.defaultValue = report.reply ?? '';
  if (drafts.has(report.id)) reply.value = drafts.get(report.id);
  reply.addEventListener('input', () => {
    if (reply.value === reply.defaultValue) drafts.delete(report.id);
    else drafts.set(report.id, reply.value);
  });
  const box = el('div', 'row-actions');
  const next = report.status === 'OPEN' ? 'RESOLVED' : 'OPEN';
  const body = () => {
    const out = { status: next };
    if (reply.value.trim() !== '' && reply.value.trim() !== (report.reply ?? '')) out.reply = reply.value;
    return out;
  };
  const send = async (out) => {
    await Api.patch(`api/problems.php?id=${report.id}`, out);
    drafts.delete(report.id); // it was sent
  };
  box.append(
    actionButton(next === 'RESOLVED' ? 'Mark resolved' : 'Reopen', next === 'RESOLVED' ? '' : 'secondary', `${next === 'RESOLVED' ? 'Mark resolved' : 'Reopen'}: ${report.subject}`,
      () => send(body()), next === 'RESOLVED' ? 'The report is resolved.' : 'The report is open again.'),
    actionButton('Send reply', 'secondary', `Send reply to ${report.user_name}`, () => {
      if (reply.value.trim() === '') return Fields.fail(reply, 'Write a reply first.');
      return send({ reply: reply.value });
    }, 'The reply was saved. The user sees it under "Your reports".'),
  );
  item.append(label, reply, box);
  return item;
}

async function loadReports() {
  const reports = await Api.get(`api/problems.php?status=${encodeURIComponent($('report-filter').value)}`);
  $('reports-empty').hidden = reports.length > 0;
  reports.sort((a, b) => Number(b.status === 'OPEN') - Number(a.status === 'OPEN')); // open first, then newest
  $('report-list').replaceChildren(...reports.map(reportItem));
}

async function loadEvents() {
  const events = await Api.get('api/users.php?view=events');
  $('event-list').replaceChildren(...events.map((e) => {
    const target = e.target ? `${e.target}${e.target_email ? ` (${e.target_email})` : ''}` : 'a removed account';
    const alone = ALONE_EVENTS.includes(e.action); // somebody did it to their own account, or to nobody's
    const who = e.actor ?? (alone && e.target ? e.target : 'A removed account');
    return el('li', 'feed-item', `${Format.dateTime(e.created_at)}: ${who} ${EVENT_WORDS[e.action] ?? e.action}${alone ? '' : ` ${target}`}`);
  }));
  $('events-note').textContent = events.length === 0 ? 'No account actions yet.' : '';
}

async function loadCounts() {
  const counts = await Api.get('api/users.php?view=counts');
  setCount('reports-count', counts.open_reports);
  $('total-reports').textContent = String(counts.open_reports);
}

async function loadAll() {
  accounts = await Api.get('api/users.php');
  if (me.role === 'SUPER_ADMIN') renderAdmins();
  renderPending();
  renderTotals();
  renderAccounts();
  await Promise.all([loadReports(), loadEvents(), loadCounts(), NavAlerts.refreshTeam(true), Api.get('api/announcements.php').then(renderNews)]);
}

$('account-search').addEventListener('input', () => renderAccounts());
['filter-status', 'filter-seen'].forEach((id) => $(id).addEventListener('change', () => renderAccounts()));
$('news-form').addEventListener('submit', async (event) => {
  event.preventDefault();
  const button = event.target.querySelector('button');
  if ($('news-message').value.trim() === '') {
    Fields.fail($('news-message'), 'Write the announcement first.');
    return;
  }
  button.disabled = true;
  try {
    await Api.post('api/announcements.php', { message: $('news-message').value, days: Number($('news-days').value) });
    $('news-message').value = '';
    await loadAll();
    showMessage('The announcement is in every User\'s bell.', false);
  } catch (error) {
    showMessage(error.message, true);
  } finally {
    button.disabled = false;
  }
});
$('report-filter').addEventListener('change', () => loadReports().catch((error) => showMessage(error.message, true)));

$('add-admin').addEventListener('submit', (event) => {
  event.preventDefault();
  const email = $('admin-email').value.trim();
  if (email === '') {
    Fields.fail($('admin-email'), 'Enter the email of an active User account.');
    return;
  }
  confirmThen(`Make the account ${email} an Admin? Admins approve User accounts and handle their reported problems, and cannot have a place of their own.`, async () => {
    try {
      const user = await Api.post('api/users.php', { action: 'make_admin', email });
      $('admin-email').value = '';
      await loadAll();
      showMessage(`${user.full_name} is now an Admin.`, false);
    } catch (error) {
      showMessage(error.message, true);
    }
  });
});

// A new report or sign-up came in while the page is open. A reply being written is never thrown away.
document.addEventListener('ecosync:team-news', () => {
  const writing = document.activeElement?.matches('#report-list textarea');
  if (writing) showMessage('Something new came in. Send your reply, then press Refresh to see it.', false);
  else loadAll().catch((error) => showMessage(error.message, true));
});

let mayManage = false;
$('refresh').addEventListener('click', () => {
  if (mayManage) loadAll().catch((error) => showMessage(error.message, true));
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
    window.location.replace('problems.html'); // a User's account matters: their own reports
    return;
  }
  const superAdmin = me.role === 'SUPER_ADMIN';
  $('admins-section').hidden = !superAdmin;
  $('admins-jump').hidden = !superAdmin;
  $('scope-note').textContent = superAdmin
    ? 'You manage every account: add and remove Admins, approve or reject sign-ups, deactivate, reactivate or delete accounts, and answer reported problems. You never see what is inside a place.'
    : 'You manage User accounts: approve or reject sign-ups, deactivate or reactivate Users, and answer the problems they report. You never see what is inside a place.';
  $('events-title').textContent = superAdmin ? 'Recent account actions' : 'Your recent account actions';
  mayManage = true;
  await loadAll();
  const target = /^#(reports|pending|accounts|admins|news|events)-title$/.test(window.location.hash) ? $(window.location.hash.slice(1)) : null;
  if (target) target.scrollIntoView(); // the lists above it have just grown
})().catch((error) => showMessage(error.message, true));
