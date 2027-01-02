'use strict';

// Dashboard (FR-07, FR-08). Built on the GET api/dashboard.php shape documented in docs/api.md.
const $ = (id) => document.getElementById(id);
const ROLE_NAMES = { SUPER_ADMIN: 'Super Admin', ADMIN: 'Admin', USER: 'User' };
const LEVEL_NAMES = { LOW: 'Low', MEDIUM: 'Moderate', HIGH: 'High', UNKNOWN: 'Unknown' };
const STATUS_NAMES = { LIVE: 'live', STALE: 'last known value', NO_DATA: 'no data' };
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


let hasSavings = true; // CR-002: only the building operator's Space has a savings run
let estimate = null; // the other places: what the switch-offs saved this month, estimated
let estimateAt = 0;

let loadFailed = false; // the message on screen says that the last load failed: the next good one takes it away

function showMessage(text, isError, fromLoad = false) {
  loadFailed = fromLoad;
  $('message').textContent = text;
  $('message').classList.toggle('error', isError);
  $('message').hidden = text === '';
}

function el(tag, className, text) {
  const node = document.createElement(tag);
  if (className) node.className = className;
  if (text !== undefined) node.textContent = text; // never innerHTML: names come from users
  return node;
}

const time = (dateTime) => (dateTime ? dateTime.slice(11, 16) : '');
const watts = (w) => (w >= 1000 ? `${(w / 1000).toFixed(2)} kW` : `${w} W`);
const orDash = (value, unit) => (value === null || value === undefined ? '-' : `${value}${unit}`);

// AD-08: a load that failed says so at the badge, which would otherwise go on saying "loading" or "live".
function showLoadFailed(error) {
  $('api-status').className = 'badge status-no_data';
  $('api-status').textContent = 'Weather and carbon: could not be loaded';
  $('api-status').title = '';
  $('load-again').hidden = false;
  showMessage(error.message, true, true);
}

function renderStatus(status, carbon) {
  const badge = $('api-status');
  $('load-again').hidden = true;
  if (carbon.source === 'scenario') { // the simulated day sets the carbon, so only the weather comes from the internet
    const { status: now, fetched_at: read } = status.weather;
    badge.className = `badge status-${now.toLowerCase()}`;
    badge.textContent = `${{ LIVE: 'Weather: live', STALE: `Weather: read ${read ? Format.dateTime(read) : 'earlier'}`, NO_DATA: 'Weather: no data' }[now]}. Carbon: simulated`;
    badge.title = 'The weather is read from the internet again every few minutes. The carbon value comes from the simulated day and changes as its clock moves.';
    return;
  }
  badge.className = `badge status-${status.overall.toLowerCase()}`;
  badge.textContent = { LIVE: 'Weather and carbon: live', STALE: 'Weather and carbon: last known values', NO_DATA: 'Weather and carbon: no data' }[status.overall];
  badge.title = `Carbon: ${STATUS_NAMES[status.carbon.status]} ${time(status.carbon.fetched_at)}. `
    + `Weather: ${STATUS_NAMES[status.weather.status]} ${time(status.weather.fetched_at)}.`;
}

let lastLevel = null; // the advisory level last shown, to mark a change (LOW to HIGH and back)

function renderBanner(banner, status, carbon) {
  const changed = lastLevel !== null && lastLevel !== banner.level;
  lastLevel = banner.level;
  // also drops .reserving; .level-changed pulses the level dot once when the grid's level changes
  $('banner').className = `banner level-${banner.level.toLowerCase()}${changed ? ' level-changed' : ''}`;
  $('banner-title').textContent = banner.g_per_kwh === null ? banner.title : `${banner.title} (${banner.g_per_kwh} g CO2/kWh)`;
  // A value the scenario sets is not an API reading, so it has no fetch time (SCRUM-89).
  const stale = carbon.source === 'scenario' ? ' This is a simulated value.'
    : (status.carbon.status === 'STALE' ? ` Last updated ${Format.dateTime(status.carbon.fetched_at)}.` : '');
  $('banner-message').textContent = banner.message + stale;
  $('banner').hidden = false; // back after a failed first load, once a Refresh works
}

