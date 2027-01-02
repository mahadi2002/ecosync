'use strict';

// CR-002: the account panel. The Super Admin and Admins manage accounts, never what is inside a place.
//   Super Admin: sign-ups, Admins (made and removed in the list of accounts), every reported problem, all accounts, messages, and the
//                last 20 account actions of everyone.
//   Admin:       sign-ups, the problems Users reported, User accounts, messages, and the actions they took.
// One tab shows at a time; the part after # in the address names it (#approvals, #reports ...).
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
  ANNOUNCE: 'sent a message',
  ANNOUNCE_REMOVE: 'removed a message',
  SELF_CLOSE: 'closed their own account',
  SELF_DELETE: 'deleted their own account',
  RENAME: 'changed their name',
  CODE_ON: 'turned their sign-in code on',
  CODE_OFF: 'turned their sign-in code off',
  CODE_RESET: 'turned off the sign-in code of',
};
const AUDIENCE_NAMES = { EVERYONE: 'everyone', USERS: 'users', ADMINS: 'admins' };
const ALONE_EVENTS = ['ANNOUNCE', 'ANNOUNCE_REMOVE', 'SELF_CLOSE', 'SELF_DELETE', 'RENAME', 'CODE_ON', 'CODE_OFF'];
// The one status action that fits each status in the accounts list.
const STATUS_ACTIONS = {
  PENDING: { action: 'approve', label: 'Approve', done: 'approved' },
  ACTIVE: { action: 'deactivate', label: 'Deactivate', done: 'deactivated' },
  INACTIVE: { action: 'reactivate', label: 'Reactivate', done: 'reactivated' },
};

let me = null;
let accounts = [];
let openReports = [];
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
// careful: the keyboard starts on Cancel, so Enter pressed twice changes nothing.
function confirmThen(text, run, email = null, careful = false) {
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
  $(email !== null ? 'confirm-email' : careful ? 'confirm-no' : 'confirm-yes').focus();
}

// Rejecting sends an email at once, and an email cannot be taken back, so it asks first.
function rejectButton(user) {
  const button = el('button', 'danger', 'Reject');
  button.type = 'button';
  button.setAttribute('aria-label', `Reject ${user.full_name}`);
  button.addEventListener('click', () => confirmThen(
    `Reject ${user.full_name} (${user.email})? They get an email at once that says the account was not approved.`,
    () => act(button, patchUser(user, 'reject'), `${user.full_name} was rejected.`),
    null,
    true,
  ));
  return button;
}

