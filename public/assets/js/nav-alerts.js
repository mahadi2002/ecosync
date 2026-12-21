'use strict';

// Fills the unread count on the Alerts link in the main nav. Load after api.js.
// NavAlerts.set(n) lets the alerts page update it without another request.
// SCRUM-122: also shows the unanswered after-hours alerts as a banner at the top of the page, with
// Turn off and Keep on, and sends a browser notification for a new one while the page is open (once
// the user allows it). After an answer it fires "ecosync:after-hours-answered" so the page reloads.
// The banner is one line with a Show button, so many alerts never push the page down; the list is open
// on the Alerts page, and the choice to show or hide it is kept for the browser tab.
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

  function set(count) {
    const badge = document.getElementById('alerts-count');
    if (!badge) return;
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
    off.setAttribute('aria-label', `Turn off ${item.device}`);
    const timeId = `keep-until-${item.id}`;
    const label = node('label', 'after-hours-until', 'Keep on until');
    label.htmlFor = timeId;
    const time = node('input');
    time.type = 'time';
    time.id = timeId;
    time.value = item.sim_time ? laterThan(item.sim_time, 2) : '21:00';
    const keep = node('button', 'secondary', 'Keep on');
    keep.type = 'button';
    keep.setAttribute('aria-label', `Keep ${item.device} on until the chosen time`);
    const tomorrow = node('button', 'secondary', 'Until tomorrow');
    tomorrow.type = 'button';
    tomorrow.setAttribute('aria-label', `Keep ${item.device} on until working hours start again`);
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
      head.append(node('h2', '', items.length === 1 ? 'A device is still on after working hours' : `${items.length} devices are still on after working hours`));
      const list = node('ul', 'after-hours-list');
      list.id = 'after-hours-list';
      list.append(...items.map(itemNode));
      const toggle = node('button', 'secondary after-hours-toggle');
      toggle.type = 'button';
      toggle.setAttribute('aria-controls', list.id);
      const show = (open) => {
        list.hidden = !open;
        toggle.setAttribute('aria-expanded', String(open));
        toggle.textContent = open ? 'Hide' : (items.length === 1 ? 'Show it' : 'Show them');
      };
      toggle.addEventListener('click', () => {
        const open = list.hidden;
        sessionStorage.setItem(OPEN_KEY, open ? '1' : '0');
        show(open);
      });
      show(isOpen());
      const tools = node('div', 'after-hours-tools');
      tools.append(toggle);
      const ask = permissionButton();
      if (ask) tools.append(ask);
      head.append(tools);
      box.replaceChildren(head, list);
      box.dataset.ids = items.map((i) => i.id).join(',');
    }
    box.hidden = false;
    notify(items);
  }

  async function refresh() {
    try {
      set((await Api.get('api/alerts.php?unread=1&limit=200')).length);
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

  document.addEventListener('DOMContentLoaded', () => {
    refresh();
    setInterval(refresh, POLL_MS);
  });
  return { set, refresh };
})();