function renderKpis({ grid_carbon: carbon, weather, active_load: load, today_carbon: today, carbon_saved: saved }, status) {
  $('kpi-carbon').textContent = orDash(carbon.g_per_kwh, ' g/kWh');
  $('kpi-carbon-sub').textContent = carbon.source === 'scenario'
    ? `${LEVEL_NAMES[carbon.level]} (simulated)`
    : `${LEVEL_NAMES[carbon.level]}${carbon.zone ? `, ${carbon.zone === 'BD' ? 'Bangladesh' : carbon.zone} grid` : ''}`
      + (status.carbon.status === 'STALE' ? `, at ${time(status.carbon.fetched_at)}` : '');

  $('kpi-weather').textContent = orDash(weather.temperature_c, ' °C');
  $('kpi-weather-sub').textContent = weather.solar_w_m2 === null
    ? 'No weather data yet'
    : `Solar ${LEVEL_NAMES[weather.solar_level].toLowerCase()} (${weather.solar_w_m2} W/m²`
      + `${weather.solar_source === 'scenario' ? ', simulated' : ''}), clouds ${orDash(weather.cloud_cover_pct, '%')}`;

  // Counts up on the first load and moves from the old value on a change (motion.js; plain text without it).
  if (typeof EcoMotion !== 'undefined') EcoMotion.countTo($('kpi-load'), load.watts, (w) => watts(Math.round(w)));
  else $('kpi-load').textContent = watts(load.watts);
  $('kpi-load-sub').textContent = `${load.devices_on} of ${load.devices_total} devices on`;

  if (typeof EcoMotion !== 'undefined' && Number.isFinite(Number(today.kg))) {
    EcoMotion.countTo($('kpi-today'), Number(today.kg), (n) => `${Format.number(n, 2)} kg CO2`);
  } else {
    $('kpi-today').textContent = `${Format.number(today.kg, 2)} kg CO2`;
  }
  // CR-007: another place's real day is said next to UIU's simulated day, never added to it
  const other = today.real_time;
  $('kpi-today-sub').textContent = `${Format.kwh(today.kwh)} used today${other ? ` in the UIU building. Your other places, real time: ${Format.kwh(other.kwh)}` : ''}`;

  // The empty text lives in the page (data-empty), so a copy of the page can word it for its own setting.
  if (!hasSavings) {
    renderEstimate();
    return;
  }
  $('kpi-saved').textContent = saved.kg === null ? 'Not yet' : `${Format.number(saved.kg, 2)} kg CO2`;
  $('kpi-saved').classList.toggle('state', saved.kg === null); // a word, not a number: calmer size
  if (saved.kg === null) {
    $('kpi-saved-sub').textContent = $('kpi-saved-sub').dataset.empty;
  } else {
    // SCRUM-133: the trial could not find which rule saved the most, so the figure links to that table.
    const link = el('a', '', 'Saving per rule');
    link.href = 'reports.html#by-rule';
    $('kpi-saved-sub').replaceChildren(link);
  }
}

// Every place but UIU has no comparison: its card shows the estimate from the switch-offs of this month.
function renderEstimate() {
  if (!estimate) return;
  const { kwh, bdt, co2_kg: kg } = estimate;
  $('kpi-saved').textContent = `${Format.number(kwh, 2)} kWh`;
  const link = el('a', '', 'How it is counted');
  link.href = 'reports.html#saved';
  $('kpi-saved-sub').replaceChildren(kwh > 0 ? `About BDT ${Format.number(bdt, 2)} and ${Format.number(kg, 2)} kg CO2. ` : 'Nothing yet this month. ', link);
}

