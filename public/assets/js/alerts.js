'use strict';

// Alerts page (FR-14): the alerts in groups, one kind in one room ("Unusual use: 14 devices in Lab 4"), newest first.
// A group opens to its alerts; filter by unread and by kind; mark a group or everything read.
const $ = (id) => document.getElementById(id);
const ROLE_NAMES = { SUPER_ADMIN: 'Super Admin', ADMIN: 'Admin', USER: 'User' };
const SEVERITY_NAMES = { INFO: 'Info', WARNING: 'Warning', CRITICAL: 'Critical' };

let filter = 'all';
let groups = []; // drawn so far
let answer = null; // the last answer: the counts and the kinds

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

// SCRUM-122: what happened to an after-hours alert. The buttons to answer one are at the top of the page.
function answerText(alert) {
  const by = alert.answered_by ? ` by ${alert.answered_by}` : '';
  switch (alert.action_status) {
    case 'PENDING':
      return alert.deadline
        ? `Waiting for an answer: it switches off at ${Format.time(alert.deadline)} unless someone keeps it on.`
        : 'Waiting for an answer: Keep on or Turn off at the top of this page.';
    case 'KEPT_ON': return `Kept on until ${Format.dateTime(alert.keep_until, 'later')}${by}.`;
    case 'TURNED_OFF': return `Turned off${by}.`;
    case 'AUTO_OFF': return 'Switched off: nobody answered in time.';
    case 'RESOLVED': return 'No longer needed: switched off or back in working hours.';
    default: return '';
  }
}

const PAGE = 10; // groups drawn at a time
const ITEMS = 50; // alerts of one opened group read at a time
const MOST = 200; // the server's limit for one answer
const key = (group) => `${group.type}:${group.zone_id ?? ''}`;
const items = new Map(); // the alerts of each opened group, by its key: { list, more }

// Groups already drawn once, by their newest alert: a group that gets a new one later slides in; a redraw (filter,
// mark read) or the first load animates nothing.
let drawnIds = null;

function itemRow(alert) {
  const li = el('li', alert.is_read ? 'read' : '');
  li.append(el('p', 'alert-message', alert.message));
  const answer = answerText(alert);
  if (answer) li.append(el('p', 'alert-answer', answer));
  li.append(el('p', 'alert-meta muted', Format.dateTime(alert.sim_time ?? alert.created_at) + (alert.is_read ? '' : ' · Unread')));
  return li;
}

function itemsUrl(group, before) {
  const query = new URLSearchParams({ view: 'group', type: group.type, limit: ITEMS });
  if (group.zone_id !== null) query.set('zone_id', group.zone_id);
  if (before) query.set('before', before);
  if (filter === 'unread') query.set('unread', 1);
  return `api/alerts.php?${query}`;
}

async function readItems(group) {
  const have = items.get(key(group))?.list ?? [];
  const next = await Api.get(itemsUrl(group, have.at(-1)?.id));
  items.set(key(group), { list: [...have, ...next], more: next.length === ITEMS });
}

function row(group) {
  const fresh = drawnIds !== null && !drawnIds.has(group.latest_id);
  const title = NavAlerts.title(group);
  const li = el('li', `alert-row${group.unread === 0 ? ' read' : ''}${fresh ? ' is-new' : ''}`);
  const badge = el('span', `badge sev-${group.severity.toLowerCase()}`, (SEVERITY_NAMES[group.severity] || group.severity).toUpperCase());
  const body = el('div', 'alert-body');
  body.append(el('p', 'alert-message', title));
  const meta = [];
  if (title === group.message) meta.push(NavAlerts.kind(group.type));
  if (group.room) meta.push([group.room, group.site].filter(Boolean).join(', '));
  meta.push(Format.dateTime(group.sim_time ?? group.created_at));
  if (group.unread > 0) meta.push(group.alerts === 1 ? 'Unread' : `${group.unread} of ${group.alerts} unread`);
  // Each part stays on one line, so a date never breaks in the middle.
  const metaLine = el('p', 'alert-meta muted');
  meta.forEach((text, i) => metaLine.append(...(i > 0 ? [' · '] : []), el('span', text.length < 30 ? 'nowrap' : '', text)));
  body.append(metaLine);

  const shown = items.get(key(group));
  if (group.alerts > 1 || group.type === 'AFTER_HOURS') {
    const open = el('button', 'link-button alert-open', shown ? 'Hide' : (group.alerts === 1 ? 'Show the answer' : `Show all ${group.alerts}`));
    open.type = 'button';
    open.setAttribute('aria-expanded', String(Boolean(shown)));
    open.setAttribute('aria-label', `${open.textContent}: ${title}`);
    open.addEventListener('click', () => attempt(open, async () => {
      if (!items.delete(key(group))) await readItems(group);
      redraw(group, '.alert-open');
    }));
    body.append(open);
  }
  if (shown) {
    const list = el('ul', 'alert-items');
    list.append(...shown.list.map(itemRow));
    body.append(list);
    if (shown.more) {
      const more = el('button', 'link-button alert-older', 'Show older ones');
      more.type = 'button';
      more.addEventListener('click', () => attempt(more, async () => {
        await readItems(group);
        redraw(group, '.alert-older, .alert-open');
      }));
      body.append(more);
    }
  }
  li.append(badge, body);
  if (group.unread > 0) {
    const button = el('button', 'secondary owner-only', group.alerts === 1 ? 'Mark as read' : 'Mark this group as read');
    button.type = 'button';
    button.setAttribute('aria-label', `${button.textContent}: ${title}`);
    // latest_id: an alert that came after this page was drawn stays unread.
    button.addEventListener('click', () => markRead({ group: { type: group.type, zone_id: group.zone_id, latest_id: group.latest_id } }, button));
    li.append(button);
  }
  li.dataset.key = key(group);
  return li;
}

