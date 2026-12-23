'use strict';

// Fills the unread count on the Alerts link in the main nav. Load after api.js.
// NavAlerts.set(n) lets the alerts page update it without another request.
// SCRUM-122: also shows the unanswered after-hours alerts as a banner at the top of the page, with
// Turn off and Keep on, and sends a browser notification for a new one while the page is open (once
// the user allows it). After an answer it fires "ecosync:after-hours-answered" so the page reloads.
// The banner is one slim line ("N devices still on after working hours · Review"), so many alerts never push
// the page down; Review opens the list with Turn off and Keep on. The list is open on the Alerts page, and the
// choice to show or hide it is kept for the browser tab.
// Report a problem: when the EcoSync team answers a report, its link shows a number and every other page a one-line
// notice, until the User opens that page.
// The bell in the header counts both and lists them: the EcoSync team's announcements, answered reports, then
// the newest unread alerts.
// The Super Admin and Admins have no alerts; their bell lists the open problem reports and the accounts waiting for
// approval, on the account panel and My account, and asks again every 20 seconds.
const NavAlerts = (() => {
  const POLL_MS = 60 * 1000;
  const NOTIFIED_KEY = 'ecosync-after-hours-notified';
  const OPEN_KEY = 'ecosync-after-hours-open';
  // Cloudflare Pages serves alerts.html as /alerts (308), so the extension is optional.
  const onAlertsPage = () => /(^|\/)alerts(\.html)?$/.test(window.location.pathname);

  function isOpen() {
    const stored = sessionStorage.getItem(OPEN_KEY);
    return stored === null ? onAlertsPage() : stored === '1';
  }

  let alerts = [];
  let reports = [];
  let announcements = [];
  let team = null; // a manager's news: { pending, reports }
  const TEAM_POLL_MS = 20 * 1000;
  let alertCount = 0;
  let reportCount = 0;
  const BELL_ALERTS = 5; // the newest; the Alerts page has them all

  function bellItem(href, title, text) {
    const li = node('li');
    const link = node('a', 'bell-item');
    link.href = href;
    link.append(node('strong', '', title), node('span', '', text));
    li.append(link);
    return li;
  }

  function teamItems() {
    const items = team.reports.map((r) => bellItem('users.html#reports-title', `Report from ${r.user_name}`, r.subject));
    if (team.pending > 0) {
      items.unshift(bellItem('users.html#pending-title', 'Waiting for approval', team.pending === 1 ? '1 new account' : `${team.pending} new accounts`));
    }
    return items;
  }

  function renderBellList() {
    if (team !== null) {
      const list = node('ul');
      list.append(...teamItems());
      document.getElementById('bell-list').replaceChildren(node('h2', '', 'Notifications'), list.children.length ? list : node('p', 'muted', 'Nothing new.'));
      return;
    }
    const items = announcements.map((a) => {
      const li = node('li', 'bell-item');
      li.append(node('strong', '', 'From the EcoSync team'), node('span', '', a.message));
      return li;
    });
    items.push(...reports.map((r) => bellItem('problems.html', r.reply ? 'Your report was answered' : 'Your report was updated', r.subject)));
    alerts.slice(0, BELL_ALERTS).forEach((a) => items.push(bellItem('alerts.html', a.sim_time ? `Alert at ${hhmm(a.sim_time)}` : 'Alert', a.message)));
    const list = node('ul');
    list.append(...items);
    const parts = [node('h2', '', 'Notifications'), items.length ? list : node('p', 'muted', 'Nothing new.')];
    if (alertCount > BELL_ALERTS) {
      const all = node('a', 'bell-all', `See all ${alertCount === 200 ? '200 or more' : alertCount} alerts`);
      all.href = 'alerts.html';
      parts.push(all);
    }
    document.getElementById('bell-list').replaceChildren(...parts);
  }

  function updateBell() {
    const bell = document.getElementById('bell');
    if (!bell) return;
    const total = team !== null ? team.reports.length + team.pending
      : alertCount + reportCount + announcements.filter((a) => a.unread).length;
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
      if (open) announcementsSeen();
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

  function set(count) {
    alertCount = count;
    if (count === 0) alerts = [];
    updateBell();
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
    badge.setAttribute('aria-label', `${count} unread`);
  }

  function node(tag, className, text) {
    const n = document.createElement(tag);
    if (className) n.className = className;
    if (text !== undefined) n.textContent = text; // never innerHTML: messages carry device names
    return n;
  }

  const hhmm = (t) => (t ? t.slice(11, 16) : '');

  function banner() {
    let box = document.getElementById('after-hours-banner');
    if (box) return box;
    const main = document.querySelector('main');
    if (!main) return null;
    box = node('section', 'after-hours-banner');
    box.id = 'after-hours-banner';
    box.setAttribute('aria-label', 'Devices on after working hours');
    box.hidden = true;
    main.prepend(box);
    return box;
  }

  function laterThan(simTime, hours) {
    const h = (Number(simTime.slice(11, 13)) + hours) % 24;
    return `${String(h).padStart(2, '0')}:${simTime.slice(14, 16)}`;
  }

  async function answer(item, body, buttons, status) {
    buttons.forEach((b) => { b.disabled = true; });
    status.textContent = '';
    try {
      await Api.post('api/after-hours.php', { alert_id: item.id, ...body });
      document.dispatchEvent(new CustomEvent('ecosync:after-hours-answered', { detail: { id: item.id } }));
      await refresh();
    } catch (error) {
      status.textContent = error.message;
      buttons.forEach((b) => { b.disabled = false; });
    }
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
    time.value = item.sim_time ? laterThan(item.sim_time, 2) : '21:00';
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

  function renderBanner(items) {
    const box = banner();
    if (!box) return;
    if (items.length === 0) {
      box.hidden = true;
      box.replaceChildren();
      return;
    }
    // Keep a typed time and the open or closed list when the same alerts come back on the next poll.
    const same = box.dataset.ids === items.map((i) => i.id).join(',');
    if (!same) {
      const head = node('div', 'after-hours-head');
      head.append(node('h2', '', items.length === 1 ? '1 device still on after working hours' : `${items.length} devices still on after working hours`));
      const list = node('ul', 'after-hours-list');
      list.id = 'after-hours-list';
      list.append(...items.map(itemNode));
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
        const open = list.hidden;
        sessionStorage.setItem(OPEN_KEY, open ? '1' : '0');
        show(open);
      });
      show(isOpen());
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
      box.replaceChildren(head, list);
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
    const main = document.querySelector('main');
    let bar = document.getElementById('report-news');
    if (count === 0 || onProblemsPage() || !main) {
      if (bar) bar.remove();
      return;
    }
    if (!bar) {
      bar = node('p', 'report-news');
      bar.id = 'report-news';
      bar.setAttribute('role', 'status');
      main.prepend(bar);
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
      if (onProblemsPage()) updateBell(); // that page shows the answers itself
      else {
        reports = news.reports;
        setReportNews(reports.length);
      }
    } catch {
      setReportNews(0); // signed out or an older server
    }
  }

  // Opening the bell shows the announcements in full, so they are not new any more.
  async function announcementsSeen() {
    if (!announcements.some((a) => a.unread)) return;
    const upTo = Math.max(...announcements.map((a) => a.id));
    announcements.forEach((a) => { a.unread = false; });
    updateBell();
    await Api.patch('api/notifications.php', { announcements_up_to: upTo }).catch(() => {});
  }

  function navCount(id, count, words) {
    const badge = document.getElementById(id);
    if (!badge) return;
    badge.textContent = String(count);
    badge.setAttribute('aria-label', `${count} ${words}`);
    badge.hidden = count === 0;
  }

  // The managers' news. When it changes, the account panel hears "ecosync:team-news" and loads its lists again.
  let teamSeen = null;
  async function refreshTeam(quiet = false) {
    try {
      const [counts, open] = await Promise.all([Api.get('api/users.php?view=counts'), Api.get('api/problems.php?status=OPEN')]);
      team = { pending: counts.pending, reports: open };
    } catch {
      return; // offline or signed out: keep what is shown
    }
    updateBell();
    navCount('users-count', team.pending, 'waiting for approval');
    navCount('team-reports-count', team.reports.length, 'open');
    const now = `${team.pending}:${team.reports.map((r) => r.id).join(',')}`;
    if (!quiet && teamSeen !== null && teamSeen !== now) document.dispatchEvent(new Event('ecosync:team-news'));
    teamSeen = now;
  }

  function startTeam() {
    const link = node('a', '', 'Problem reports ');
    link.id = 'team-reports-link';
    link.href = 'users.html#reports-title';
    const count = node('span', 'badge count');
    count.id = 'team-reports-count';
    count.hidden = true;
    link.append(count);
    document.getElementById('users-link').after(link);
    document.querySelector('.topbar').classList.add('team-nav'); // two links only: room for the full name
    team = { pending: 0, reports: [] };
    bellEvents();
    refreshTeam();
    setInterval(refreshTeam, TEAM_POLL_MS);
    document.addEventListener('visibilitychange', () => { if (document.visibilityState === 'visible') refreshTeam(); });
    document.getElementById('refresh').addEventListener('click', () => refreshTeam());
  }

  async function refresh() {
    try {
      alerts = await Api.get('api/alerts.php?unread=1&limit=200');
      set(alerts.length);
    } catch {
      // Not allowed (other roles) or offline: hide the link rather than show a stale number.
      const link = document.getElementById('alerts-link');
      if (link) link.hidden = true;
      return;
    }
    try {
      renderBanner(await Api.get('api/after-hours.php'));
    } catch {
      renderBanner([]); // an older server, or the recorded demo: no banner
    }
  }

  document.addEventListener('DOMContentLoaded', async () => {
    // The account panel is the managers' own page, and My account the one they share with Users.
    const onUsers = /(^|\/)users(\.html)?$/.test(window.location.pathname);
    if (onUsers || /(^|\/)account(\.html)?$/.test(window.location.pathname)) {
      const me = await Api.me().catch(() => null);
      if (!me || (onUsers && me.role === 'USER')) return;
      document.getElementById('bell').hidden = false;
      if (me.role !== 'USER') {
        startTeam();
        return;
      }
    }
    bellEvents();
    refresh();
    refreshNews();
    setInterval(refresh, POLL_MS);
    setInterval(refreshNews, POLL_MS);
    document.getElementById('refresh')?.addEventListener('click', () => { refresh(); refreshNews(); });
  });
  return { set, refresh, refreshTeam, setReportNews };
})();