async function loadEstimate() {
  if (hasSavings || Date.now() - estimateAt < 300000) return; // every five minutes is enough
  estimateAt = Date.now();
  try {
    estimate = (await Api.get('api/estimated-savings.php')).totals;
    renderEstimate();
  } catch {
    if (!estimate) $('kpi-saved-sub').textContent = 'Could not be loaded';
  }
}

function meterNote(meter) {
  const today = `Measured today, real time: ${Format.number(meter.kwh_today, 3)} kWh`;
  return meter.silent
    ? [el('span', 'badge manual', 'Sensor silent'), el('span', 'muted', `Last reading ${Format.dateTime(meter.last_at)}. ${today}`)]
    : [el('span', 'muted', meter.watts === null ? today : `${today}, now ${watts(Math.round(meter.watts))}`)];
}

function deviceRow(device, zone) {
  const row = el('li', switchedDevice && switchedDevice.id === device.id ? 'device just-saved' : 'device');
  const info = el('div', 'device-info');
  const name = el('span', 'device-name', device.name);
  info.append(name, el('span', 'muted', `${CATEGORY_NAMES[device.category] ?? device.category}, ${watts(device.rated_watt)}`));
  if (device.safety_critical) info.append(el('span', 'badge safety', 'Safety-critical'), el('span', 'muted', 'Rules never switch this off'));
  if (device.override_until) {
    info.append(el('span', 'badge manual', `Manual until ${time(device.override_until)}`));
    if (!device.safety_critical && device.can_manage !== false) {
      const back = el('button', 'link-button', 'Give back to the rules');
      back.type = 'button';
      back.setAttribute('aria-label', `Give back to the rules: ${device.name}`);
      back.addEventListener('click', () => handBack(device, back));
      info.append(back);
    }
  }
  // CR-001, J3-1: a real meter counts on the real clock, whatever the simulated day says, and is never added to its totals.
  if (device.source === 'SENSOR') info.append(el('span', 'badge active', 'Sensor'));
  if (device.meter) info.append(...meterNote(device.meter));
  // SCRUM-121: the device's schedule, and the button to set one where this user may.
  const hasSchedules = typeof Schedules !== 'undefined';
  const schedule = hasSchedules ? Schedules.of(device.id) : undefined;
  if (schedule) info.append(el('span', 'badge schedule', `Scheduled: ${Schedules.describe(schedule, true)}`));

  const state = el('span', `badge state-${device.state.toLowerCase()}`, device.state);

  const share = device.state === 'ON' && zone.load_watts > 0 ? (device.now_watts ?? device.rated_watt) / zone.load_watts : 0;
  const label = el('label', `switch dial ${device.state.toLowerCase()}`);
  if (share > 0) label.title = `${Math.round(share * 100)}% of the power in ${zone.name}`;
  const input = el('input');
  input.type = 'checkbox';
  input.setAttribute('role', 'switch');
  input.checked = device.state !== 'OFF';
  input.setAttribute('aria-label', `${device.name} power`);
  input.dataset.deviceId = String(device.id);
  // SCRUM-129: a device in a place this user may not manage stays visible but cannot be switched,
  // instead of switching and then being refused by the server (403). Older answers have no flag.
  if (device.can_manage === false) input.disabled = true;
  input.addEventListener('change', () => toggle(device, input));
  label.append(input, DeviceArt.face(device, share), DeviceArt.wire(52));

  if (hasSchedules && !device.safety_critical && Schedules.canManage(zone.site_id)) {
    const button = el('button', 'link-button', schedule ? 'Edit schedule' : 'Schedule');
    button.type = 'button';
    button.dataset.scheduleDevice = String(device.id);
    button.setAttribute('aria-label', `${schedule ? 'Edit schedule' : 'Schedule'} for ${device.name}`);
    button.addEventListener('click', () => Schedules.open(device, (text) => {
      showMessage(text, false);
      refreshForSim();
    }));
    info.append(button);
  }
  row.append(info, state, label);
  return row;
}

