'use strict';

// Zones page: the device schedules (SCRUM-121). Uses el, cell, button and showMessage from zones.js,
// and Schedules from schedules.js.
(() => {
  const rows = document.getElementById('schedule-rows');
  if (!rows) return;

  function render() {
    rows.replaceChildren();
    const schedules = Schedules.all().filter((s) => Floors.includes(s.zone));
    if (schedules.length === 0) {
      const tr = el('tr');
      const td = cell('No schedules yet.');
      td.colSpan = 5;
      td.className = 'muted';
      tr.append(td);
      rows.append(tr);
      return;
    }
    schedules.forEach((s) => {
      const tr = el('tr');
      const actions = el('div', 'row-actions');
      if (Schedules.canManage(s.site_id)) {
        actions.append(button('Edit', 'secondary small', `Edit the schedule for ${s.device}`,
          () => Schedules.open({ id: s.device_id, name: s.device }, done)));
      }
      tr.append(
        cell(s.device, 'Device'),
        cell(s.zone, 'Room'),
        cell(s.site ?? '', 'Place'),
        cell(Schedules.describe(s), 'When'),
        cell(actions, 'Actions'),
      );
      rows.append(tr);
    });
  }

  async function load() {
    await Schedules.load();
    render();
  }

  function done(text) {
    showMessage(text, false);
    load().catch((error) => showMessage(`Schedules could not be loaded: ${error.message}`, true));
  }

  document.addEventListener('ecosync:floor', () => { if (RoomTabs.isOpen('times')) render(); });
  RoomTabs.whenOpen('times', load);
})();