const rowOf = (group) => [...$('alert-list').children].find((li) => li.dataset.key === key(group));

// Only this row, so the rest of the page keeps its place; the keyboard stays on the button that was pressed.
function redraw(group, focus) {
  rowOf(group)?.replaceWith(row(group));
  rowOf(group)?.querySelector(focus)?.focus();
}

function render() {
  const { unread_groups: unread, unread_alerts: unreadAlerts, total, types } = answer;
  $('unread-count').textContent = unread === 0 ? '0 unread alerts'
    : `${unread} ${unread === 1 ? 'group' : 'groups'} of unread alerts (${unreadAlerts.toLocaleString('en-US')} ${unreadAlerts === 1 ? 'alert' : 'alerts'})`;
  $('mark-all').disabled = unread === 0;
  NavAlerts.set(unread);
  const kinds = [...new Set([...types, ...($('kind').value ? [$('kind').value] : [])])];
  const choice = $('kind').value;
  $('kind').replaceChildren(new Option('All kinds', ''), ...kinds.map((t) => new Option(NavAlerts.kind(t), t, false, t === choice)));
  $('kind').parentElement.hidden = kinds.length < 2 && choice === ''; // one kind, or none: nothing to choose
  $('alert-list').replaceChildren(...groups.map(row));
  drawnIds = new Set([...(drawnIds ?? []), ...groups.map((g) => g.latest_id)]);
  $('more').hidden = groups.length >= total;
  $('more').textContent = `Show more (${total - groups.length} left)`;
  $('empty').textContent = filter === 'unread' ? 'No unread alerts.' : 'No alerts yet.';
  $('empty').hidden = groups.length > 0;
  $('alerts-body').hidden = false;
}

function groupsUrl(limit, offset) {
  const query = new URLSearchParams({ view: 'groups', limit, offset });
  if (filter === 'unread') query.set('unread', 1);
  if ($('kind').value) query.set('type', $('kind').value);
  return `api/alerts.php?${query}`;
}

// The same number of groups as before, from the top; an opened group that has changed is read again.
let asked = 0;
async function load() {
  const mine = ++asked;
  const next = await Api.get(groupsUrl(Math.min(MOST, Math.max(PAGE, groups.length)), 0));
  if (mine !== asked) return; // another filter was chosen meanwhile
  answer = next;
  groups = next.groups;
  const open = groups.filter((g) => items.has(key(g)));
  items.clear();
  await Promise.all(open.map(readItems));
  if (mine === asked) render();
}

async function loadMore() {
  const next = await Api.get(groupsUrl(PAGE, groups.length));
  const have = new Set(groups.map(key));
  const added = next.groups.filter((g) => !have.has(key(g))); // a new alert may have moved the list on
  answer = next;
  groups = [...groups, ...added];
  drawnIds = new Set([...drawnIds, ...added.map((g) => g.latest_id)]);
  render();
  $('alert-list').children[groups.length - added.length]?.querySelector('button')?.focus();
}

async function attempt(button, work) {
  button.disabled = true;
  try {
    await work();
    showMessage('', false);
  } catch (error) {
    showMessage(error.message, true);
  }
  button.disabled = false;
}

async function markRead(body, button) {
  const at = [...$('alert-list').children].indexOf(button.closest('.alert-row'));
  await attempt(button, async () => {
    await Api.post('api/alerts.php', body);
    await load();
    // The pressed button is gone: go on to the next one, not back to the top of the page.
    if (at >= 0 && !button.isConnected) ([...$('alert-list').querySelectorAll('.alert-row > button')].find((b) => [...$('alert-list').children].indexOf(b.parentElement) >= at) ?? $('mark-all')).focus();
  });
  if (answer) $('mark-all').disabled = answer.unread_groups === 0;
}

function choose() {
  groups = [];
  items.clear();
  load().catch((error) => showMessage(error.message, true));
}

document.querySelectorAll('#filters button').forEach((button) => {
  button.addEventListener('click', () => {
    filter = button.dataset.filter;
    document.querySelectorAll('#filters button').forEach((b) => b.setAttribute('aria-pressed', String(b === button)));
    choose();
  });
});
$('kind').addEventListener('change', choose);
$('more').addEventListener('click', (event) => attempt(event.currentTarget, loadMore));
$('mark-all').addEventListener('click', (event) => markRead({ all: true }, event.currentTarget));
$('refresh').addEventListener('click', () => load().then(() => showMessage('', false)).catch((error) => showMessage(error.message, true)));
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

// SCRUM-122: an answered after-hours question joins the list here.
document.addEventListener('ecosync:after-hours-answered', () => load().catch((error) => showMessage(error.message, true)));