// Zone name => occupied as last shown, to notice a change that needs a reload.
let simOccupancy = {};
let simMinute = null; // the simulated minute the figures were last loaded for

// zone.occupied comes from the server at the simulated time (scenario and QR check-ins).
// SCRUM-85: the 2-hour block with the most sun left today, from the solar forecast.
function renderBestWindow(best) {
  $('kpi-window').textContent = best ? `${best.from}–${best.to}` : 'None left today';
  $('kpi-window').classList.toggle('state', !best);
  $('kpi-window-sub').textContent = best
    ? `Most sun, about ${best.avg_w_m2} W/m²${best.source === 'scenario' ? ' (simulated)' : ''}`
    : 'No good solar window left today';
}

function climateLine(c) {
  if (!c || (c.temperature_c === null && c.co2_ppm === null && c.pm25 === null)) return null;
  const line = el('div', 'zone-climate');
  if (c.temperature_c !== null) line.append(el('span', 'climate-value', `${c.temperature_c.toFixed(1)} °C`));
  if (c.co2_ppm !== null) line.append(el('span', `climate-value${c.co2_high ? ' climate-high' : ''}`, `CO2 ${c.co2_ppm} ppm`));
  if (c.pm25 !== null) line.append(el('span', `climate-value${c.pm25_high ? ' climate-high' : ''}`, `PM2.5 ${c.pm25}`));
  if (c.co2_high) line.append(el('span', 'badge climate-warn', 'CO2 high: open a window'));
  else if (c.pm25_high) line.append(el('span', 'badge climate-warn', 'Dusty air: keep windows shut'));
  return line;
}

// Motion tied to a real change: after the viewer switches a device, its row flashes once and its room's
// load counts from the old figure to the new one. Room cards are rebuilt on every refresh, so the last
// shown loads are kept here; nothing animates on a plain refresh.
const shownZoneWatts = new Map();
let switchedDevice = null; // {id, zoneId} until the refresh after the switch has drawn it

function zoneLoad(zone) {
  const span = el('span', 'zone-load', watts(zone.load_watts));
  const before = shownZoneWatts.get(zone.id);
  shownZoneWatts.set(zone.id, zone.load_watts);
  if (switchedDevice && switchedDevice.zoneId === zone.id && before !== undefined && before !== zone.load_watts
      && typeof EcoMotion !== 'undefined') {
    span.dataset.countValue = String(before);
    EcoMotion.countTo(span, zone.load_watts, (w) => watts(Math.round(w)), 600);
  }
  return span;
}

// D-12: on a phone, a large building opens with every floor closed (floors.js), and the rooms of an open floor are one
// line each until somebody opens them. Their devices are drawn only then. A small place shows everything, as before.
const PHONE = window.matchMedia('(max-width: 640px)');
const openRooms = new Set(); // room ids, kept while the page is open
const roomsFold = () => PHONE.matches && Floors.active();
const isFolded = (zone) => roomsFold() && !openRooms.has(zone.id);

function roomToggle(zone) {
  const b = el('button', 'room-toggle', zone.name);
  b.type = 'button';
  b.dataset.room = String(zone.id);
  b.setAttribute('aria-expanded', String(!isFolded(zone)));
  b.addEventListener('click', () => {
    if (!openRooms.delete(zone.id)) openRooms.add(zone.id);
    drawZones(drawn);
    document.querySelector(`#zones [data-room="${zone.id}"]`)?.focus({ preventScroll: true });
  });
  return b;
}

