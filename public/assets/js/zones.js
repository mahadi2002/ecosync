'use strict';

// Rooms and devices page (FR-04, FR-05). Uses the P2 APIs: api/zones.php and api/devices.php.
// SCRUM-129: users see "rooms" and "places"; the code keeps the names zone and site.
// Every check here is for convenience; the server validates again (rated_watt 1-20000, enums, roles).
const $ = (id) => document.getElementById(id);
const ROLE_NAMES = { SUPER_ADMIN: 'Super Admin', ADMIN: 'Admin', USER: 'User' };
const TYPE_NAMES = { CLASSROOM: 'Classroom', LAB: 'Lab', OFFICE: 'Office', HOME_ROOM: 'Home room', EV_BAY: 'EV bay', COMMON: 'Common area' };
const CATEGORY_NAMES = {
  HVAC: 'Air conditioning',
  LIGHTING: 'Lighting',
  EV_CHARGER: 'EV charger',
  IT_LOAD: 'IT load',
  FAN: 'Fan',
  REFRIGERATION: 'Fridge or freezer',
  ENTERTAINMENT: 'TV and entertainment',
  KITCHEN: 'Kitchen',
  WATER_PUMP: 'Water pump',
  OTHER: 'Other',
  HEATER: 'Heater',
};

let me = null;
let zones = [];
let floorZones = []; // the rooms on screen
let editingZoneId = null;
let editingDeviceId = null;
let editingDeviceName = '';
// SCRUM-105: devices are grouped under their zone. On a phone a group starts folded and each device
// shows its name, watts and state, with the rest behind Details; wider screens start unfolded.
const PHONE = window.matchMedia('(max-width: 560px)');
const groupOpen = new Map(); // zone id => unfolded, kept while the page is open

function showMessage(text, isError) {
  $('message').textContent = text;
  $('message').classList.toggle('error', isError);
  $('message').hidden = text === '';
}

function el(tag, className, text) {
  const node = document.createElement(tag);
  if (className) node.className = className;
  if (text !== undefined && text !== null) node.textContent = text; // never innerHTML: names come from users
  return node;
}

// label: shown before the value when the table stacks into cards on a phone (app.css .stack).
function cell(content, label) {
  const td = el('td');
  if (label) td.dataset.label = label;
  if (content instanceof Node) td.append(content);
  else td.textContent = content ?? '';
  return td;
}

function button(label, className, ariaLabel, onClick) {
  const b = el('button', className, label);
  b.type = 'button';
  b.setAttribute('aria-label', ariaLabel);
  b.addEventListener('click', onClick);
  return b;
}

const isSuperAdmin = () => me.role === 'SUPER_ADMIN';

// After a save, the saved row flashes once (a soft green, opacity only) so the eye finds what changed.
function flashRow(tbodyId, name) {
  const row = [...($(tbodyId)?.querySelectorAll('tr') ?? [])].find((tr) => tr.cells[0]?.textContent.trim().startsWith(name));
  if (!row) return;
  row.classList.remove('just-saved');
  void row.offsetWidth;
  row.classList.add('just-saved');
}
const zoneName = (id) => zones.find((zone) => zone.id === id)?.name ?? `Room ${id}`;

// Runs a write, shows the outcome and keeps the button from being pressed twice.
async function run(trigger, action, successText, onError = null) {
  trigger.disabled = true;
  try {
    await action();
    showMessage(successText, false);
    return true;
  } catch (error) {
    showMessage(error.message, true);
    await onError?.(error);
    return false;
  } finally {
    trigger.disabled = false;
  }
}

// SCRUM-81: closing a form puts keyboard focus back on the button that opened it, or on the
// form's Add button when that one was redrawn, instead of dropping it at the top of the page.
const openers = {};
const timesOpened = { 'zone-form': 0, 'device-form': 0 }; // a save closes only the form it came from, not one opened since
function closeForm(formId, fallbackId) {
  $(formId).hidden = true;
  const back = openers[formId]?.isConnected ? openers[formId] : $(fallbackId);
  back?.focus();
}

/* S-9: two pages may have the same edit form open */

// The values each form was opened with. They go along with the save, and the server answers 409 when they are old.
const FORMS = {
  zone: {
    url: 'api/zones.php',
    fields: { name: ['Name', 'zone-name'], floor: ['Floor', 'zone-floor'], type: ['Type', 'zone-type'], description: ['Description', 'zone-description'] },
  },
  device: {
    url: 'api/devices.php',
    fields: {
      zone_id: ['Room', 'device-zone'],
      name: ['Name', 'device-name'],
      category: ['Category', 'device-category'],
      rated_watt: ['Rated watts', 'device-watt'],
      priority: ['Priority', 'device-priority'],
      safety_critical: ['Safety-critical', 'device-safety'],
    },
  },
};
const openedWith = { zone: null, device: null };
const loadNewValues = {}; // form => what its "Load the new values" does

