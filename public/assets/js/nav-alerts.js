'use strict';

// Fills the count on the Alerts link in the main nav. Load after api.js. It counts what a person has to look at: the
// groups of unread alerts (one kind in one room), and one more while after-hours questions wait for an answer.
// NavAlerts.set(n) lets the alerts page update the groups without another request.
// SCRUM-122: also shows the unanswered after-hours alerts with Turn off and Keep on, and sends a browser
// notification for a new one while the page is open (once the user allows it). After an answer it fires
// "ecosync:after-hours-answered" so the page reloads.
// It is one slim line ("N devices still on after working hours · Review"); Review opens the list. More than a few
// questions are grouped by floor and room, closed, and one button answers a whole floor or room. On the Alerts page
// it is a part of the page and starts open, unless it was hidden there in this browser tab. On other pages it covers
// the page, so it starts closed and Escape closes it.
// Report a problem: when the EcoSync team answers a report, its link shows a number and every other page a one-line
// notice, until the User opens that page.
// The notices sit in a dock at the bottom of the window, over the page: they come after the page is drawn, and
// at its top they pushed everything down.
// The bell in the header counts both and lists them: the EcoSync team's announcements, answered reports, then
// the newest unread alerts. Pressing one opens it in full in a window; the page behind it stays.
// The Super Admin and Admins have no alerts; their bell lists the open problem reports and the accounts waiting for
// approval, on the account panel and My account, and asks again every 20 seconds.
const NavAlerts = (() => {
  const POLL_MS = 60 * 1000;
  const NOTIFIED_KEY = 'ecosync-after-hours-notified';
  const OPEN_KEY = 'ecosync-after-hours-open';
  // Cloudflare Pages serves alerts.html as /alerts (308), so the extension is optional.
  const onAlertsPage = () => /(^|\/)alerts(\.html)?$/.test(window.location.pathname);

  let listOpen = onAlertsPage() && sessionStorage.getItem(OPEN_KEY) !== '0';

  // What each kind of alert is called on screen.
  const KINDS = {
    OVER_RATED: 'Over its rated power',
    LONG_RUNTIME: 'On for a long time',
    EMPTY_ZONE: 'On in an empty room',
    AFTER_HOURS: 'On after working hours',
    SAFETY_BLOCKED: 'Rule stopped at a safety-critical device',
    API_DOWN: 'Outside data not available',
    DEVICE_UNREACHABLE: 'Real device did not answer',
    SENSOR_SILENT: 'Sensor is quiet',
    ANOMALY: 'Unusual use',
  };
  const kind = (type) => KINDS[type] ?? 'Other';

  // One group of alerts (api/alerts.php?view=groups) in words: "Unusual use: 14 devices in Lab 4". The alerts of one
  // device speak for themselves.
  const title = (group) => (group.devices > 1 ? `${kind(group.type)}: ${group.devices} devices in ${group.room}` : group.message);

  let groups = [];
  let waiting = []; // the after-hours questions
  let reports = [];
  let announcements = [];
  let budget = null; // the warning about the User's own monthly budget
  let team = null; // a manager's news: { pending, reports }
  const TEAM_POLL_MS = 20 * 1000;
  let alertCount = 0;
  let reportCount = 0;
  const BELL_ALERTS = 5; // the newest groups; the Alerts page has them all

  function bellItem(href, title, text) {
    const li = node('li');
    const link = node('a', 'bell-item');
    link.href = href;
    link.append(node('strong', '', title), node('span', '', text));
    li.append(link);
    return li;
  }

  // A notification that opens in a window with everything it says, instead of leaving the page.
  function noticeItem(title, text, open) {
    const li = node('li');
    const press = node('button', 'bell-item');
    press.type = 'button';
    press.setAttribute('aria-haspopup', 'dialog');
    press.append(node('strong', '', title), node('span', '', text));
    press.addEventListener('click', open);
    li.append(press);
    return li;
  }

  // more: { href, text } of the page where the user can act on it.
  function openNotice(title, about, body, more) {
    const bell = document.getElementById('bell');
    document.getElementById('bell-list').hidden = true;
    bell.setAttribute('aria-expanded', 'false');
    const dialog = node('dialog', 'schedule-dialog notice-dialog');
    dialog.setAttribute('aria-labelledby', 'notice-title');
    const box = node('div', 'card-form');
    const heading = node('h2', '', title);
    heading.id = 'notice-title';
    const actions = node('div', 'row-actions');
    if (more) {
      const link = node('a', 'button', more.text);
      link.href = more.href;
      link.addEventListener('click', () => dialog.close()); // the link may lead to a part of this same page
      actions.append(link);
    }
    const close = node('button', 'secondary', 'Close');
    close.type = 'button';
    close.addEventListener('click', () => dialog.close());
    actions.append(close);
    box.append(heading, ...(about ? [node('p', 'muted', about)] : []), ...body, actions);
    dialog.append(box);
    dialog.addEventListener('click', (event) => { if (event.target === dialog) dialog.close(); }); // beside the window
    dialog.addEventListener('close', () => {
      dialog.remove();
      bell.focus();
    });
    document.body.append(dialog);
    dialog.showModal();
    return dialog;
  }

  const NOTICE_ALERTS = 20;

  // Every unread alert of the group, not only its newest one.
  async function openAlerts(group) {
    const list = node('ul', 'event-list');
    list.append(node('li', '', group.message));
    const about = [[group.room, group.site].filter(Boolean).join(', '), group.unread > 1 ? `${group.unread} unread alerts` : null, group.sim_time ? Format.dateTime(group.sim_time) : null].filter(Boolean).join(' · ');
    openNotice(kind(group.type), about, [list], { href: 'alerts.html', text: 'Open Alerts' });
    if (group.unread < 2) return;
    const query = new URLSearchParams({ view: 'group', type: group.type, unread: '1', limit: String(NOTICE_ALERTS) });
    if (group.zone_id !== null) query.set('zone_id', String(group.zone_id));
    const alerts = await Api.get(`api/alerts.php?${query}`).catch(() => []); // offline: the newest one stays
    if (alerts.length === 0) return;
    list.replaceChildren(...alerts.map((a) => node('li', '', a.sim_time ? `${Format.dateTime(a.sim_time)}: ${a.message}` : a.message)));
    if (group.unread > alerts.length) list.append(node('li', 'muted', `and ${group.unread - alerts.length} older ones`));
  }

  function openReport(report) {
    const body = [node('p', 'report-message', report.message)];
    if (report.reply) body.push(node('p', 'muted', `Reply from ${report.replied_by ?? 'the EcoSync team'}`), node('p', 'report-message', report.reply));
    openNotice(report.subject, report.status === 'RESOLVED' ? 'Your report, resolved' : 'Your report', body, { href: 'problems.html', text: 'Open my reports' });
  }

  function teamItems() {
    const items = team.reports.map((r) => noticeItem(`Report from ${r.user_name}`, r.subject,
      () => openNotice(r.subject, `${r.user_name}, ${Format.dateTime(r.created_at)}`, [node('p', 'report-message', r.message)], { href: 'users.html#reports', text: 'Answer it' })));
    if (team.pending > 0) {
      items.unshift(bellItem('users.html#approvals', 'Waiting for approval', team.pending === 1 ? '1 new account' : `${team.pending} new accounts`));
    }
    return [...newsItems(), ...items];
  }

  const newsItems = () => announcements.map((a) => noticeItem('From the EcoSync team', a.message,
    () => openNotice('From the EcoSync team', Format.dateTime(a.created_at), [node('p', 'report-message', a.message)])));

  function renderBellList() {
    if (team !== null) {
      const list = node('ul');
      list.append(...teamItems());
      document.getElementById('bell-list').replaceChildren(node('h2', '', 'Notifications'), list.children.length ? list : node('p', 'muted', 'Nothing new.'));
      return;
    }
    const items = newsItems();
    items.push(...reports.map((r) => noticeItem(r.reply ? 'Your report was answered' : 'Your report was updated', r.subject, () => openReport(r))));
    if (budget !== null) {
      const month = new Date(`${budget.month}-15T12:00:00`).toLocaleDateString('en-GB', { month: 'long' });
      items.push(bellItem('monthly.html#budget', budget.level === 100 ? 'Your monthly budget is used up' : `${budget.level}% of your monthly budget is used`,
        `${month}, budget BDT ${budget.budget_bdt.toLocaleString('en-US')}. See how the month may end.`));
    }
    if (waiting.length > 0) items.push(bellItem('alerts.html', 'Turn off or keep on?', waitingText()));
    groups.slice(0, BELL_ALERTS).forEach((g) => items.push(noticeItem(g.sim_time ? `Alert, ${Format.dateTime(g.sim_time)}` : 'Alert', title(g), () => openAlerts(g))));
    const list = node('ul');
    list.append(...items);
    const parts = [node('h2', '', 'Notifications'), items.length ? list : node('p', 'muted', 'Nothing new.')];
    if (alertCount > BELL_ALERTS) {
      const all = node('a', 'bell-all', `See all ${alertCount} groups of alerts`);
      all.href = 'alerts.html';
      parts.push(all);
    }
    document.getElementById('bell-list').replaceChildren(...parts);
  }

  function updateBell() {
    const bell = document.getElementById('bell');
    if (!bell) return;
    const total = team !== null ? team.reports.length + team.pending + announcements.filter((a) => a.unread).length
      : alertCount + (waiting.length > 0 ? 1 : 0) + (budget?.unread ? 1 : 0) + reportCount + announcements.filter((a) => a.unread).length;
    const count = document.getElementById('bell-count');
    count.textContent = total > 99 ? '99+' : String(total);
    count.hidden = total === 0;
    bell.setAttribute('aria-label', total === 0 ? 'Notifications' : `Notifications, ${count.textContent} new`);
    // An open list keeps still, so a link never moves from under the pointer; it is new again on the next opening.
    if (document.getElementById('bell-list').hidden) renderBellList();
  }

  function bellEvents() {
    const bell = document.getElementById('bell');
    const list = document.getElementById('bell-list');
    if (!bell) return;
    const show = (open) => {
      if (open) renderBellList();
      list.hidden = !open;
      bell.setAttribute('aria-expanded', String(open));
      if (open) newsSeen();
    };
    bell.addEventListener('click', () => show(list.hidden));
    document.addEventListener('click', (event) => {
      if (!list.hidden && !list.contains(event.target) && !bell.contains(event.target)) show(false);
    });
    document.addEventListener('keydown', (event) => {
      if (event.key !== 'Escape' || list.hidden) return;
      show(false);
      bell.focus();
    });
    updateBell();
  }

  const waitingText = () => (waiting.length === 1 ? '1 device still on after working hours' : `${waiting.length} devices still on after working hours`);

  function set(unreadGroups) {
    alertCount = unreadGroups;
    if (unreadGroups === 0) groups = [];
    updateBell();
    const count = alertCount + (waiting.length > 0 ? 1 : 0);
    const badge = document.getElementById('alerts-count');
    if (!badge) return;
    // The badge ticks once when the count changes after the first fill (motion: a real new alert).
    if (badge.dataset.count !== undefined && badge.dataset.count !== String(count) && count > 0) {
      badge.classList.remove('ticked');
      void badge.offsetWidth;
      badge.classList.add('ticked');
    }
    badge.dataset.count = String(count);
    badge.textContent = String(count);
    badge.hidden = count === 0;
    const parts = [];
    if (alertCount > 0) parts.push(alertCount === 1 ? '1 group of unread alerts' : `${alertCount} groups of unread alerts`);
    if (waiting.length > 0) parts.push(waitingText());
    badge.title = parts.join(', ');
    badge.setAttribute('aria-label', parts.join(', '));
  }

  function node(tag, className, text) {
    const n = document.createElement(tag);
    if (className) n.className = className;
    if (text !== undefined) n.textContent = text; // never innerHTML: messages carry device names
    return n;
  }

  const hhmm = (t) => (t ? t.slice(11, 16) : '');

  // Fixed at the bottom of the window. In the document it comes before the page's content, so it is found early.
  function dock() {
    let box = document.getElementById('notices');
    if (box) return box;
    const main = document.querySelector('main');
    if (!main) return null;
    box = node('aside', 'notices');
    box.id = 'notices';
    box.setAttribute('aria-label', 'Notices');
    main.before(box);
    return box;
  }

  function banner() {
    let box = document.getElementById('after-hours-banner');
    if (box) return box;
    const place = dock();
    if (!place) return null;
    box = node('section', 'after-hours-banner');
    box.id = 'after-hours-banner';
    box.setAttribute('aria-label', 'Devices on after working hours');
    box.hidden = true;
    place.append(box);
    return box;
  }

  function laterThan(simTime, hours) {
    const h = (Number(simTime.slice(11, 13)) + hours) % 24;
    return `${String(h).padStart(2, '0')}:${simTime.slice(14, 16)}`;
  }

  // After an answer the list is drawn again: a keyboard user stays at it instead of falling back to the page's top.
  async function answered(detail) {
    document.dispatchEvent(new CustomEvent('ecosync:after-hours-answered', { detail }));
    justAnswered = true;
    await refresh();
    if (document.activeElement === document.body) document.querySelector('.after-hours-toggle')?.focus();
  }

  async function answer(item, body, buttons, status) {
    buttons.forEach((b) => { b.disabled = true; });
    status.textContent = '';
    try {
      const done = await Api.post('api/after-hours.php', { alert_id: item.id, ...body });
      result = done.keep_until ? `${item.device} stays on until ${Format.dateTime(done.keep_until)}.` : `${item.device} is off.`;
      await answered({ id: item.id });
    } catch (error) {
      status.textContent = error.message;
      buttons.forEach((b) => { b.disabled = false; });
    }
  }

  // One button for every question of a floor or a room. The server leaves safety-critical devices on and names them.
  let result = ''; // what the last answer did
  let justAnswered = false; // and it has not been shown yet
  function resultText(done, name) {
    const parts = [];
    if (done.turned_off > 0) parts.push(`${name}: ${done.turned_off} ${done.turned_off === 1 ? 'device' : 'devices'} turned off.`);
    if (done.kept_on > 0) parts.push(`${name}: ${done.kept_on} ${done.kept_on === 1 ? 'device stays' : 'devices stay'} on until ${Format.dateTime(done.keep_until)}.`);
    if (done.left_on.length > 0) {
      parts.push(`Still on: ${done.left_on.map((d) => `${d.device} in ${d.room} (${d.reason.replace(/\.$/, '')})`).join('; ')}.`);
    }
    return parts.join(' ') || `${name}: nothing was waiting any more.`;
  }

  function answerAll(where, name, thing, items) {
    const row = node('div', 'after-hours-actions');
    const status = node('p', 'form-message');
    status.setAttribute('role', 'alert');
    const off = node('button', '', `Turn off all ${thing}`);
    off.type = 'button';
    off.setAttribute('aria-label', `Turn off all ${thing}: ${name}`);
    const keep = node('button', 'secondary', 'Keep all on');
    keep.type = 'button';
    keep.setAttribute('aria-label', `Keep all on: ${name}, until working hours start again`);
    const upTo = Math.max(...items.map((i) => i.id)); // never one that came after this list was drawn
    const send = async (body) => {
      off.disabled = keep.disabled = true;
      status.textContent = '';
      try {
        result = resultText(await Api.post('api/after-hours.php', { ...where, ...body, up_to: upTo }), name);
        await answered({});
      } catch (error) {
        status.textContent = error.message;
        off.disabled = keep.disabled = false;
      }
    };
    off.addEventListener('click', () => {
      if (window.confirm(`Turn off ${items.length} ${items.length === 1 ? 'device' : 'devices'}: ${name}? Safety-critical devices stay on.`)) send({ action: 'TURN_OFF' });
    });
    keep.addEventListener('click', () => send({ action: 'KEEP_ON', until: 'TOMORROW' }));
    row.append(off, keep);
    return [row, status];
  }

  const FLAT = 5; // up to this many questions are listed as they are
  const opened = new Set(); // the floors and rooms that are open, kept when the list is drawn again

  function part(key, name, about, content) {
    const box = node('details', 'after-hours-part');
    box.open = opened.has(key);
    box.addEventListener('toggle', () => { if (box.open) opened.add(key); else opened.delete(key); });
    const head = node('summary');
    head.append(node('strong', '', name), ' ', node('span', 'muted', about));
    box.append(head, ...content);
    return box;
  }

  function groupBy(items, key) {
    const out = new Map();
    items.forEach((i) => out.set(key(i), [...(out.get(key(i)) ?? []), i]));
    return [...out.values()];
  }

  const devicesText = (n) => (n === 1 ? '1 device' : `${n} devices`);

  function roomNode(items) {
    const room = items[0];
    const list = node('ul', 'after-hours-list');
    list.append(...items.map(itemNode));
    return part(`room-${room.zone_id}`, room.zone, devicesText(items.length),
      [...(items.length > 1 ? answerAll({ zone_id: room.zone_id }, room.zone, 'in this room', items) : []), list]);
  }

  // "3" is said as "Floor 3"; a floor with a name of its own ("Ground floor", "Roof") as it is.
  const floorName = (item) => (/^-?\d+$/.test(item.floor) ? `Floor ${item.floor}` : item.floor || 'Other rooms');

  function floorNodes(items) {
    const places = new Set(items.map((i) => i.site)).size;
    const natural = (a, b) => a.localeCompare(b, 'en', { numeric: true });
    return groupBy(items, (i) => i.floor_id ?? `${i.site}/${i.floor}`)
      .sort(([a], [b]) => natural(a.site, b.site) || a.floor_order - b.floor_order || natural(a.floor, b.floor))
      .map((all) => {
        const rooms = groupBy(all, (i) => i.zone_id).sort(([a], [b]) => natural(a.zone, b.zone));
        const name = floorName(all[0]) + (places > 1 ? `, ${all[0].site}` : '');
        const li = node('li', 'after-hours-item after-hours-floor');
        li.append(part(`floor-${all[0].floor_id ?? name}`, name, `${devicesText(all.length)} in ${rooms.length === 1 ? '1 room' : `${rooms.length} rooms`}`, [
          ...(all[0].floor_id === null ? [] : answerAll({ floor_id: all[0].floor_id }, name, 'on this floor', all)),
          ...rooms.map(roomNode),
        ]));
        return li;
      });
  }

  function itemNode(item) {
    const li = node('li', 'after-hours-item');
    li.append(node('p', 'after-hours-text', item.message));
    const where = [item.zone, item.site].filter(Boolean).join(', ');
    const note = item.deadline
      ? `${where}. It switches off at ${hhmm(item.deadline)} unless someone keeps it on.`
      : `${where}.`;
    li.append(node('p', 'muted after-hours-note', note));

    const actions = node('div', 'after-hours-actions');
    const status = node('p', 'form-message');
    status.setAttribute('role', 'alert');
    const off = node('button', '', 'Turn off');
    off.type = 'button';
    off.setAttribute('aria-label', `Turn off ${item.device}`); // starts with the visible words (WCAG 2.5.3)
    const timeId = `keep-until-${item.id}`;
    const label = node('label', 'after-hours-until', 'Keep on until');
    label.htmlFor = timeId;
    const time = node('input');
    time.type = 'time';
    time.id = timeId;
    time.value = item.suggested_until || (item.sim_time ? laterThan(item.sim_time, 2) : '21:00');
    const keep = node('button', 'secondary', 'Keep on');
    keep.type = 'button';
    keep.setAttribute('aria-label', `Keep on: ${item.device}, until the chosen time`);
    const tomorrow = node('button', 'secondary', 'Until tomorrow');
    tomorrow.type = 'button';
    tomorrow.setAttribute('aria-label', `Until tomorrow: keep ${item.device} on until working hours start again`);
    const buttons = [off, keep, tomorrow];
    off.addEventListener('click', () => answer(item, { action: 'TURN_OFF' }, buttons, status));
    keep.addEventListener('click', () => {
      if (!time.value) { status.textContent = 'Choose a time first.'; return; }
      answer(item, { action: 'KEEP_ON', until: time.value }, buttons, status);
    });
    tomorrow.addEventListener('click', () => answer(item, { action: 'KEEP_ON', until: 'TOMORROW' }, buttons, status));
    actions.append(off, label, time, keep, tomorrow);
    li.append(actions, status);
    return li;
  }

  function permissionButton() {
    if (!('Notification' in window) || Notification.permission !== 'default') return null;
    const b = node('button', 'link-button', 'Get a browser notification for the next one');
    b.type = 'button';
    b.addEventListener('click', async () => {
      await Notification.requestPermission();
      b.remove();
    });
    return b;
  }

  function notify(items) {
    if (!('Notification' in window) || Notification.permission !== 'granted') return;
    let seen;
    try { seen = new Set(JSON.parse(sessionStorage.getItem(NOTIFIED_KEY) ?? '[]')); } catch { seen = new Set(); }
    items.filter((i) => !seen.has(i.id)).forEach((i) => {
      try {
        // eslint-disable-next-line no-new
        new Notification('EcoSync: still on after hours', { body: i.message, tag: `ecosync-after-hours-${i.id}` });
      } catch { /* some browsers allow notifications only from a service worker */ }
      seen.add(i.id);
    });
    sessionStorage.setItem(NOTIFIED_KEY, JSON.stringify([...seen].slice(-200)));
  }

  function clearBanner(box) {
    box.hidden = true;
    box.classList.remove('open');
    box.replaceChildren();
    result = '';
  }

  function resultNode() {
    const done = node('p', 'after-hours-result', result);
    done.id = 'after-hours-result';
    done.setAttribute('role', 'status');
    return done;
  }

  // The last question was answered: what it did stays until a later check, and as long as the keyboard is in it.
  function renderDone(box) {
    const close = node('button', 'secondary after-hours-toggle', 'Close');
    close.type = 'button';
    close.addEventListener('click', () => {
      clearBanner(box);
      document.getElementById('main')?.focus({ preventScroll: true });
    });
    const head = node('div', 'after-hours-head');
    const tools = node('div', 'after-hours-tools');
    tools.append(close);
    head.append(resultNode(), tools);
    box.classList.remove('open');
    box.replaceChildren(head);
    box.hidden = false;
    if (document.activeElement === document.body) close.focus();
  }

  function renderBanner(items) {
    const box = banner();
    if (!box) return;
    const wasAnswered = justAnswered;
    justAnswered = false;
    if (items.length === 0) {
      box.dataset.ids = '';
      if (wasAnswered) renderDone(box);
      else if (box.querySelector('#after-hours-list') || !box.contains(document.activeElement)) clearBanner(box);
      return;
    }
    // Keep a typed time and the open or closed list when the same alerts come back on the next poll.
    const same = box.dataset.ids === items.map((i) => i.id).join(',') && result === (document.getElementById('after-hours-result')?.textContent ?? '');
    if (!same) {
      const head = node('div', 'after-hours-head');
      head.append(node('h2', '', waitingText()));
      const list = node('ul', 'after-hours-list');
      list.id = 'after-hours-list';
      list.append(...(items.length > FLAT ? floorNodes(items) : items.map(itemNode)));
      const toggle = node('button', 'secondary after-hours-toggle');
      toggle.type = 'button';
      toggle.setAttribute('aria-controls', list.id);
      const show = (open) => {
        list.hidden = !open;
        box.classList.toggle('open', open);
        toggle.setAttribute('aria-expanded', String(open));
        toggle.textContent = open ? 'Hide' : 'Review';
      };
      toggle.addEventListener('click', () => {
        listOpen = list.hidden;
        if (onAlertsPage()) sessionStorage.setItem(OPEN_KEY, listOpen ? '1' : '0');
        show(listOpen);
      });
      show(listOpen);
      const tools = node('div', 'after-hours-tools');
      tools.append(toggle);
      head.append(tools);
      // The offer of a browser notification lives inside the list, so the bar stays one line.
      const ask = permissionButton();
      if (ask) {
        const perm = node('li', 'after-hours-perm');
        perm.append(ask);
        list.append(perm);
      }
      box.replaceChildren(head, resultNode(), list);
      box.dataset.ids = items.map((i) => i.id).join(',');
    }
    box.hidden = false;
    notify(items);
  }

  const onProblemsPage = () => /(^|\/)problems(\.html)?$/.test(window.location.pathname);

  function setReportNews(count) {
    reportCount = count;
    if (count === 0) reports = [];
    updateBell();
    const link = document.getElementById('problems-link');
    if (link) {
      let badge = document.getElementById('report-news-count');
      if (!badge) {
        badge = node('span', 'badge count');
        badge.id = 'report-news-count';
        link.append(' ', badge);
      }
      badge.textContent = String(count);
      badge.setAttribute('aria-label', `${count} answered`);
      badge.hidden = count === 0;
    }
    const place = dock();
    let bar = document.getElementById('report-news');
    if (count === 0 || onProblemsPage() || !place) {
      if (bar) bar.remove();
      return;
    }
    if (!bar) {
      bar = node('p', 'report-news');
      bar.id = 'report-news';
      bar.setAttribute('role', 'status');
      place.append(bar);
    }
    const text = count === 1 ? 'The EcoSync team answered your problem report.' : `The EcoSync team answered ${count} of your problem reports.`;
    if (bar.dataset.text === text) return; // do not announce the same thing on every poll
    bar.dataset.text = text;
    const open = node('a', '', 'Read the answer');
    open.href = 'problems.html';
    bar.replaceChildren(node('span', '', text), open);
  }

  // Answered reports and announcements (api/notifications.php). The recorded demo has neither, so no link either.
  async function refreshNews() {
    if (!document.getElementById('problems-link')) return;
    try {
      const news = await Api.get('api/notifications.php');
      announcements = news.announcements;
      budget = news.budget ?? null;
      if (onProblemsPage()) updateBell(); // that page shows the answers itself
      else {
        reports = news.reports;
        setReportNews(reports.length);
      }
    } catch {
      setReportNews(0); // signed out or an older server
    }
  }

  // Opening the bell shows the announcements and the budget warning in full, so they are not new any more.
  async function newsSeen() {
    const seen = {};
    if (announcements.some((a) => a.unread)) {
      seen.announcements_up_to = Math.max(...announcements.map((a) => a.id));
      announcements.forEach((a) => { a.unread = false; });
    }
    if (budget?.unread) {
      seen.budget_seen = budget.level;
      budget.unread = false;
    }
    if (Object.keys(seen).length === 0) return;
    updateBell();
    await Api.patch('api/notifications.php', seen).catch(() => {});
  }

  // The managers' news. When it changes, the account panel hears "ecosync:team-news" and loads its lists again.
  let teamSeen = null;
  async function refreshTeam(quiet = false) {
    try {
      const [counts, open, news] = await Promise.all([Api.get('api/users.php?view=counts'), Api.get('api/problems.php?status=OPEN'), Api.get('api/notifications.php')]);
      team = { pending: counts.pending, reports: open };
      announcements = news.announcements;
    } catch {
      return; // offline or signed out: keep what is shown
    }
    updateBell();
    const now = `${team.pending}:${team.reports.map((r) => r.id).join(',')}`;
    if (!quiet && teamSeen !== null && teamSeen !== now) document.dispatchEvent(new Event('ecosync:team-news'));
    teamSeen = now;
  }

  function startTeam() {
    // My account has the Users' menu: a manager gets one link there, Home. The panel's own tabs lead to the rest,
    // so no name stands on the page twice.
    if (!document.getElementById('home-link')) {
      const home = node('a', '', 'Home');
      home.id = 'home-link';
      home.href = 'users.html#overview';
      document.getElementById('users-link').before(home);
    }
    document.querySelector('.topbar').classList.add('team-nav'); // one link only: room for the full name
    team = { pending: 0, reports: [] };
    bellEvents();
    refreshTeam();
    setInterval(refreshTeam, TEAM_POLL_MS);
    document.addEventListener('visibilitychange', () => { if (document.visibilityState === 'visible') refreshTeam(); });
    document.getElementById('refresh').addEventListener('click', () => refreshTeam());
  }

  async function refresh() {
    let news;
    try {
      [news, waiting] = await Promise.all([
        Api.get(`api/alerts.php?view=groups&unread=1&limit=${BELL_ALERTS}`),
        Api.get('api/after-hours.php').catch(() => []), // no answer: no questions
      ]);
    } catch {
      // Not allowed (other roles) or offline: hide the link rather than show a stale number.
      const link = document.getElementById('alerts-link');
      if (link) link.hidden = true;
      return;
    }
    groups = news.groups;
    renderBanner(waiting);
    set(news.unread_groups);
  }

  document.addEventListener('DOMContentLoaded', async () => {
    // The account panel is the managers' own page; My account and What's new are shared with Users.
    const onUsers = /(^|\/)users(\.html)?$/.test(window.location.pathname);
    if (onUsers || /(^|\/)(account|whats-new)(\.html)?$/.test(window.location.pathname)) {
      const me = await Api.me().catch(() => null);
      if (!me || (onUsers && me.role === 'USER')) return;
      document.getElementById('bell').hidden = false;
      if (me.role !== 'USER') {
        startTeam();
        return;
      }
    }
    // Escape closes the list where it covers the page; an open bell list goes first.
    document.addEventListener('keydown', (event) => {
      if (event.key !== 'Escape' || !listOpen || onAlertsPage() || !document.getElementById('bell-list').hidden) return;
      const toggle = document.querySelector('.after-hours-toggle[aria-expanded="true"]');
      const inside = toggle?.closest('.after-hours-banner').contains(document.activeElement);
      toggle?.click();
      if (inside) toggle.focus();
    });
    bellEvents();
    refresh();
    refreshNews();
    setInterval(refresh, POLL_MS);
    setInterval(refreshNews, POLL_MS);
    document.getElementById('refresh')?.addEventListener('click', () => { refresh(); refreshNews(); });
  });
  return { set, refresh, refreshTeam, setReportNews, kind, title, dock };
})();