function zoneCard(zone, showFloor) {
  const folded = isFolded(zone);
  const card = el('article', 'zone');
  const head = el('header', 'zone-head');
  const title = el('h4', '', roomsFold() ? undefined : zone.name);
  if (roomsFold()) title.append(roomToggle(zone));
  const { occupied } = zone;
  head.append(title);
  if (showFloor) head.append(el('span', 'muted', `Floor ${zone.floor}`));
  head.append(
    el('span', `badge ${occupied ? 'active' : ''}`, occupied ? 'Occupied' : 'Empty'),
    zoneLoad(zone),
  );
  if (folded) {
    const on = zone.devices.filter((d) => d.state !== 'OFF').length;
    head.append(el('span', 'muted room-count', `${on} of ${zone.devices.length} devices on`));
    card.append(head);
    // A warning about the air shows on a closed room too.
    if (zone.climate?.co2_high || zone.climate?.pm25_high) card.append(climateLine(zone.climate));
    return card;
  }
  // SCRUM-123: the room's temperature, CO2 and PM2.5, with a warning when the air needs changing.
  const climate = climateLine(zone.climate);
  const list = el('ul', 'devices');
  if (zone.devices.length === 0) list.append(el('li', 'muted', 'No devices in this room yet.'));
  else list.append(...zone.devices.map((device) => deviceRow(device, zone)));
  const running = zone.devices.filter((d) => d.state !== 'OFF' && !d.safety_critical && d.can_manage !== false).length;
  if (running > 1) {
    const off = el('button', 'secondary room-off', 'Turn all off');
    off.type = 'button';
    off.setAttribute('aria-label', `Turn all off in ${zone.name}`);
    off.addEventListener('click', () => roomOff(zone, running, off));
    head.append(off);
  }
  card.append(head);
  if (climate) card.append(climate);
  card.append(list);
  return card;
}

// SCRUM-110: rooms under their floor and unit, and under their site when there is more than one.
// The server sends the zones in order (site, floor, unit, name). A unit named like its floor (the
// UIU floors) gets no heading of its own. Older answers without floor_name keep the flat list.
function groupZones(zones) {
  const groups = [];
  let last = null;
  zones.forEach((zone) => {
    const key = `${zone.site_id}|${zone.floor_id}|${zone.unit_id}`;
    if (!last || last.key !== key) {
      last = { key, site: zone.site_name, siteLabel: zone.site_type_label, siteId: zone.site_id, floor: zone.floor_name, floorId: zone.floor_id, unit: zone.unit_name, zones: [] };
      groups.push(last);
    }
    last.zones.push(zone);
  });
  return groups;
}

// SCRUM-81: the device a keyboard user just switched; renderZones puts focus back on its new switch.
let refocusDevice = null;

let lastZones = []; // every room of the last answer
let drawn = []; // the rooms on the page

function renderZones(zones) {
  lastZones = zones;
  const active = document.activeElement?.dataset?.deviceId ?? refocusDevice;
  const scheduleButton = document.activeElement?.dataset?.scheduleDevice; // SCRUM-121's button, same idea
  const room = document.activeElement?.dataset?.room; // a room's own button on a phone
  drawZones(Floors.filter($('floors'), zones, () => {
    renderZones(lastZones);
    if (PHONE.matches && drawn.length > 0) $('zones').scrollIntoView(); // the floors fill a phone's screen
  }, PHONE.matches));
  // Focus goes back without scrolling: the page must never pull a person who has scrolled on back to the last switch.
  if (active !== null && active !== undefined) {
    document.querySelector(`#zones input[data-device-id="${active}"]`)?.focus({ preventScroll: true });
    refocusDevice = null;
  } else if (scheduleButton) {
    document.querySelector(`#zones button[data-schedule-device="${scheduleButton}"]`)?.focus({ preventScroll: true });
  } else if (room) {
    document.querySelector(`#zones [data-room="${room}"]`)?.focus({ preventScroll: true });
  }
}
PHONE.addEventListener('change', () => { if (lastZones.length > 0) renderZones(lastZones); }); // a phone turned on its side

// The room cards on the page, by room id, each with what it shows. A refresh replaces only the cards that changed, so
// with the clock at 60x the page stays light, scrolling is not interrupted and the devices do not start again.
const cards = new Map();
let layoutShown = null;