const asText = (value) => String(typeof value === 'boolean' ? Number(value) : value ?? '').trim();
const inputText = (input) => asText(input.type === 'checkbox' ? input.checked : input.value);

function rememberOpened(kind, row) {
  openedWith[kind] = row ? Object.fromEntries(Object.keys(FORMS[kind].fields).map((field) => [field, row[field] ?? ''])) : null;
  $(`${kind}-conflict`).hidden = true;
}

function shownValue(input, value) {
  if (input.type === 'checkbox') return value ? 'yes' : 'no';
  if (input.id === 'device-zone') return zoneName(value);
  if (input.tagName === 'SELECT') return [...input.options].find((option) => option.value === asText(value))?.textContent ?? asText(value);
  return asText(value) === '' ? 'empty' : asText(value);
}

// After a refused save: says what the other page changed. Another 409 (a name that is taken) has nothing to show here.
async function showConflict(kind, id, error) {
  if (error.status !== 409 || id === null) return;
  const { url, fields } = FORMS[kind];
  const now = (await Api.get(url).catch(() => [])).find((row) => row.id === id);
  const old = openedWith[kind];
  const changed = now ? Object.keys(fields).filter((field) => asText(now[field]) !== asText(old[field])) : [];
  if (changed.length === 0) return;
  $(`${kind}-conflict-list`).replaceChildren(...changed.map((field) => {
    const [label, inputId] = fields[field];
    const typed = inputText($(inputId));
    const both = typed !== asText(old[field]) && typed !== asText(now[field]);
    return el('li', '', `${label} is now: ${shownValue($(inputId), now[field])}${both ? '. You changed it too, and yours stays in the form.' : ''}`);
  }));
  loadNewValues[kind] = () => {
    changed.forEach((field) => {
      const input = $(fields[field][1]);
      if (inputText(input) !== asText(old[field])) return; // typed by this person: never taken away
      if (input.type === 'checkbox') input.checked = Boolean(now[field]);
      else input.value = asText(now[field]);
    });
    rememberOpened(kind, now);
    showMessage('The new values are in the form. Check them, then save.', false);
    $(`${kind}-save`).focus();
  };
  $(`${kind}-conflict`).hidden = false;
  $(`${kind}-conflict`).focus();
}
['zone', 'device'].forEach((kind) => $(`${kind}-conflict-load`).addEventListener('click', () => loadNewValues[kind]()));

/* Zones */

// The names of the place's floors, and for a new room the type most rooms of that place have.
function fitPlace(zone) {
  const siteId = zone?.site_id ?? Number($('zone-site').value);
  const inPlace = zones.filter((z) => z.site_id === siteId);
  $('zone-floor-names').replaceChildren(...[...new Set(inPlace.map((z) => z.floor_name).filter(Boolean))].map((name) => {
    const option = el('option');
    option.value = name;
    return option;
  }));
  const count = (type) => inPlace.filter((z) => z.type === type).length;
  $('zone-type').value = zone?.type ?? Object.keys(TYPE_NAMES).reduce((best, type) => (count(type) > count(best) ? type : best), 'HOME_ROOM');
}
$('zone-site').addEventListener('change', () => fitPlace(null));

function openZoneForm(zone) {
  openers['zone-form'] = document.activeElement;
  editingZoneId = zone ? zone.id : null;
  Fields.clearAll($('zone-form'));
  $('zone-form-title').textContent = zone ? `Edit ${zone.name}` : 'Add room';
  $('zone-name').value = zone?.name ?? '';
  $('zone-floor').value = zone?.floor ?? '';
  $('zone-description').value = zone?.description ?? '';
  // Only somebody with more than one place has to say which one a new room is in.
  const places = new Map(zones.filter((z) => z.can_manage === true).map((z) => [z.site_id, z.site_name]));
  $('zone-site-field').hidden = zone !== null || places.size < 2;
  $('zone-site').replaceChildren(...[...places].map(([id, name]) => {
    const option = el('option', '', name ?? `Place ${id}`);
    option.value = String(id);
    return option;
  }));
  fitPlace(zone);
  rememberOpened('zone', zone);
  timesOpened['zone-form'] += 1;
  $('zone-form').hidden = false;
  $('zone-name').focus();
}

