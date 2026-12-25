'use strict';

// "Connect a sensor" on the Rooms page (CR-001, J-3): the owner of a place makes a key for one of their devices
// (watts) or rooms (in use, climate). A new key is shown once. Uses zones.js (zones, el) and Floors.
const SensorKeys = (() => {
  let list = null; // the keys on the page, null until they are read
  let mine = []; // the rooms the user owns
  let wired = false;
  // A changed room list refills the choices of a tab that is already open.
  document.addEventListener('ecosync:rooms', () => { if (wired) show().catch((error) => say(error.message, true)); });

  function say(text, isError) {
    $('key-message').textContent = text;
    $('key-message').className = `message ${isError ? 'error' : 'success'}`;
    $('key-message').hidden = text === '';
  }

  function option(value, text) {
    const node = el('option', '', text);
    node.value = value;
    return node;
  }

  function keyRow(k) {
    const row = el('tr');
    const who = el('div', 'account-who');
    who.append(el('strong', '', k.target), el('span', 'muted', [k.kind === 'device' ? k.room : null, k.site_name, k.set_aside ? 'set aside' : null].filter(Boolean).join(', ')));
    const actions = el('td');
    if (!k.revoked_at) {
      actions.append(button('Revoke', 'secondary', `Revoke the key for ${k.target}`, async () => {
        if (!window.confirm(`Revoke the key for ${k.target}? Its sensor stops being accepted at once.`)) return;
        try {
          await Api.delete(`api/sensor-keys.php?id=${k.id}`);
          await load();
          say(`The key for ${k.target} was revoked.`, false);
          $('keys-title').focus(); // the pressed button is gone
        } catch (error) {
          say(error.message, true);
        }
      }));
    }
    row.append(
      cell(who),
      cell(k.kind === 'zone' ? 'In use and climate' : 'Watts', 'Sends'),
      cell(k.meter ? `${Format.dateTime(k.last_used_at, 'Never')}. ${Format.number(k.meter.kwh_today, 3)} kWh measured today${k.meter.silent ? ', silent now' : ''}` : Format.dateTime(k.last_used_at, 'Never'), 'Last used'),
      cell(k.revoked_at ? `Revoked ${Format.dateTime(k.revoked_at)}` : 'Active', 'Status'),
      actions,
    );
    return row;
  }

  async function load() {
    const keys = await Api.get('api/sensor-keys.php');
    list = keys;
    $('key-rows').replaceChildren(...keys.map(keyRow));
    $('key-empty').hidden = keys.length > 0;
  }

  // The rooms by floor, and by place when there are several.
  function fillRooms() {
    const before = $('key-room').value;
    const places = new Set(mine.map((zone) => zone.site_id)).size;
    const groups = new Map();
    mine.forEach((zone) => {
      const label = [places > 1 ? zone.site_name : null, Floors.label(zone)].filter(Boolean).join(', ');
      groups.set(label, [...(groups.get(label) ?? []), option(String(zone.id), zone.name)]);
    });
    $('key-room').replaceChildren(...[...groups].map(([label, options]) => {
      const group = document.createElement('optgroup');
      group.label = label;
      group.append(...options);
      return group;
    }));
    if (mine.some((zone) => String(zone.id) === before)) $('key-room').value = before;
  }

  async function fillTargets() {
    const roomId = $('key-room').value;
    const devices = await Api.get(`api/devices.php?zone_id=${encodeURIComponent(roomId)}`);
    if ($('key-room').value !== roomId) return; // another room was picked meanwhile
    $('key-target').replaceChildren(
      ...devices.map((device) => option(`device_id:${device.id}`, `${device.name}: power in watts`)),
      option(`zone_id:${roomId}`, 'The room: in use, temperature, CO2'),
    );
  }

  function showKey(made) {
    $('key-value').textContent = made.key;
    $('key-new-target').textContent = made.target;
    const body = made.kind === 'device' ? { device: made.target, watts: 120 } : { zone: made.target, occupied: true, temperature_c: 26.5 };
    $('key-example').textContent = `POST ${new URL('api/readings.php', window.location.href).href}\nAuthorization: Bearer ${made.key}\nContent-Type: application/json\n\n${JSON.stringify(body)}`;
    $('key-topic').textContent = made.topic ?? '';
    $('key-topic-line').hidden = !made.topic;
    $('key-no-topic').textContent = `It has no MQTT topic, because ${made.topic_note}. Rename it to use MQTT, or send the readings to the web address above.`;
    $('key-no-topic').hidden = Boolean(made.topic);
    $('key-copy').textContent = 'Copy key';
    $('key-new').hidden = false;
    $('key-new').focus();
  }

  async function create(event) {
    event.preventDefault();
    const [field, id] = $('key-target').value.split(':');
    const submit = event.submitter ?? event.target.querySelector('button');
    submit.disabled = true; // a double click would make a second key that is never shown
    $('key-new').hidden = true;
    try {
      const made = await Api.post('api/sensor-keys.php', { [field]: Number(id) });
      say('', false);
      showKey(made); // first: it is shown only this once, also when the list does not load
      await load();
    } catch (error) {
      say(error.message, true);
    } finally {
      submit.disabled = false;
    }
  }

  // What a real reading does depends on the clock: on UIU's simulated day it is easy to expect too much (CR-007).
  async function sayMode() {
    const { mode, also_real: alsoReal } = await Api.get('api/simulation/control.php');
    const real = 'Readings count as soon as they arrive, on the Dashboard, for the rules and in the reports. After 10 minutes without one the device is shown as silent and no energy is counted for it.';
    $('key-mode').textContent = mode === 'real' ? real : mode === 'live'
      ? 'Readings count as soon as they arrive. After 10 minutes without one the device is shown as silent and no energy is counted for it; a room follows the simulated day again.'
      : `${alsoReal ? 'In your other places readings count as soon as they arrive. ' : ''}The UIU building plays a simulated day. What a real meter there measures is counted on the real clock: the Dashboard and the list below show it as "measured today". It is not added to the simulated totals, the rules or the reports. After 10 minutes without a reading the device is shown as silent.`;
  }

  async function show() {
    mine = zones.filter((zone) => zone.can_manage === true);
    if (mine.length === 0) {
      $('sensor-keys').hidden = true;
      return;
    }
    await load(); // the demo makes no keys: 403, and the panel stays away
    $('sensor-keys').hidden = false;
    const first = !wired;
    wired = true;
    fillRooms();
    if (first) {
      $('key-form').addEventListener('submit', create);
      $('key-room').addEventListener('change', () => fillTargets().catch((error) => say(error.message, true)));
      $('key-copy').addEventListener('click', async () => {
        try {
          await navigator.clipboard.writeText($('key-value').textContent);
          $('key-copy').textContent = 'Copied';
        } catch {
          window.getSelection().selectAllChildren($('key-value')); // no clipboard here: the key is selected instead
        }
      });
    }
    await Promise.all([fillTargets(), sayMode()]);
  }

  RoomTabs.whenOpen('sensors', async () => {
    await started.catch(() => loadZones()); // zones.js: the first room list, or one more try
    await show();
  });

  return {
    /** Reads the keys once, for renamed() below; the page works without them. */
    async known() {
      if (list === null) list = await Api.get('api/sensor-keys.php').catch(() => null);
    },
    /** What to add to "was saved" when a device or room with a working key got a new name; '' when nothing changes. */
    renamed(kind, id, before, now) {
      if (before === now || !(list ?? []).some((k) => k.kind === kind && k.target_id === id && !k.revoked_at)) return '';
      return ` Its sensor must send the new name now: change "${before}" to "${now}" in the sensor's settings (in the MQTT topic too), or its readings are refused.`;
    },
  };
})();