function cardShows(zone) {
  const plans = typeof Schedules !== 'undefined';
  return JSON.stringify([roomsFold(), isFolded(zone), zone.name, zone.floor, zone.occupied, zone.load_watts, zone.climate, plans && Schedules.canManage(zone.site_id),
    zone.devices.map((d) => [d.id, d.name, d.category, d.rated_watt, d.now_watts, d.safety_critical, d.source, d.meter, d.state, d.can_manage, d.override_until, plans ? Schedules.of(d.id) : null])]);
}

function drawZones(zones) {
  drawn = zones;
  if (zones.length === 0 && Floors.active()) {
    cards.clear();
    layoutShown = null;
    $('zones').replaceChildren(el('p', 'muted', 'Press a floor to see its rooms and switches.'));
    return;
  }
  const layout = JSON.stringify(zones.map((z) => [z.id, z.site_id, z.site_name, z.site_type_label, z.floor_id, z.floor_name, z.unit_id, z.unit_name, z.can_manage]));
  let changed = false;
  if (layout === layoutShown) {
    zones.forEach((zone) => {
      const old = cards.get(zone.id);
      const shows = cardShows(zone);
      if (old.shows === shows && !(switchedDevice && switchedDevice.zoneId === zone.id)) return;
      const card = zoneCard(zone, !zones.some((z) => z.floor_name));
      old.card.replaceWith(card);
      cards.set(zone.id, { shows, card });
      changed = true;
    });
  } else {
    cards.clear();
    drawAll(zones);
    layoutShown = layout;
    changed = true;
  }
  if (changed && typeof EcoMotion !== 'undefined') EcoMotion.watch(document.querySelectorAll('#zones .zone')); // off screen, nothing moves
}

function newCard(zone, showFloor) {
  const card = zoneCard(zone, showFloor);
  cards.set(zone.id, { shows: cardShows(zone), card });
  return card;
}

function drawAll(zones) {
  if (!zones.some((zone) => zone.floor_name)) {
    const grid = el('div', 'zones');
    grid.append(...zones.map((zone) => newCard(zone, true)));
    $('zones').replaceChildren(grid);
    return;
  }
  const manySites = new Set(zones.map((zone) => zone.site_id)).size > 1;
  const nodes = [];
  let site = null;
  let floor = null;
  groupZones(zones).forEach((group) => {
    if (manySites && group.siteId !== site) {
      // SCRUM-120: a place of type OTHER shows the user's own word for it: "Central Mosque · Mosque".
      nodes.push(el('h3', 'site-title', group.site ? (group.siteLabel ? `${group.site} · ${group.siteLabel}` : group.site) : 'Unplaced rooms'));
      // SCRUM-129: say once why this place's switches are locked.
      if (group.zones[0]?.can_manage === false) {
        nodes.push(el('p', 'muted view-only', document.documentElement.classList.contains('is-guest') ? 'View only. The owner can let you switch its devices.' : 'View only. Only the owner of this place switches its devices.'));
      }
      floor = null;
    }
    site = group.siteId;
    if (group.floorId !== floor) nodes.push(el(manySites ? 'h4' : 'h3', 'floor-title', group.floor ?? 'No floor'));
    floor = group.floorId;
    if (group.unit && group.unit !== group.floor) nodes.push(el('p', 'unit-title', group.unit));
    const grid = el('div', 'zones');
    grid.append(...group.zones.map((zone) => newCard(zone, false)));
    nodes.push(grid);
  });
  $('zones').replaceChildren(...nodes);
}

