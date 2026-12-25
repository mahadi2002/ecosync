'use strict';

// Device schedules (SCRUM-121): one form in a <dialog>, used by the dashboard's Schedule buttons and
// the Zones page's schedule list. Needs api.js.
//   await Schedules.load();                      // GET api/schedules.php, cached
//   Schedules.all()                              // every schedule from the last load
//   Schedules.of(deviceId)                       // the device's schedule or undefined
//   Schedules.canManage(siteId)                  // may this user change that site's schedules?
//   Schedules.describe(schedule, short)          // "Mon to Fri, 18:00 to 23:00"
//   Schedules.open(device, () => reload())       // device: { id, name }
const Schedules = (() => {
  const DAYS = ['MON', 'TUE', 'WED', 'THU', 'FRI', 'SAT', 'SUN'];
  const DAY_NAMES = { MON: 'Mon', TUE: 'Tue', WED: 'Wed', THU: 'Thu', FRI: 'Fri', SAT: 'Sat', SUN: 'Sun' };
  const MAX_MORE = 4; // TimePeriods::MAX_MORE
  let data = { schedules: [], sun: null, can_manage_sites: [] };

  async function load() {
    data = await Api.get('api/schedules.php');
    return data;
  }

  const of = (deviceId) => data.schedules.find((s) => s.device_id === deviceId);
  const canManage = (siteId) => siteId !== null && siteId !== undefined && data.can_manage_sites.includes(siteId);

  function timeText(value, short) {
    if (value === 'DUSK') return data.sun && !short ? `dusk (${data.sun.dusk})` : 'dusk';
    if (value === 'DAWN') return data.sun && !short ? `dawn (${data.sun.dawn})` : 'dawn';
    return value;
  }

  function daysText(days) {
    if (days.length === 7) return 'Every day';
    const key = days.join(',');
    if (key === 'MON,TUE,WED,THU,FRI') return 'Mon to Fri';
    if (key === 'SAT,SUN') return 'Sat and Sun';
    return days.map((d) => DAY_NAMES[d]).join(', ');
  }

  // short: without today's dusk and dawn times, for the small badge on a device card.
  function describe(s, short = false) {
    const parts = []; // times on the same days are said together
    [s, ...(s.more ?? [])].forEach((t) => {
      const days = daysText(t.days);
      const hours = `${timeText(t.on_at, short)} to ${timeText(t.off_at, short)}`;
      const same = parts.find((p) => p.days === days);
      if (same) same.hours.push(hours);
      else parts.push({ days, hours: [hours] });
    });
    return `${parts.map((p) => `${p.days}, ${p.hours.join(' and ')}`).join('; ')}${s.enabled ? '' : ' (paused)'}`;
  }

  function node(tag, attrs = {}, text) {
    const n = document.createElement(tag);
    Object.entries(attrs).forEach(([k, v]) => n.setAttribute(k, v));
    if (text !== undefined) n.textContent = text;
    return n;
  }

  // One time picker: a select (a set time, dusk or dawn) and a time box shown for "a set time".
  function timeField(id, label, value) {
    const wrap = node('div', { class: 'field' });
    const kind = node('select', { id: `${id}-kind`, 'aria-label': `${label}: kind` });
    [['TIME', 'At a set time'], ['DUSK', 'At dusk'], ['DAWN', 'At dawn']].forEach(([v, t]) => kind.append(node('option', { value: v }, t)));
    const time = node('input', { id: `${id}-time`, type: 'time', 'aria-label': `${label}: time`, required: '' });
    const special = value === 'DUSK' || value === 'DAWN';
    kind.value = special ? value : 'TIME';
    time.value = special ? '18:00' : value;
    const sync = () => { time.hidden = kind.value !== 'TIME'; time.required = kind.value === 'TIME'; };
    kind.addEventListener('change', sync);
    sync();
    const row = node('div', { class: 'edit-row' });
    row.append(kind, time);
    wrap.append(node('label', { for: `${id}-kind` }, label), row);
    return { wrap, value: () => (kind.value === 'TIME' ? time.value : kind.value) };
  }

  let blocks = 1; // makes the ids of the added times unique

  // One time of the schedule: its days, its on time and its off time. The first one cannot be removed.
  function timeBlock(value, suffix, onRemove) {
    const wrap = node('div', { class: 'schedule-time', role: 'group' });
    const head = node('p', { class: 'schedule-time-head' });
    const title = node('strong');
    head.append(title);
    if (suffix !== '') {
      const remove = node('button', { type: 'button', class: 'secondary small' }, 'Remove');
      remove.addEventListener('click', onRemove);
      head.append(remove);
    }
    const days = node('fieldset', { class: 'schedule-days' });
    days.append(node('legend', {}, 'Days'));
    const boxes = DAYS.map((d) => {
      const lab = node('label', { class: 'check' });
      const box = node('input', { type: 'checkbox', value: d });
      box.checked = value.days.includes(d);
      lab.append(box, document.createTextNode(` ${DAY_NAMES[d]}`));
      days.append(lab);
      return box;
    });
    const on = timeField(`schedule-on${suffix}`, 'Switch on', value.on_at);
    const off = timeField(`schedule-off${suffix}`, 'Switch off', value.off_at);
    wrap.append(head, days, on.wrap, off.wrap);
    return {
      wrap,
      number: (n, of) => {
        head.hidden = of === 1;
        title.textContent = `Time ${n}`;
        wrap.setAttribute('aria-label', `Time ${n}`);
        head.querySelector('button')?.setAttribute('aria-label', `Remove time ${n}`);
      },
      focus: () => boxes[0].focus(),
      value: () => ({ days: boxes.filter((b) => b.checked).map((b) => b.value), on_at: on.value(), off_at: off.value() }),
    };
  }

  function open(device, onChange) {
    const current = of(device.id);
    const dialog = node('dialog', { class: 'schedule-dialog', 'aria-labelledby': 'schedule-title' });
    const form = node('form', { method: 'dialog', class: 'card-form' });
    form.append(node('h3', { id: 'schedule-title' }, `Schedule for ${device.name}`));
    form.append(node('p', { class: 'muted' },
      'Between an on and off time the device stays on: no rule switches it off, though an EV charger can still pause at high carbon. At the off time it switches off once, and outside these times the usual rules and switches apply. Switching it by hand later still wins for 60 minutes.'));

    // The first time, then up to 4 more, each with its own days and hours.
    const times = [];
    const list = node('div');
    const addTime = node('button', { type: 'button', class: 'secondary small' }, 'Add another time');
    const number = () => {
      times.forEach((t, i) => t.number(i + 1, times.length));
      addTime.hidden = times.length > MAX_MORE;
    };
    const append = (value) => {
      const time = timeBlock(value, times.length === 0 ? '' : `-${(blocks += 1)}`, () => {
        times.splice(times.indexOf(time), 1);
        time.wrap.remove();
        number();
        addTime.focus();
      });
      times.push(time);
      list.append(time.wrap);
      return time;
    };
    append(current ?? { days: DAYS, on_at: '18:00', off_at: '23:00' });
    (current?.more ?? []).forEach(append);
    number();
    addTime.addEventListener('click', () => {
      const time = append({ days: times[0].value().days, on_at: '18:00', off_at: '21:00' });
      number();
      time.focus();
    });
    form.append(list, addTime);
    if (data.sun) {
      form.append(node('p', { class: 'muted small-note' },
        `On ${data.sun.date}: dawn ${data.sun.dawn}, dusk ${data.sun.dusk}. An off time before the on time ends the next morning.`));
    }

    const enabledLabel = node('label', { class: 'check' });
    const enabled = node('input', { type: 'checkbox' });
    enabled.checked = current ? current.enabled : true;
    enabledLabel.append(enabled, document.createTextNode(' Schedule is on'));
    form.append(enabledLabel);

    const message = node('p', { class: 'form-message', role: 'alert' });
    const actions = node('div', { class: 'form-actions' });
    const save = node('button', { type: 'submit' }, 'Save schedule');
    const cancel = node('button', { type: 'button', class: 'secondary' }, 'Cancel');
    actions.append(save, cancel);
    let remove = null;
    if (current) {
      remove = node('button', { type: 'button', class: 'secondary danger' }, 'Delete schedule');
      actions.append(remove);
    }
    form.append(message, actions);
    dialog.append(form);
    document.body.append(dialog);

    // SCRUM-81 pattern: closing puts focus back on this device's Schedule button, even when the
    // dashboard redrew it while the dialog was open (the button that opened it is then gone).
    const opener = document.activeElement;
    const returnFocus = () => {
      const again = document.querySelector(`button[data-schedule-device="${device.id}"]`);
      (opener?.isConnected ? opener : again)?.focus();
    };
    const close = () => { dialog.close(); dialog.remove(); returnFocus(); };
    cancel.addEventListener('click', close);
    dialog.addEventListener('cancel', () => { dialog.remove(); setTimeout(returnFocus, 0); });

    form.addEventListener('submit', async (event) => {
      event.preventDefault();
      const [first, ...more] = times.map((t) => t.value());
      const body = { ...first, more, enabled: enabled.checked };
      save.disabled = true;
      message.textContent = '';
      try {
        const saved = await Api.put(`api/schedules.php?device_id=${device.id}`, body);
        await load();
        close();
        onChange?.(`${device.name}: schedule saved. ${saved?.next ?? ''}`.trim());
      } catch (error) {
        message.textContent = error.message;
        save.disabled = false;
      }
    });

    remove?.addEventListener('click', async () => {
      remove.disabled = true;
      try {
        await Api.delete(`api/schedules.php?id=${current.id}`);
        await load();
        close();
        onChange?.(`${device.name}: schedule deleted.`);
      } catch (error) {
        message.textContent = error.message;
        remove.disabled = false;
      }
    });

    dialog.showModal();
  }

  const all = () => data.schedules;

  return { load, all, of, canManage, describe, open };
})();
