'use strict';

// Zones and devices page (FR-04, FR-05). Uses the P2 APIs: api/zones.php and api/devices.php.
// Every check here is for convenience; the server validates again (rated_watt 1-20000, enums, roles).
const $ = (id) => document.getElementById(id);
const ROLE_NAMES = { SUPER_ADMIN: 'Super Admin', ADMIN: 'Admin/Operator' };
const TYPE_NAMES = { CLASSROOM: 'Classroom', LAB: 'Lab', OFFICE: 'Office', HOME_ROOM: 'Home room', EV_BAY: 'EV bay' };
const CATEGORY_NAMES = { HVAC: 'HVAC', LIGHTING: 'Lighting', EV_CHARGER: 'EV charger', IT_LOAD: 'IT load' };

let me = null;
let zones = [];
let editingZoneId = null;
let editingDeviceId = null;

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
const zoneName = (id) => zones.find((zone) => zone.id === id)?.name ?? `Zone ${id}`;

// Runs a write, shows the outcome and keeps the button from being pressed twice.
async function run(trigger, action, successText) {
  trigger.disabled = true;
  try {
    await action();
    showMessage(successText, false);
    return true;
  } catch (error) {
    showMessage(error.message, true);
    return false;
  } finally {
    trigger.disabled = false;
  }
}

/* Zones */

function openZoneForm(zone) {
  editingZoneId = zone ? zone.id : null;
  $('zone-form-title').textContent = zone ? `Edit ${zone.name}` : 'Add zone';
  $('zone-name').value = zone?.name ?? '';
  $('zone-floor').value = zone?.floor ?? '';
  $('zone-type').value = zone?.type ?? 'CLASSROOM';
  $('zone-description').value = zone?.description ?? '';
  $('zone-form').hidden = false;
  $('zone-name').focus();
}

function renderZones() {
  $('zone-rows').replaceChildren(...zones.map((zone) => {
    const actions = el('div', 'row-actions');
    actions.append(button('Edit', 'secondary', `Edit ${zone.name}`, () => openZoneForm(zone)));
    actions.append(button('Devices', 'secondary', `Show devices in ${zone.name}`, () => {
      $('zone-filter').value = String(zone.id);
      loadDevices().catch((error) => showMessage(error.message, true));
      $('devices-title').scrollIntoView({ behavior: 'smooth' });
    }));
    if (isSuperAdmin() && zone.qr_token) {
      // The link to print as the room's QR code (FR-13). It opens the check-in page with no login.
      const link = el('a', 'button secondary', 'Check-in page');
      link.href = `checkin.html?token=${encodeURIComponent(zone.qr_token)}`;
      link.target = '_blank';
      link.rel = 'noopener noreferrer';
      link.setAttribute('aria-label', `Check-in page for ${zone.name} (link for its QR code)`);
      actions.append(link);
    }
    if (isSuperAdmin()) {
      actions.append(button('Delete', 'danger', `Delete ${zone.name}`, async (event) => {
        if (!window.confirm(`Delete the zone "${zone.name}"?`)) return;
        // 409 while the zone still has devices, so no device history is lost.
        if (await run(event.target, () => Api.delete(`api/zones.php?id=${zone.id}`), `${zone.name} was deleted.`)) await reload();
      }));
    }
    const row = el('tr');
    row.append(
      cell(zone.name),
      cell(zone.floor, 'Floor'),
      cell(TYPE_NAMES[zone.type] ?? zone.type, 'Type'),
      cell(String(zone.device_count ?? 0), 'Devices'),
      cell(zone.description),
      cell(actions),
    );
    return row;
  }));
  if (zones.length === 0) {
    const row = el('tr');
    const td = cell('No zones yet. Add the first one.');
    td.colSpan = 6;
    row.append(td);
    $('zone-rows').append(row);
  }

  // Zone pickers in the device form and the filter.
  const options = () => zones.map((zone) => {
    const option = el('option', '', zone.name);
    option.value = String(zone.id);
    return option;
  });
  const filtered = $('zone-filter').value;
  const all = el('option', '', 'All zones');
  all.value = '';
  $('zone-filter').replaceChildren(all, ...options());
  $('zone-filter').value = zones.some((zone) => String(zone.id) === filtered) ? filtered : '';
  $('device-zone').replaceChildren(...options());
}

// After a write: a failed reload is shown, never left as an unhandled error.
const reload = () => loadZones().catch((error) => showMessage(error.message, true));

async function loadZones() {
  zones = await Api.get('api/zones.php');
  renderZones();
  await loadDevices();
}

$('zone-add').addEventListener('click', () => openZoneForm(null));
$('zone-cancel').addEventListener('click', () => { $('zone-form').hidden = true; });

