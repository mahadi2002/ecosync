'use strict';

// Zones page, "After hours" (SCRUM-122): a place's working hours, its working days, how long an
// after-hours alert waits for an answer, and which devices may be switched off when nobody answers.
// Uses el and showMessage from zones.js. Only the place's creator and the Super Admin can save;
// everyone else who sees alerts sees the settings read-only. The section stays hidden where the
// after-hours API is not there (an older server, the recorded online demo).
(() => {
  const DAYS = ['MON', 'TUE', 'WED', 'THU', 'FRI', 'SAT', 'SUN'];
  const DAY_NAMES = { MON: 'Mon', TUE: 'Tue', WED: 'Wed', THU: 'Thu', FRI: 'Fri', SAT: 'Sat', SUN: 'Sun' };
  const $ = (id) => document.getElementById(id);
  const section = $('after-hours');
  if (!section) return;

  let current = null; // the settings shown

  function dayBoxes(chosen, disabled) {
    const box = $('work-days');
    box.querySelectorAll('label').forEach((l) => l.remove());
    DAYS.forEach((d) => {
      const label = el('label', 'check');
      const input = el('input');
      input.type = 'checkbox';
      input.value = d;
      input.checked = chosen.includes(d);
      input.disabled = disabled;
      label.append(input, ` ${DAY_NAMES[d]}`);
      box.append(label);
    });
  }

  function deviceRow(device, canManage) {
    const li = el('li');
    const label = el('label', 'check');
    const input = el('input');
    input.type = 'checkbox';
    input.checked = device.auto_off_after_hours;
    input.disabled = !canManage || device.safety_critical;
    label.append(input, ` ${device.name}`, el('span', 'muted', ` (${device.zone})`));
    if (device.safety_critical) label.append(' ', el('span', 'badge safety', 'Safety-critical: never'));
    input.addEventListener('change', async () => {
      input.disabled = true;
      try {
        await Api.put(`api/after-hours.php?device_id=${device.id}`, { auto_off: input.checked });
        device.auto_off_after_hours = input.checked; // kept when another floor is shown and this one again
        showMessage(`${device.name}: ${input.checked ? 'switched off' : 'left on'} when nobody answers.`, false);
      } catch (error) {
        input.checked = !input.checked;
        showMessage(error.message, true);
      }
      input.disabled = false;
    });
    li.append(label);
    return li;
  }

  async function show(siteId) {
    current = await Api.get(`api/after-hours.php?site_id=${siteId}`);
    const locked = !current.can_manage;
    $('work-start').value = current.work_start;
    $('work-end').value = current.work_end;
    $('grace-minutes').value = String(current.grace_minutes);
    ['work-start', 'work-end', 'grace-minutes', 'after-hours-save'].forEach((id) => { $(id).disabled = locked; });
    dayBoxes(current.work_days, locked);
    $('after-hours-own').textContent = current.own_hours
      ? 'This place has its own working hours.'
      : 'This place uses the default working hours from the settings until you save its own.';
    showDevices();
  }

  function showDevices() {
    if (!current) return;
    const devices = current.devices.filter((d) => Floors.includes(d.zone)); // the floor picker (floors.js)
    $('auto-off-list').replaceChildren(...(devices.length === 0
      ? [el('li', 'muted', 'No devices here yet.')]
      : devices.map((d) => deviceRow(d, current.can_manage))));
  }
  document.addEventListener('ecosync:floor', showDevices);

  $('after-hours-form').addEventListener('submit', async (event) => {
    event.preventDefault();
    if (!current) return;
    const button = $('after-hours-save');
    button.disabled = true;
    try {
      await Api.put(`api/after-hours.php?site_id=${current.site_id}`, {
        work_start: $('work-start').value,
        work_end: $('work-end').value,
        work_days: [...$('work-days').querySelectorAll('input:checked')].map((i) => i.value),
        grace_minutes: $('grace-minutes').value === '' ? null : Number($('grace-minutes').value), // empty is a mistake, not 0
      });
      showMessage(`${current.site}: working hours saved.`, false);
      await show(current.site_id);
    } catch (error) {
      showMessage(error.message, true);
    }
    button.disabled = false;
  });

  (async () => {
    let sites;
    try {
      sites = await Api.get('api/sites.php');
      if (sites.length === 0) return;
      const select = $('after-hours-site');
      sites.forEach((s) => {
        const o = el('option', '', s.name);
        o.value = String(s.id);
        select.append(o);
      });
      // Start with a place this user can change, if there is one.
      const first = sites.find((s) => s.can_manage) ?? sites[0];
      select.value = String(first.id);
      select.addEventListener('change', () => show(Number(select.value)).catch((e) => showMessage(e.message, true)));
      await show(first.id);
      section.hidden = false;
    } catch {
      // No after-hours API (older server, recorded demo) or not allowed: leave the section hidden.
    }
  })();
})();
