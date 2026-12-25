'use strict';

// Live activity feed panel on the dashboard (FR-15).
// Polls api/activity.php every 5 s with since=next_since, newest first, keeps the latest 8 items (the
// dashboard is a glance; Alerts has the rest), and pauses while the tab is hidden. Start it once:
// ActivityFeed.start().
const ActivityFeed = (() => {
  const POLL_MS = 5000;
  const KEEP = 8;
  let since = null;
  let timer = null;
  let busy = false;

  const list = () => document.getElementById('feed-list');

  function describe(item) {
    // A switch from before the last Reset has no place in the day that plays now, so it shows no clock time.
    // Other places have no Reset: a switch from before they followed the real time shows when it really happened.
    const real = () => `${new Date(item.at.replace(' ', 'T')).toLocaleDateString('en-GB', { day: 'numeric', month: 'short' })}, ${item.at.slice(11, 16)}`;
    const when = item.sim_time ? item.sim_time.slice(11, 16) : item.simulated === false ? real() : 'Before Reset';
    const li = document.createElement('li');
    // A schedule (SCRUM-121) or an after-hours switch-off (SCRUM-122) is automatic like a rule, so it shares the rule style.
    li.className = `feed-item feed-${item.kind === 'toggle' ? 'toggle' : 'rule'}`;
    const tag = document.createElement('span');
    tag.className = 'badge';
    tag.textContent = { rule: 'Rule', schedule: 'Schedule', after_hours: 'After hours', comfort: 'Comfort', hand_back: 'Given back' }[item.kind] || 'Switched';
    const text = document.createElement('span');
    text.className = 'feed-text';
    text.textContent = item.text;
    const stamp = document.createElement('span');
    stamp.className = 'feed-time muted';
    stamp.textContent = when;
    li.append(tag, text, stamp);
    return li;
  }

  function render(items) {
    const ol = list();
    // items are newest first; inserting them in order before the old first child keeps that order.
    const first = ol.firstChild;
    items.forEach((item) => ol.insertBefore(describe(item), first));
    while (ol.children.length > KEEP) ol.lastChild.remove();
    const empty = document.getElementById('feed-empty');
    if (empty.textContent.startsWith('Loading')) empty.textContent = 'No activity yet';
    empty.hidden = ol.children.length > 0;
  }

  async function poll() {
    if (busy) return;
    busy = true;
    try {
      const query = since === null ? `limit=${KEEP}` : `since=${encodeURIComponent(since)}&limit=${KEEP}`;
      const data = await Api.get(`api/activity.php?${query}`);
      since = data.next_since;
      render(data.items);
      document.getElementById('feed-error').hidden = true;
    } catch (error) {
      const message = document.getElementById('feed-error');
      message.textContent = `Activity feed: ${error.message}`;
      message.hidden = false;
      document.getElementById('feed-empty').hidden = true; // it says "Loading", and nothing is on its way
    } finally {
      busy = false;
    }
  }

  function schedule() {
    clearInterval(timer);
    timer = document.hidden ? null : setInterval(poll, POLL_MS);
  }

  function start() {
    document.getElementById('feed').hidden = false;
    document.addEventListener('visibilitychange', () => {
      if (!document.hidden) poll(); // catch up at once on return
      schedule();
    });
    poll();
    schedule();
  }

  // After Reset: what the list shows belongs to the day before, so it is loaded again.
  function restart() {
    document.getElementById('feed-list').replaceChildren();
    since = null;
    poll();
  }

  return { start, restart };
})();