$('zone-form').addEventListener('submit', async (event) => {
  event.preventDefault();
  const body = {
    name: $('zone-name').value.trim(),
    floor: $('zone-floor').value.trim(),
    type: $('zone-type').value,
    description: $('zone-description').value.trim(),
  };
  if (body.name === '' || body.floor === '') {
    showMessage('Enter a name and a floor.', true);
    return;
  }
  const id = editingZoneId;
  const saved = await run($('zone-save'), () => (id === null
    ? Api.post('api/zones.php', body)
    : Api.put(`api/zones.php?id=${id}`, body)), `${body.name} was saved.`);
  if (saved) {
    $('zone-form').hidden = true;
    await reload();
  }
});

/* Devices */

function openDeviceForm(device) {
  if (zones.length === 0) {
    showMessage('Add a zone first.', true);
    return;
  }
  editingDeviceId = device ? device.id : null;
  $('device-form-title').textContent = device ? `Edit ${device.name}` : 'Add device';
  $('device-zone').value = String(device?.zone_id ?? ($('zone-filter').value || zones[0].id));
  $('device-name').value = device?.name ?? '';
  $('device-category').value = device?.category ?? 'HVAC';
  $('device-watt').value = device?.rated_watt ?? '';
  $('device-priority').value = device?.priority ?? 'LOW';
  $('device-safety').checked = Boolean(device?.safety_critical);
  $('safety-field').hidden = !isSuperAdmin();
  $('device-form').hidden = false;
  $('device-name').focus();
}

function renderDevices(devices) {
  $('device-rows').replaceChildren(...devices.map((device) => {
    const name = el('span', '', device.name);
    const nameCell = el('div', 'name-cell');
    nameCell.append(name);
    if (device.safety_critical) nameCell.append(el('span', 'badge safety', 'Safety-critical'));

    const actions = el('div', 'row-actions');
    actions.append(button('Edit', 'secondary', `Edit ${device.name}`, () => openDeviceForm(device)));
    if (isSuperAdmin()) {
      actions.append(button('Delete', 'danger', `Delete ${device.name}`, async (event) => {
        if (!window.confirm(`Delete the device "${device.name}"? Its history goes with it.`)) return;
        if (await run(event.target, () => Api.delete(`api/devices.php?id=${device.id}`), `${device.name} was deleted.`)) await reload();
      }));
    }
    const row = el('tr');
    row.append(
      cell(nameCell),
      cell(zoneName(device.zone_id), 'Zone'),
      cell(CATEGORY_NAMES[device.category] ?? device.category, 'Category'),
      cell(`${device.rated_watt} W`, 'Watts'),
      cell(el('span', `badge state-${String(device.state).toLowerCase()}`, device.state), 'State'),
      cell(Number(device.active_hours ?? 0).toFixed(2), 'Active hours'),
      cell(Number(device.energy_kwh ?? 0).toFixed(3), 'kWh'),
      cell(actions),
    );
    return row;
  }));
  if (devices.length === 0) {
    const row = el('tr');
    const td = cell('No devices here yet.');
    td.colSpan = 8;
    row.append(td);
    $('device-rows').append(row);
  }
}

async function loadDevices() {
  const zoneId = $('zone-filter').value;
  renderDevices(await Api.get(zoneId ? `api/devices.php?zone_id=${encodeURIComponent(zoneId)}` : 'api/devices.php'));
}

$('zone-filter').addEventListener('change', () => loadDevices().catch((error) => showMessage(error.message, true)));
$('device-add').addEventListener('click', () => openDeviceForm(null));
$('device-cancel').addEventListener('click', () => { $('device-form').hidden = true; });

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
  // Only the Super Admin may set it; the server refuses it from anyone else.
  if (isSuperAdmin()) body.safety_critical = $('device-safety').checked;
  if (body.name === '') {
    showMessage('Enter a device name.', true);
    return;
  }
  if (!Number.isInteger(watt) || watt < 1 || watt > 20000) {
    showMessage('Rated watts must be a whole number from 1 to 20000.', true);
    return;
  }
  const id = editingDeviceId;
  const saved = await run($('device-save'), () => (id === null
    ? Api.post('api/devices.php', body)
    : Api.put(`api/devices.php?id=${id}`, body)), `${body.name} was saved.`);
  if (saved) {
    $('device-form').hidden = true;
    await reload(); // device counts change too
  }
});

$('logout').addEventListener('click', async () => {
  try {
    await Api.post('api/auth/logout.php');
    window.location.assign('login.html');
  } catch (error) {
    showMessage(error.message, true);
  }
});

(async () => {
  me = await Api.me();
  $('who').textContent = me.full_name;
  $('role').textContent = ROLE_NAMES[me.role];
  $('users-link').hidden = !isSuperAdmin();
  await loadZones();
})().catch((error) => showMessage(error.message, true));
