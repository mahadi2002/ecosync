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

  const MAX_MORE = 4; // TimePeriods::MAX_MORE
  let blocks = 1; // makes the ids of the added hours unique

  function dayBoxes(chosen, disabled, box = $('work-days')) {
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

  const ticked = (box) => [...box.querySelectorAll('input:checked')].map((i) => i.value);

  // Further hours, each with its own days: a break in the middle of the day, or other hours on Friday.
  function moreHours(value, disabled) {
    const id = (blocks += 1);
    const wrap = el('div', 'schedule-time');
    wrap.setAttribute('role', 'group');
    wrap.setAttribute('aria-label', 'Other hours');
    const head = el('p', 'schedule-time-head');
    head.append(el('strong', '', 'Other hours'));
    if (!disabled) {
      const remove = el('button', 'secondary small', 'Remove');
      remove.type = 'button';
      remove.setAttribute('aria-label', 'Remove these hours');
      remove.addEventListener('click', () => { wrap.remove(); countMore(); $('more-hours-add').focus(); });
      head.append(remove);
    }
    const grid = el('div', 'form-grid');
    const [start, end] = [['work_start', 'Work starts'], ['work_end', 'Work ends']].map(([key, text]) => {
      const cell = el('div');
      const label = el('label', '', text);
      const input = el('input');
      Object.assign(input, { type: 'time', required: true, value: value[key], disabled, id: `${key.replace('_', '-')}-${id}` });
      label.htmlFor = input.id;
      cell.append(label, input);
      grid.append(cell);
      return input;
    });
    const days = el('fieldset', 'wide work-days');
    days.append(el('legend', '', 'Working days'));
    dayBoxes(value.days, disabled, days);
    grid.append(days);
    wrap.append(head, grid);
    wrap.hours = () => ({ days: ticked(days), work_start: start.value, work_end: end.value });
    return wrap;
  }

  const more = () => [...$('more-hours').children];
  function countMore() {
    $('more-hours-add').hidden = !current?.can_manage || more().length >= MAX_MORE;
  }
  $('more-hours-add').addEventListener('click', () => {
    const added = moreHours({ days: ticked($('work-days')), work_start: '18:00', work_end: '21:00' }, false);
    $('more-hours').append(added);
    countMore();
    added.querySelector('input').focus();
  });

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
    const answer = await Api.get(`api/after-hours.php?site_id=${siteId}`);
    if ($('after-hours-site').value !== String(siteId)) return; // another place was chosen meanwhile
    current = answer;
    const locked = !current.can_manage;
    $('work-start').value = current.work_start;
    $('work-end').value = current.work_end;
    $('grace-minutes').value = String(current.grace_minutes);
    ['work-start', 'work-end', 'grace-minutes', 'after-hours-save'].forEach((id) => { $(id).disabled = locked; });
    dayBoxes(current.work_days, locked);
    $('more-hours').replaceChildren(...(current.more ?? []).map((m) => moreHours(m, locked)));
    countMore();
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
        work_days: ticked($('work-days')),
        more: more().map((m) => m.hours()),
        grace_minutes: $('grace-minutes').value === '' ? null : Number($('grace-minutes').value), // empty is a mistake, not 0
      });
      showMessage(`${current.site}: working hours saved.`, false);
      await show(current.site_id);
    } catch (error) {
      showMessage(error.message, true);
    }
    button.disabled = false;
  });

  const select = $('after-hours-site');
  select.addEventListener('change', () => show(Number(select.value)).catch((e) => showMessage(e.message, true)));

  RoomTabs.whenOpen('times', async () => {
    const sites = await Api.get('api/sites.php');
    if (sites.length === 0) return;
    const before = select.value;
    select.replaceChildren(...sites.map((s) => {
      const o = el('option', '', s.name);
      o.value = String(s.id);
      return o;
    }));
    // Start with a place this user can change, if there is one.
    const first = sites.find((s) => String(s.id) === before) ?? sites.find((s) => s.can_manage) ?? sites[0];
    select.value = String(first.id);
    await show(first.id);
    section.hidden = false;
  });
})();