function renderPending() {
  const pending = accounts.filter((u) => u.status === 'PENDING');
  setCount('pending-count', pending.length);
  $('pending-empty').hidden = pending.length > 0;
  $('pending-table').hidden = pending.length === 0;
  $('approve-all').hidden = pending.length < 2;
  $('pending-rows').replaceChildren(...pending.map((user) => {
    const box = el('div', 'row-actions');
    box.append(
      actionButton('Approve', '', `Approve ${user.full_name}`, patchUser(user, 'approve'), `${user.full_name} was approved.`),
      rejectButton(user),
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

const count = (n, one, many = `${one}s`) => `${n} ${n === 1 ? one : many}`;
// By the date, not by 24 hours: yesterday afternoon is not "today" this morning.
function ago(stamp) {
  const midnight = (date) => new Date(date).setHours(0, 0, 0, 0);
  const days = Math.round((midnight(Date.now()) - midnight(stamp.replace(' ', 'T'))) / 86400000);
  return days <= 0 ? 'today' : `${count(days, 'day')} ago`;
}

function renderTotals() {
  const pending = accounts.filter((u) => u.status === 'PENDING').sort((a, b) => a.created_at.localeCompare(b.created_at));
  const active = accounts.filter((u) => u.status === 'ACTIVE').length;
  const fresh = accounts.filter((u) => daysSince(u.created_at) <= 7).length;
  $('total-all').textContent = String(accounts.length);
  $('total-split').textContent = `${active} active, ${accounts.length - active} not`;
  $('total-pending').textContent = String(pending.length);
  $('oldest-pending').textContent = pending.length ? `Oldest: ${ago(pending[0].created_at)}` : 'Everybody has';
  $('total-new').textContent = `${count(fresh, 'new sign-up')}`;
  $('total-recent').textContent = String(accounts.filter((u) => u.last_login_at && daysSince(u.last_login_at) <= 7).length);
}

// What waits for a manager, the longest wait first.
function renderTodo() {
  const items = [
    ...accounts.filter((u) => u.status === 'PENDING' && !u.by_email).map((u) => ({ at: u.created_at, tab: 'approvals', key: u.id, title: u.full_name, text: `Signed up ${ago(u.created_at)}`, go: 'Review' })),
    ...openReports.map((r) => ({ at: r.created_at, tab: 'reports', key: r.id, title: r.subject, text: `${r.user_name}, ${ago(r.created_at)}`, go: 'Answer' })),
  ].sort((a, b) => a.at.localeCompare(b.at));
  $('todo-empty').hidden = items.length > 0;
  $('todo-list').replaceChildren(...items.slice(0, 6).map((item) => {
    const li = el('li');
    const words = el('div', 'account-who');
    words.append(el('strong', '', item.title), el('span', 'muted', item.text));
    const go = el('button', 'secondary', item.go);
    go.type = 'button';
    go.setAttribute('aria-label', `${item.go}: ${item.title}`);
    go.addEventListener('click', () => openTab(item.tab, item.key));
    li.append(words, go);
    return li;
  }));
  if (items.length > 6) $('todo-list').append(el('li', 'muted', `and ${items.length - 6} more`));
  $('total-reports').textContent = String(openReports.length);
  $('oldest-report').textContent = openReports.length ? `Oldest: ${ago(openReports.reduce((a, r) => (r.created_at < a ? r.created_at : a), openReports[0].created_at))}` : 'All answered';
}

function matchesFilters(user) {
  if ($('filter-role').value !== '' && user.role !== $('filter-role').value) return false;
  const status = $('filter-status').value;
  const days = daysSince(user.last_login_at);
  const seen = { '': true, recent: days !== null && days <= 7, old: days !== null && days > 30, never: days === null }[$('filter-seen').value];
  return seen && (status === '' || user.status === status);
}

function renderNews(items) {
  $('news-empty').hidden = items.length > 0;
  $('news-list').replaceChildren(...items.map((item) => {
    const box = keyed(el('div', 'card-form'), item.id);
    box.append(el('p', 'report-message', item.message), el('p', 'muted', `To ${AUDIENCE_NAMES[item.audience]}, from ${item.author ?? 'a removed account'}, ${Format.dateTime(item.created_at)}. Shown until ${Format.dateTime(item.ends_at)}.`));
    if (item.can_remove) {
      const row = el('div', 'row-actions');
      row.append(actionButton('Remove', 'secondary', `Remove the message: ${item.message.slice(0, 60)}`, () => Api.delete(`api/announcements.php?id=${item.id}`), 'The message was removed.'));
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
    null,
    true,
  ));
  return button;
}

// SEC-12: for somebody who lost both the phone and the recovery codes.
function codeButton(user) {
  const button = el('button', 'secondary', 'Turn off sign-in code');
  button.type = 'button';
  button.addEventListener('click', () => {
    $('details').close();
    confirmThen(
      `Turn off the sign-in code of ${user.full_name} (${user.email})? Their password alone then signs them in. Do this only if you are sure it is them who asks. They get an email about it.`,
      () => act(button, patchUser(user, 'reset_code'), `The sign-in code of ${user.full_name} is off.`),
      null,
      true,
    );
  });
  return button;
}

// Everything about one account. An event about it is a line of its history; nothing from inside its places is here.
async function showDetails(user) {
  const box = $('details-body');
  const title = el('h2', '', user.full_name);
  title.id = 'details-name';
  const head = el('div', 'details-head');
  const tags = el('p', 'details-tags');
  tags.append(el('span', 'badge role', ROLE_NAMES[user.role] ?? user.role), ' ', badge(user.status));
  const words = el('div');
  words.append(title, tags);
  head.append(el('span', 'me-avatar', [...user.full_name][0]?.toUpperCase() ?? ''), words);
  const facts = el('dl', 'facts');
  [['Email', `${user.email} (${user.email_verified ? 'confirmed' : 'not confirmed'})`], ['User name', user.username ?? 'None'],
    ['Signed up', Format.dateTime(user.created_at)], ['Last sign-in', Format.dateTime(user.last_login_at, 'Never')],
    ['Places', user.spaces > 0 ? `${count(user.spaces, 'place')} with ${count(user.rooms, 'room')}` : 'None']]
    .concat(user.code_on ? [['Sign-in code', 'On']] : [])
    .forEach(([name, value]) => facts.append(el('dt', '', name), el('dd', '', value)));
  const history = el('ul', 'event-list');
  history.append(el('li', 'muted', 'Loading...'));
  const actions = el('div', 'row-actions');
  const close = el('button', 'secondary', 'Close');
  close.type = 'button';
  close.addEventListener('click', () => $('details').close());
  if (user.code_on && user.role !== 'SUPER_ADMIN') actions.append(codeButton(user)); // the server sends it to the Super Admin only
  actions.append(close);
  box.replaceChildren(head, facts, el('h3', '', 'History'), history, actions);
  $('details').showModal();
  try {
    const events = await Api.get(`api/users.php?view=events&user=${user.id}`);
    history.replaceChildren(...(events.length === 0 ? [el('li', 'muted', 'No account actions yet.')]
      : events.map((e) => el('li', '', `${Format.dateTime(e.created_at)}: ${eventWords(e)}`))));
  } catch (error) {
    history.replaceChildren(el('li', 'muted', error.message));
  }
}

const statusButton = (user) => {
  if (user.operator && user.status === 'ACTIVE') return el('span', 'no-action'); // it runs the building and its clock; the server refuses it too
  const { action, label, done } = STATUS_ACTIONS[user.status];
  return action === 'deactivate' ? deactivateButton(user)
    : actionButton(label, '', `${label} ${user.full_name}`, patchUser(user, action), `${user.full_name} was ${done}.`);
};

// An Admin has no place of their own, so an account with one is refused here with the reason (and again on the server).
function adminButton(user) {
  const isAdmin = user.role === 'ADMIN';
  const button = el('button', 'secondary', isAdmin ? 'Remove admin' : 'Make admin');
  button.type = 'button';
  button.setAttribute('aria-label', `${button.textContent}: ${user.full_name}`);
  button.addEventListener('click', () => {
    if (!isAdmin && user.spaces > 0) {
      showMessage(`${user.full_name} has a place with ${count(user.rooms, 'room')}, so this account cannot be an Admin. Use a separate account.`, true);
      return;
    }
    confirmThen(
      isAdmin ? `Remove ${user.full_name} (${user.email}) as Admin? They become a User again.`
        : `Make ${user.full_name} (${user.email}) an Admin? Admins approve User accounts and answer their reports, and cannot have a place of their own.`,
      () => act(button, patchUser(user, isAdmin ? 'make_user' : 'make_admin'), `${user.full_name} is ${isAdmin ? 'a User again' : 'now an Admin'}.`),
    );
  });
  return button;
}

// Every option for one account, side by side and in the same order in each row. One that does not fit this account
// leaves its place empty, so the others stay in their columns.
function accountActions(user) {
  const mine = user.role === 'SUPER_ADMIN' || user.id === me.id;
  const gap = () => el('span', 'no-action');
  const active = user.status === 'ACTIVE';
  const reset = () => actionButton('Reset link', 'secondary', `Send reset link to ${user.full_name}`, patchUser(user, 'send_reset'), `A link to choose a new password was sent to ${user.email}. It works for 60 minutes.`);
  const more = el('button', 'secondary', 'Details');
  more.type = 'button';
  more.setAttribute('aria-label', `Details of ${user.full_name}`);
  more.addEventListener('click', () => showDetails(user));
  const superAdmin = me.role === 'SUPER_ADMIN';
  return [
    mine ? gap() : statusButton(user),
    ...(superAdmin ? [!mine && active ? adminButton(user) : gap()] : []),
    !mine && active && !user.email.endsWith('.local') ? reset() : gap(),
    ...(superAdmin ? [user.deletable ? deleteButton(user) : gap()] : []),
    more,
  ];
}

function shownAccounts() {
  const query = $('account-search').value.trim().toLowerCase();
  return accounts.filter(matchesFilters).filter((u) => query === '' || u.full_name.toLowerCase().includes(query) || u.email.toLowerCase().includes(query) || (u.username ?? '').includes(query));
}

// The shown accounts as a file for a spreadsheet. A cell that starts like a formula gets a quote before it.
function download() {
  const safe = (value) => {
    const text = String(value ?? '');
    return `"${(/^[=+\-@\t\r]/.test(text) ? `'${text}` : text).replaceAll('"', '""')}"`;
  };
  const lines = [['Name', 'Email', 'Email confirmed', 'User name', 'Role', 'Status', 'Signed up', 'Last sign-in', 'Places', 'Rooms'],
    ...shownAccounts().map((u) => [u.full_name, u.email, u.email_verified ? 'Yes' : 'No', u.username, ROLE_NAMES[u.role], STATUS_NAMES[u.status], u.created_at, u.last_login_at, u.spaces, u.rooms])];
  const link = el('a');
  link.href = URL.createObjectURL(new Blob([`\ufeff${lines.map((line) => line.map(safe).join(',')).join('\r\n')}\r\n`], { type: 'text/csv' }));
  link.download = 'ecosync-accounts.csv';
  link.click();
  setTimeout(() => URL.revokeObjectURL(link.href), 1000);
}

function renderAccounts() {
  const shown = shownAccounts();
  $('rows').replaceChildren(...shown.map((user) => {
    const action = el('div', `account-actions${me.role === 'SUPER_ADMIN' ? ' all' : ''}`);
    action.append(...accountActions(user));
    const row = keyed(el('tr'), user.id);
    const who = el('div', 'account-who');
    who.append(el('strong', '', user.full_name), el('span', 'muted', user.username ? `${user.email} · ${user.username}` : user.email));
    const seen = el('span', 'nowrap', Format.dateTime(user.last_login_at, 'Never'));
    seen.title = `Signed up ${Format.date(user.created_at)}`;
    row.append(cell(who), cell(ROLE_NAMES[user.role] ?? user.role), cell(badge(user.status)), cell(seen), cell(action));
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

  // The box starts empty: the answer that was sent stands above it. Only text that was not sent yet comes back.
  const label = el('label', '', report.reply ? 'New reply (replaces the one above)' : 'Reply to the user (optional)');
  const reply = el('textarea');
  reply.id = `reply-${report.id}`;
  label.htmlFor = reply.id;
  reply.maxLength = 2000;
  reply.rows = 2;
  if (drafts.has(report.id)) reply.value = drafts.get(report.id);
  reply.addEventListener('input', () => {
    if (reply.value === '') drafts.delete(report.id);
    else drafts.set(report.id, reply.value);
  });
  const box = el('div', 'row-actions');
  const next = report.status === 'OPEN' ? 'RESOLVED' : 'OPEN';
  const body = () => {
    const out = { status: next };
    if (reply.value.trim() !== '') out.reply = reply.value;
    return out;
  };
  // seen_reply: if another manager answered meanwhile, the server refuses instead of replacing that answer.
  const send = async (out) => {
    await Api.patch(`api/problems.php?id=${report.id}`, { ...out, seen_reply: report.reply });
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

function eventWords(e) {
  const target = e.target ? `${e.target}${e.target_email ? ` (${e.target_email})` : ''}` : 'a removed account';
  const alone = ALONE_EVENTS.includes(e.action); // somebody did it to their own account, or to nobody's
  const who = e.actor ? `${e.actor}${e.actor_email ? ` (${e.actor_email})` : ''}` : (alone && e.target ? e.target : 'A removed account');
  return `${who} ${EVENT_WORDS[e.action] ?? e.action}${alone ? '' : ` ${target}`}${e.detail ? `: ${e.detail}` : ''}`;
}

async function loadEvents() {
  const events = await Api.get('api/users.php?view=events');
  $('event-list').replaceChildren(...events.map((e) => el('li', '', `${Format.dateTime(e.created_at)}: ${eventWords(e)}`)));
  $('events-note').textContent = events.length === 0 ? 'No account actions yet.' : '';
}

async function loadOpenReports() {
  openReports = await Api.get('api/problems.php?status=OPEN');
  setCount('reports-count', openReports.length);
  renderTodo();
}

async function loadAll() {
  accounts = await Api.get('api/users.php');
  renderPending();
  renderTotals();
  renderAccounts();
  await Promise.all([loadReports(), loadEvents(), loadOpenReports(), NavAlerts.refreshTeam(true), Api.get('api/announcements.php').then(renderNews)]);
}

$('account-search').addEventListener('input', () => renderAccounts());
['filter-role', 'filter-status', 'filter-seen'].forEach((id) => $(id).addEventListener('change', () => renderAccounts()));
// The button says who gets it, and the line under the box how much room is left.
function newsForm() {
  $('news-send').textContent = `Send to ${AUDIENCE_NAMES[document.querySelector('input[name=audience]:checked').value]}`;
  $('news-left').textContent = `${count(300 - $('news-message').value.length, 'character')} left`;
}
$('news-form').addEventListener('input', newsForm);
$('download').addEventListener('click', download);
$('approve-all').addEventListener('click', () => {
  const pending = accounts.filter((u) => u.status === 'PENDING');
  const names = pending.slice(0, 5).map((u) => u.full_name).join(', ');
  confirmThen(`Approve all ${pending.length} accounts: ${names}${pending.length > 5 ? ` and ${pending.length - 5} more` : ''}? They can sign in at once.`,
    () => act($('approve-all'), async () => {
      // Another manager may have handled one of them already: the rest are still approved.
      let approved = 0;
      let refused = '';
      for (const user of pending) {
        try {
          await patchUser(user, 'approve')();
          approved += 1;
        } catch (error) { refused = error.message; }
      }
      if (approved === 0) throw new Error(refused);
    }, 'The waiting accounts were approved. One that somebody handled before you kept that decision.'));
});

const TABS = ['overview', 'approvals', 'reports', 'accounts', 'messages', 'suggested'];
const OLD_LINKS = { 'pending-title': 'approvals', 'reports-title': 'reports', 'accounts-title': 'accounts', 'admins-title': 'accounts', 'news-title': 'messages', 'events-title': 'overview' };
const openTabs = () => TABS.filter((name) => !$(`tab-${name}`).hidden);

// key: the account or report to go to inside the tab.
function openTab(name, key = null) {
  const tab = openTabs().includes(name) ? name : 'overview';
  TABS.forEach((other) => {
    $(other).hidden = other !== tab;
    $(`tab-${other}`).setAttribute('aria-selected', String(other === tab));
    $(`tab-${other}`).tabIndex = other === tab ? 0 : -1;
  });
  // The page bar names the tab.
  $('here').textContent = $(`tab-${tab}`).firstChild.textContent.trim();
  if (window.location.hash !== `#${tab}`) window.history.replaceState(null, '', `#${tab}`);
  const row = key === null ? null : $(tab).querySelector(`[data-key="${key}"]`);
  if (!row) return;
  row.tabIndex = -1;
  row.focus({ preventScroll: true });
  row.scrollIntoView({ block: 'center' });
}
function tabFromAddress() {
  const name = window.location.hash.slice(1);
  openTab(OLD_LINKS[name] ?? name);
}
TABS.forEach((name) => $(`tab-${name}`).addEventListener('click', () => openTab(name)));
window.addEventListener('hashchange', tabFromAddress);
$('tabs').addEventListener('keydown', (event) => {
  const names = openTabs();
  const at = names.indexOf(document.activeElement.id.replace('tab-', ''));
  const to = { ArrowRight: at + 1, ArrowLeft: at - 1 + names.length, Home: 0, End: names.length - 1 }[event.key];
  if (at < 0 || to === undefined) return;
  event.preventDefault();
  const next = names[to % names.length];
  openTab(next);
  $(`tab-${next}`).focus();
});
document.querySelectorAll('[data-open]').forEach((tile) => tile.addEventListener('click', () => {
  if (tile.dataset.open === 'accounts') {
    $('account-search').value = '';
    $('filter-role').value = '';
    $('filter-status').value = '';
    $('filter-seen').value = tile.dataset.seen ?? '';
    renderAccounts();
  }
  openTab(tile.dataset.open);
}));

$('news-form').addEventListener('submit', async (event) => {
  event.preventDefault();
  const button = $('news-send');
  const audience = document.querySelector('input[name=audience]:checked').value;
  if ($('news-message').value.trim() === '') {
    Fields.fail($('news-message'), 'Write the message first.');
    return;
  }
  button.disabled = true;
  try {
    await Api.post('api/announcements.php', { message: $('news-message').value, days: Number($('news-days').value), audience });
    $('news-message').value = '';
    newsForm();
    await loadAll();
    showMessage(`The message is in the bell of ${{ EVERYONE: 'everyone', USERS: 'every user', ADMINS: 'every other admin' }[audience]}.`, false);
  } catch (error) {
    showMessage(error.message, true);
  } finally {
    button.disabled = false;
  }
});
$('report-filter').addEventListener('change', () => loadReports().catch((error) => showMessage(error.message, true)));

// A new report or sign-up came in while the page is open. A reply being written is never thrown away.
document.addEventListener('ecosync:team-news', () => {
  const writing = document.activeElement?.matches('#report-list textarea');
  if (writing) showMessage('Something new came in. Send your reply, then press Refresh to see it.', false);
  else loadAll().catch((error) => showMessage(error.message, true));
});

let mayManage = false;
$('refresh').addEventListener('click', () => {
  if (!mayManage) return;
  loadAll()
    .then(() => { if ($('message').classList.contains('error')) showMessage('', false); }) // the list is fresh, the old error is not
    .catch((error) => showMessage(error.message, true));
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
  $('admin-note').hidden = !superAdmin;
  $('role-filter').hidden = !superAdmin;
  $('me-avatar').textContent = [...me.full_name][0]?.toUpperCase() ?? '';
  $('scope-note').textContent = superAdmin
    ? `Signed in as ${me.full_name}, Super Admin. You manage every account; you never see what is inside a place.`
    : `Signed in as ${me.full_name}, Admin. You manage User accounts and answer their reports; you never see what is inside a place.`;
  $('events-title').textContent = superAdmin ? 'Recent account actions' : 'Your recent account actions';
  mayManage = true;
  tabFromAddress();
  await loadAll();
})().catch((error) => showMessage(error.message, true));
