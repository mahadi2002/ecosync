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
    return `${daysText(s.days)}, ${timeText(s.on_at, short)} to ${timeText(s.off_at, short)}${s.enabled ? '' : ' (paused)'}`;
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

  function open(device, onChange) {
    const current = of(device.id);
    const dialog = node('dialog', { class: 'schedule-dialog', 'aria-labelledby': 'schedule-title' });
    const form = node('form', { method: 'dialog', class: 'card-form' });
    form.append(node('h3', { id: 'schedule-title' }, `Schedule for ${device.name}`));
    form.append(node('p', { class: 'muted' },
      'Between the on and off time the device stays on: no rule switches it off, though an EV charger can still pause at high carbon. At the off time it switches off once, and outside these times the usual rules and switches apply. Switching it by hand later still wins for 60 minutes.'));

    const days = node('fieldset', { class: 'schedule-days' });
    days.append(node('legend', {}, 'Days'));
    const chosen = current ? current.days : ['MON', 'TUE', 'WED', 'THU', 'FRI', 'SAT', 'SUN'];
    const boxes = DAYS.map((d) => {
      const lab = node('label', { class: 'check' });
      const box = node('input', { type: 'checkbox', value: d });
      box.checked = chosen.includes(d);
      lab.append(box, document.createTextNode(` ${DAY_NAMES[d]}`));
      days.append(lab);
      return box;
    });
    form.append(days);

    const on = timeField('schedule-on', 'Switch on', current ? current.on_at : '18:00');
    const off = timeField('schedule-off', 'Switch off', current ? current.off_at : '23:00');
    form.append(on.wrap, off.wrap);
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
      const body = {
        days: boxes.filter((b) => b.checked).map((b) => b.value),
        on_at: on.value(),
        off_at: off.value(),
        enabled: enabled.checked,
      };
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
