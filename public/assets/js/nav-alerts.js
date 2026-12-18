'use strict';

// Fills the unread count on the Alerts link in the main nav. Load after api.js.
// NavAlerts.set(n) lets the alerts page update it without another request.
const NavAlerts = (() => {
  function set(count) {
    const badge = document.getElementById('alerts-count');
    if (!badge) return;
    badge.textContent = String(count);
    badge.hidden = count === 0;
    badge.setAttribute('aria-label', `${count} unread`);
  }

  async function refresh() {
    try {
      set((await Api.get('api/alerts.php?unread=1&limit=200')).length);
    } catch {
      // Not allowed (other roles) or offline: hide the link rather than show a stale number.
      const link = document.getElementById('alerts-link');
      if (link) link.hidden = true;
    }
  }

  document.addEventListener('DOMContentLoaded', refresh);
  return { set, refresh };
})();