function renderZones() {
  const guest = zones.length > 0 && zones.every((zone) => zone.can_manage === false); // only shared places here
  $('zone-add').hidden = guest;
  $('device-add').hidden = guest;
  $('zone-rows').replaceChildren(...floorZones.map((zone) => {
    const actions = el('div', 'row-actions');
    if (zone.can_manage !== false) actions.append(button('Edit', 'secondary', `Edit ${zone.name}`, () => openZoneForm(zone)));
    actions.append(button('Devices', 'secondary', `Show devices in ${zone.name}`, () => {
      $('zone-filter').value = String(zone.id);
      groupOpen.set(zone.id, true);
      loadDevices().catch((error) => showMessage(error.message, true));
      $('devices-title').scrollIntoView({ behavior: 'smooth' });
    }));
    if (zone.can_manage === true && zone.qr_token) { // CR-002: only the owner of the Space gets the token
      actions.append(button('QR code', 'secondary', `QR code of ${zone.name}`, () => RoomCodes.open(zone))); // FR-13, U-04
    }
    if (zone.can_manage === true) { // CR-002: the owner of the Space
      actions.append(button('Delete', 'danger', `Delete ${zone.name}`, async (event) => {
        if (!window.confirm(`Delete the room "${zone.name}"?`)) return;
        // 409 while the room still has devices, so no device history is lost.
        if (await run(event.target, () => Api.delete(`api/zones.php?id=${zone.id}`), `${zone.name} was deleted.`)) await reload();
      }));
    }
    const row = el('tr');
    row.append(
      cell(zone.name),
      cell(Floors.label(zone), 'Floor'),
      cell(TYPE_NAMES[zone.type] ?? zone.type, 'Type'),
      cell(String(zone.device_count ?? 0), 'Devices'),
      cell(zone.description),
      cell(actions),
    );
    return row;
  }));
  if (zones.length === 0) {
    const row = el('tr');
    const td = cell('No rooms yet. Add the first one.');
    td.colSpan = 6;
    row.append(td);
    $('zone-rows').append(row);
  }

  // The room filter lists every room; the device form fills its own list when it opens (SCRUM-129).
  const filtered = $('zone-filter').value;
  const all = el('option', '', 'All rooms');
  all.value = '';
  $('zone-filter').replaceChildren(all, ...zoneOptions(floorZones));
  $('zone-filter').value = floorZones.some((zone) => String(zone.id) === filtered) ? filtered : '';
  RoomCodes.refresh();
}

function zoneOptions(list) {
  return list.map((zone) => {
    const option = el('option', '', zone.name);
    option.value = String(zone.id);
    return option;
  });
}

// SCRUM-129: the rooms a device may be added to or moved into, so the form never offers a room the
// server would refuse (403). CR-002: the rooms of the Spaces the user owns (can_manage).
// A device being edited always keeps its own room in the list. Older answers have no flags.
function deviceRooms(device) {
  return zones.filter((zone) => (device && zone.id === device.zone_id) || zone.can_manage !== false);
}

// One floor at a time in a large building (floors.js); every room in a small place.
function showFloor() {
  floorZones = Floors.filter($('floors'), zones, () => {
    showFloor();
    loadDevices().catch((error) => showMessage(error.message, true));
  });
  renderZones();
}

// After a write: a failed reload is shown, never left as an unhandled error.
const reload = () => loadZones().catch((error) => showMessage(error.message, true));

async function loadZones() {
  zones = await Api.get('api/zones.php');
  showFloor();
  document.dispatchEvent(new CustomEvent('ecosync:rooms')); // sensor-keys.js fills its room list
  await loadDevices();
}

$('zone-add').addEventListener('click', () => openZoneForm(null));
$('zone-cancel').addEventListener('click', () => closeForm('zone-form', 'zone-add'));