// FR-06: the server decides. On a refusal (403 safety-critical, 409 changed) the switch flips back.
async function toggle(device, input) {
  const state = input.checked ? 'ON' : 'OFF';
  // SCRUM-134: say what the label means at the moment it matters, and stop an accidental click.
  if (state === 'OFF' && device.safety_critical && device.can_manage === true
    && !window.confirm(`${device.name} is safety-critical: it is meant to stay on, so rules and schedules never switch it off.\n\nSwitch it off anyway?`)) {
    input.checked = true;
    showMessage(`${device.name} stays on. It is safety-critical, so only you can switch it off, never a rule or a schedule.`, false);
    return;
  }
  if (document.activeElement === input) refocusDevice = String(device.id); // disabling drops focus
  input.disabled = true;
  showMessage('', false);
  let changed;
  try {
    changed = await Api.post(`api/devices/toggle.php?id=${device.id}`, { state });
  } catch (error) {
    input.checked = !input.checked;
    input.disabled = false;
    if (refocusDevice !== null) input.focus({ preventScroll: true });
    refocusDevice = null;
    showMessage(error.message, true);
    return;
  }
  const until = changed.override_until ? ` Rules leave it alone until ${time(changed.override_until)}.` : '';
  showMessage(`${device.name} switched ${state}.${until}`, false);
  switchedDevice = { id: device.id, zoneId: device.zone_id };
  // New state, zone load and Active Load KPI in one go.
  refresh().then(() => { switchedDevice = null; }).catch((error) => {
    switchedDevice = null;
    input.disabled = false;
    showMessage(`${device.name} switched ${state}, but the page could not refresh: ${error.message}`, true, true);
  });
}

// UX-02: ends the manual hour early. The device stays as it is until a rule or a schedule wants something else.
async function handBack(device, button) {
  button.disabled = true;
  try {
    await Api.post(`api/devices/hand-back.php?id=${device.id}`);
  } catch (error) {
    button.disabled = false;
    showMessage(error.message, true);
    return;
  }
  refocusDevice = String(device.id); // the pressed button goes away with the badge
  showMessage(`${device.name} is given back: rules and schedules may switch it again.`, false);
  await refreshForSim();
}

// Everything in one room except safety-critical devices, each like a switch by hand (logged, 1-hour override).
async function roomOff(zone, count, button) {
  if (!window.confirm(`Turn off ${count} devices in ${zone.name}? Safety-critical devices stay on.`)) return;
  button.disabled = true;
  showMessage('', false);
  try {
    const { switched, kept_on: keptOn } = await Api.post(`api/devices/room-off.php?id=${zone.id}`);
    showMessage(`${switched} ${switched === 1 ? 'device' : 'devices'} switched off in ${zone.name}.${keptOn.length ? ` Still on: ${keptOn.join(', ')}.` : ''}`, false);
    if (cards.has(zone.id)) cards.get(zone.id).shows = null; // its button is off: draw it again
    await refreshForSim();
  } catch (error) {
    button.disabled = false;
    showMessage(error.message, true);
  }
}

// At 60x the dashboard reloads every second; the alerts follow at most every 3 seconds, and the last request is never
// dropped, so an alert raised just before Pause still shows.
let alertsAsked = 0;
let alertsTimer = null;
function askForAlerts() {
  if (typeof NavAlerts === 'undefined' || alertsTimer !== null) return;
  alertsTimer = window.setTimeout(() => {
    alertsTimer = null;
    alertsAsked = Date.now();
    NavAlerts.refresh();
  }, Math.max(0, 3000 - (Date.now() - alertsAsked)));
}

let refreshing = false;
let refreshAgain = false; // a change arrived while a refresh was on its way

// One refresh at a time, plus one more if something changed meanwhile, so no change is missed.
async function refreshForSim() {
  if (refreshing) {
    refreshAgain = true;
    return;
  }
  refreshing = true;
  do {
    refreshAgain = false;
    await refresh().catch(showLoadFailed);
  } while (refreshAgain);
  refreshing = false;
}