$('zone-form').addEventListener('submit', async (event) => {
  event.preventDefault();
  const body = {
    name: $('zone-name').value.trim(),
    floor: $('zone-floor').value.trim(),
    type: $('zone-type').value,
    description: $('zone-description').value.trim(),
  };
  if (body.name === '') {
    Fields.fail($('zone-name'), 'Enter a name for the room.');
    return;
  }
  if (body.floor === '') {
    Fields.fail($('zone-floor'), 'Enter the floor: its name, or a number such as 0 or 3.');
    return;
  }
  if (!$('zone-site-field').hidden) body.site_id = Number($('zone-site').value);
  const id = editingZoneId;
  if (id !== null) await SensorKeys.known();
  const opened = timesOpened['zone-form'];
  const saved = await run($('zone-save'), () => (id === null
    ? Api.post('api/zones.php', body)
    : Api.put(`api/zones.php?id=${id}`, { ...body, opened_with: openedWith.zone })), `${body.name} was saved.${SensorKeys.renamed('zone', id, id === null ? '' : zoneName(id), body.name)}`,
  (error) => showConflict('zone', id, error));
  if (saved) {
    await reload();
    Floors.showRoom(zones, body.name);
    showFloor();
    await loadDevices().catch((error) => showMessage(error.message, true));
    flashRow('zone-rows', body.name);
    if (timesOpened['zone-form'] === opened) closeForm('zone-form', 'zone-add');
  }
});

/* Devices */

function openDeviceForm(device) {
  const rooms = deviceRooms(device);
  if (rooms.length === 0) {
    showMessage(zones.length === 0 ? 'Add a room first.' : 'You cannot add devices to these rooms. Only the owner of a place can.', true);
    return;
  }
  editingDeviceId = device ? device.id : null;
  editingDeviceName = device?.name ?? '';
  Fields.clearAll($('device-form'));
  openers['device-form'] = document.activeElement;
  $('device-form-title').textContent = device ? `Edit ${device.name}` : 'Add device';
  $('device-zone').replaceChildren(...zoneOptions(rooms));
  const filter = rooms.some((zone) => String(zone.id) === $('zone-filter').value) ? $('zone-filter').value : '';
  $('device-zone').value = String(device?.zone_id ?? (filter || rooms[0].id));
  $('device-name').value = device?.name ?? '';
  $('device-category').value = device?.category ?? 'HVAC';
  $('device-watt').value = device?.rated_watt ?? '';
  $('device-priority').value = device?.priority ?? 'LOW';
  $('device-safety').checked = Boolean(device?.safety_critical);
  $('safety-field').hidden = !zones.some((zone) => zone.can_manage === true); // CR-002: the owner of the Space decides
  rememberOpened('device', device);
  timesOpened['device-form'] += 1;
  $('device-form').hidden = false;
  $('device-name').focus();
}

function groupRow(zoneId, count, rows) {
  const open = groupOpen.get(zoneId) ?? !(PHONE.matches || Floors.active());
  const toggle = el('button', 'group-toggle', `${zoneName(zoneId)} (${count} ${count === 1 ? 'device' : 'devices'})`);
  toggle.type = 'button';
  toggle.setAttribute('aria-expanded', String(open));
  rows.forEach((row) => { row.hidden = !open; });
  toggle.addEventListener('click', () => {
    const next = toggle.getAttribute('aria-expanded') !== 'true';
    groupOpen.set(zoneId, next);
    toggle.setAttribute('aria-expanded', String(next));
    rows.forEach((row) => { row.hidden = !next; });
  });
  const th = el('th');
  th.scope = 'colgroup';
  th.colSpan = 7;
  th.append(toggle);
  const row = el('tr', 'zone-group');
  row.append(th);
  return row;
}

function detailsCell(row, device) {
  const toggle = button('Details', 'secondary', `Details of ${device.name}`, () => {
    const open = !row.classList.contains('open');
    row.classList.toggle('open', open);
    toggle.setAttribute('aria-expanded', String(open));
  });
  toggle.setAttribute('aria-expanded', 'false');
  const td = cell(toggle);
  td.className = 'details-cell';
  return td;
}