// While the simulation runs: device changes come from the scenario and the rules, so the
// dashboard reloads after any tick that changed something (NFR-02: within 1 second), and once
// every simulated minute, so the KPIs and "Updated at" keep up with the clock (SCRUM-105).
function onSimTick(state, changed) {
  const occupancyChanged = Object.keys(state.occupancy).some((name) => simOccupancy[name] !== state.occupancy[name]);
  simOccupancy = state.occupancy;
  const minute = state.sim_time.slice(0, 16);
  const minuteChanged = minute !== simMinute;
  simMinute = minute;
  return changed || occupancyChanged || minuteChanged ? refreshForSim() : undefined;
}

async function refresh() {
  const data = await Api.get('api/dashboard.php');
  renderStatus(data.api_status, data.kpis.grid_carbon);
  renderBanner(data.banner, data.api_status, data.kpis.grid_carbon);
  renderKpis(data.kpis, data.api_status);
  loadEstimate(); // not awaited: the rooms do not wait for it
  renderBestWindow(data.best_window ?? null);
  renderZones(data.zones);
  simOccupancy = Object.fromEntries(data.zones.map((zone) => [zone.name, zone.occupied]));
  if (loadFailed) showMessage('', false);
  $('updated').textContent = `Updated at ${time(data.generated_at)}`;
  askForAlerts(); // new alerts come with the clock
}

let started = false; // the clock, the feed and the rooms are all running

// After a failed start most of the page never began, so once the server answers again the page opens anew.
async function loadAgain() {
  if (started) {
    await refreshForSim(); // one reload at a time, so an older answer never lands last
    return;
  }
  try {
    await Api.get('api/dashboard.php');
    window.location.reload();
  } catch (error) {
    showLoadFailed(error);
  }
}
$('refresh').addEventListener('click', loadAgain);
$('load-again').addEventListener('click', async () => {
  $('load-again').disabled = true;
  await loadAgain();
  $('load-again').disabled = false;
  if ($('load-again').hidden) $('api-status').focus(); // the pressed button went away
  else $('load-again').focus();
});
// SCRUM-122: Turn off on the after-hours banner changes a device and the load.
document.addEventListener('ecosync:after-hours-answered', () => refreshForSim());

$('logout').addEventListener('click', async () => {
  try {
    await Api.post('api/auth/logout.php');
    window.location.assign('login.html');
  } catch (error) {
    showMessage(error.message, true);
  }
});

(async () => {
  const me = await Api.me();
  $('who').textContent = me.full_name;
  hasSavings = me.operator !== false;
  if (!hasSavings) $('kpi-saved-title').textContent = 'Saved this month, an estimate';
  $('role').textContent = ROLE_NAMES[me.role];
  $('users-link').hidden = me.role !== 'SUPER_ADMIN';
  // SCRUM-112: add another place later. Stays hidden where the set-up API is not there.
  Api.get('api/setup.php').then(() => { $('setup-link').hidden = false; }).catch(() => {});
  // The clock first and beside the rest, so its panel is not blank until every device is drawn.
  const clock = SimPanel.start({ onTick: onSimTick });
  clock.catch(() => {}); // awaited below, where a failure is shown
  // SCRUM-121: schedules first, so the first drawing has their badges. A server without the
  // schedules API (an older copy, the recorded demo) just shows no Schedule buttons.
  if (typeof Schedules !== 'undefined') await Schedules.load().catch(() => {});
  refreshing = true; // a tick meanwhile waits for this first load
  try {
    await refresh();
  } finally {
    refreshing = false;
  }
  ActivityFeed.start();
  const state = await clock;
  if (!refreshAgain) simMinute = state.sim_time.slice(0, 16); // the first load above is for this minute
  started = true;
  onSimTick(state, refreshAgain); // reloads if the clock or the rooms moved during the first load
})().catch((error) => {
  // A panel still reserving never got its data: hide it, so no empty gap is left. A filled one stays.
  ['banner', 'simulation'].forEach((id) => { if ($(id).classList.contains('reserving')) $(id).hidden = true; });
  showLoadFailed(error);
});