function renderDevices(devices) {
  const rows = devices.map((device) => {
    const name = el('span', '', device.name);
    const nameCell = el('div', 'name-cell');
    nameCell.append(name);
    if (device.safety_critical) nameCell.append(el('span', 'badge safety', 'Safety-critical'));

    const actions = el('div', 'row-actions');
    if (zones.find((zone) => zone.id === device.zone_id)?.can_manage !== false) actions.append(button('Edit', 'secondary', `Edit ${device.name}`, () => openDeviceForm(device)));
    if (zones.find((zone) => zone.id === device.zone_id)?.can_manage === true) {
      actions.append(button('Delete', 'danger', `Delete ${device.name}`, async (event) => {
        if (!window.confirm(`Delete the device "${device.name}"? Its history goes with it.`)) return;
        if (await run(event.target, () => Api.delete(`api/devices.php?id=${device.id}`), `${device.name} was deleted.`)) await reload();
      }));
    }
    const row = el('tr', 'device-row');
    const extra = (td) => { td.classList.add('extra'); return td; }; // behind Details on a phone
    row.append(
      cell(nameCell),
      extra(cell(zoneName(device.zone_id), 'Room')),
      extra(cell(CATEGORY_NAMES[device.category] ?? device.category, 'Category')),
      cell(`${device.rated_watt} W`, 'Watts'),
      cell(el('span', `badge state-${String(device.state).toLowerCase()}`, device.state), 'State'),
      extra(cell(actions)),
      detailsCell(row, device),
    );
    return { zoneId: device.zone_id, row };
  });
  // Rooms in the order of the room list; a device whose room is not listed goes last.
  const order = [...zones.map((zone) => zone.id), ...rows.map((r) => r.zoneId)];
  const groups = [...new Set(order)].map((zoneId) => rows.filter((r) => r.zoneId === zoneId).map((r) => r.row))
    .filter((group) => group.length > 0);
  $('device-rows').replaceChildren(...groups.flatMap((group) => {
    const zoneId = rows.find((r) => r.row === group[0]).zoneId;
    return [groupRow(zoneId, group.length, group), ...group];
  }));
  if (devices.length === 0) {
    const row = el('tr');
    const td = cell('No devices here yet.');
    td.colSpan = 7;
    row.append(td);
    $('device-rows').append(row);
  }
}

async function loadDevices() {
  const zoneId = $('zone-filter').value;
  const devices = await Api.get(zoneId ? `api/devices.php?zone_id=${encodeURIComponent(zoneId)}` : 'api/devices.php');
  const ids = new Set(floorZones.map((zone) => zone.id));
  renderDevices(floorZones.length === zones.length ? devices : devices.filter((device) => ids.has(device.zone_id)));
}

// A new fridge or water pump starts as safety-critical, as in the set-up wizard; the owner can untick it.
$('device-category').addEventListener('change', () => {
  if (editingDeviceId === null) $('device-safety').checked = ['REFRIGERATION', 'WATER_PUMP'].includes($('device-category').value);
});

$('zone-filter').addEventListener('change', () => loadDevices().catch((error) => showMessage(error.message, true)));
$('device-add').addEventListener('click', () => openDeviceForm(null));
$('device-cancel').addEventListener('click', () => closeForm('device-form', 'device-add'));

$('device-form').addEventListener('submit', async (event) => {
  event.preventDefault();
  const watt = Number($('device-watt').value);
  const body = {
    zone_id: Number($('device-zone').value),
    name: $('device-name').value.trim(),
    category: $('device-category').value,
    rated_watt: watt,
    priority: $('device-priority').value,
  };
  // CR-002: the owner of the Space sets it; the server checks the owner.
  if (!$('safety-field').hidden) body.safety_critical = $('device-safety').checked;
  if (body.name === '') {
    Fields.fail($('device-name'), 'Enter a name for the device.');
    return;
  }
  if (!Number.isInteger(watt) || watt < 1 || watt > 20000) {
    Fields.fail($('device-watt'), 'Rated watts must be a whole number from 1 to 20000.');
    return;
  }
  const id = editingDeviceId;
  if (id !== null) await SensorKeys.known();
  const opened = timesOpened['device-form'];
  const saved = await run($('device-save'), () => (id === null
    ? Api.post('api/devices.php', body)
    : Api.put(`api/devices.php?id=${id}`, { ...body, opened_with: openedWith.device })), `${body.name} was saved.${SensorKeys.renamed('device', id, editingDeviceName, body.name)}`,
  (error) => showConflict('device', id, error));
  if (saved) {
    Floors.show(zones.find((zone) => zone.id === body.zone_id)); // else a device of another floor seems lost
    await reload(); // device counts change too
    flashRow('device-rows', body.name);
    if (timesOpened['device-form'] === opened) closeForm('device-form', 'device-add');
  }
});

$('refresh').addEventListener('click', () => {
  reload();
  RoomTabs.refresh();
});

$('logout').addEventListener('click', async () => {
  try {
    await Api.post('api/auth/logout.php');
    window.location.assign('login.html');
  } catch (error) {
    showMessage(error.message, true);
  }
});

const started = (async () => { // sensor-keys.js waits for it too
  me = await Api.me();
  $('who').textContent = me.full_name;
  $('role').textContent = ROLE_NAMES[me.role];
  $('users-link').hidden = !isSuperAdmin();
  await loadZones();
})();
started.catch((error) => showMessage(error.message, true))
  // The panels wait, invisible but in place, until the first rows and the fonts are in (no layout shift).
  .finally(() => document.fonts.ready.then(() => document.querySelector('main.page').classList.remove('settling')));
