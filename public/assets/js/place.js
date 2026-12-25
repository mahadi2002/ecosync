'use strict';

// CR-005, "My place": change a place's plan (one room, a home, a floor, a building) and fill a building floor
// by floor. The server checks everything again (api/plan.php). Text is shown with textContent only.
const $ = (id) => document.getElementById(id);
const ROLE_NAMES = { SUPER_ADMIN: 'Super Admin', ADMIN: 'Admin', USER: 'User' };
const LEVELS = ['ROOM', 'HOME', 'FLOOR', 'BUILDING'];
const LEVEL_WORDS = { ROOM: 'one room', HOME: 'a home', FLOOR: 'one floor', BUILDING: 'a building' };
const LEVEL_NAMES = { ROOM: 'Room', HOME: 'Home', FLOOR: 'Floor', BUILDING: 'Building' };
const NEW = 'new';

let data = null; // {places, kits, limits}
let current = null; // the chosen place, or null for a new building

function showMessage(text, isError) {
  $('message').textContent = text;
  $('message').classList.toggle('error', isError);
  $('message').hidden = text === '';
}

function el(tag, className, text) {
  const node = document.createElement(tag);
  if (className) node.className = className;
  if (text !== undefined) node.textContent = text;
  return node;
}

function option(value, text) {
  const o = el('option', '', text);
  o.value = String(value);
  return o;
}

const plural = (n, word) => `${n} ${word}${n === 1 ? '' : 's'}`;

/* ---------- The plan ---------- */

function showPlace(place) {
  current = place;
  $('plan').hidden = place === null;
  $('auto').hidden = place === null;
  $('scan').hidden = place === null;
  $('new-name').hidden = place !== null;
  const canBuild = place === null || place.level === 'BUILDING';
  $('builder').hidden = !canBuild;
  $('builder-title').textContent = place === null ? 'Set up a new building' : 'Add floors and rooms';
  $('builder-save').textContent = place === null ? 'Create my building' : 'Add to my building';
  $('change').hidden = true;
  if (place === null) {
    suggest();
    return;
  }
  const aside = place.set_aside.rooms > 0
    ? ` ${plural(place.set_aside.rooms, 'more room')} set aside, not deleted: ${place.set_aside.names.join(', ')}${place.set_aside.rooms > place.set_aside.names.length ? ' and others' : ''}.`
    : '';
  $('plan-line').textContent = `${place.name} is on the ${LEVEL_NAMES[place.level]} plan: ${place.level === 'BUILDING' ? `${plural(place.floors.length, 'floor')}, ` : ''}${plural(place.rooms.length, 'room')} and ${plural(place.devices, 'device')} in use.${aside}${place.can_change ? '' : ' It runs the scenarios, so it stays a building.'}`;
  $('auto-rules').checked = place.auto_rules;
  showScan(place);
  $('auto-rules').disabled = !place.can_change; // the UIU building always has them
  document.querySelectorAll('input[name="level"]').forEach((input) => {
    input.checked = input.value === place.level;
    input.disabled = !place.can_change;
    input.closest('.level').classList.toggle('now', input.value === place.level);
  });
  if (canBuild) suggest();
}

function chosenLevel() {
  return document.querySelector('input[name="level"]:checked')?.value ?? null;
}

// What would happen, in words, before anything is saved.
function preview() {
  const level = chosenLevel();
  const show = current !== null && level !== null && level !== current.level;
  $('change').hidden = !show;
  if (!show) return;
  const items = level === 'ROOM' ? current.rooms : current.floors;
  const mustPick = level !== 'BUILDING' && items.length > 1;
  $('keep').hidden = !mustPick;
  if (mustPick) {
    $('keep-label').textContent = level === 'ROOM' ? 'Room to keep' : 'Floor to keep';
    $('keep-select').replaceChildren(...items.map((item) => option(item.id, item.name ?? item.label)));
  }
  changeLine();
}

// "Server, Fridge and 3 more"
const some = (names) => (names.length > 6 ? `${names.slice(0, 5).join(', ')} and ${names.length - 5} more` : names.join(', '));

function changeLine() {
  const level = chosenLevel();
  const keepId = $('keep').hidden ? null : Number($('keep-select').value);
  const parts = [];
  let leaving = [];
  if (level === 'ROOM' && keepId !== null) leaving = current.rooms.filter((room) => room.id !== keepId);
  else if (level !== 'BUILDING' && keepId !== null) leaving = current.rooms.filter((room) => room.floor_id !== keepId);
  if (leaving.length > 0) {
    parts.push(`${plural(leaving.length, 'room')} with ${plural(leaving.reduce((sum, room) => sum + room.devices, 0), 'device')} will be switched off and set aside. Their devices, schedules and history are kept, and come back when you go up again.`);
    const safety = leaving.flatMap((room) => room.safety);
    if (safety.length > 0) parts.push(`This also switches off your safety-critical ${safety.length === 1 ? 'device' : 'devices'}: ${some(safety)}. ${safety.length === 1 ? 'It stays' : 'They stay'} off until you switch ${safety.length === 1 ? 'it' : 'them'} on by hand.`);
  }
  if (level === 'BUILDING' && current.set_aside.rooms > 0) parts.push(`${plural(current.set_aside.rooms, 'room')} you set aside will come back.`);
  else if (LEVELS.indexOf(level) > LEVELS.indexOf(current.level) && current.set_aside.rooms > 0) parts.push('Rooms you set aside from this floor will come back.');
  if (level === 'BUILDING') parts.push('Then you can add floors and rooms below.');
  const kept = current.rooms.length - leaving.length;
  if (level === 'HOME' && kept === 1 && current.set_aside.rooms === 0) {
    parts.push('A home has two rooms or more. With one room the plan still shows Room; add a second room on the Rooms page and it becomes Home.');
  }
  if (parts.length === 0) parts.push('Your rooms and devices stay as they are.');
  if (current.prices[level] !== current.prices[current.level]) {
    parts.push(`The electricity price changes from ${current.prices[current.level]} to ${current.prices[level]}. All your reports use the new price, past months too.`);
  }
  $('change-line').textContent = parts.join(' ');
  $('change-save').textContent = `Change to ${LEVEL_WORDS[level]}`;
}

$('levels').addEventListener('change', () => {
  showMessage('', false); // the last change's message would name another plan than the one now picked
  preview();
});
$('keep-select').addEventListener('change', changeLine);
$('change-cancel').addEventListener('click', () => showPlace(current));

$('plan-form').addEventListener('submit', async (event) => {
  event.preventDefault();
  const level = chosenLevel();
  const body = { site_id: current.id, level };
  if (!$('keep').hidden) body[level === 'ROOM' ? 'keep_room_id' : 'keep_floor_id'] = Number($('keep-select').value);
  const aside = current.set_aside.safety;
  await run($('change-save'), async () => {
    const place = await Api.put('api/plan.php', body);
    await load(place.id);
    const left = [...place.set_aside.safety];
    const back = aside.filter((name) => !left.includes(name) || left.splice(left.indexOf(name), 1).length === 0);
    showMessage(level === 'HOME' && place.level === 'ROOM'
      ? `${place.name} still has one room, so its plan shows Room. Add a second room on the Rooms page and it becomes Home.`
      : `${place.name} is now ${LEVEL_WORDS[place.level]}.${back.length > 0 ? ` Back, but still off: ${some(back)}. Switch ${back.length === 1 ? 'it' : 'them'} on from the Dashboard.` : ''}`, false);
  });
});

/* ---------- The energy rules here ---------- */

$('auto-rules').addEventListener('change', async (event) => {
  const box = event.target;
  const place = current;
  const on = box.checked;
  await run(box, async () => {
    try {
      place.auto_rules = (await Api.patch('api/plan.php', { site_id: place.id, auto_rules: on })).auto_rules;
    } finally {
      if (current === place) box.checked = place.auto_rules;
    }
    showMessage(on ? `The energy rules now run in ${place.name}.` : `The energy rules no longer run in ${place.name}. Devices they switched off stay off until you switch them on.`, false);
  });
});

/* ---------- Who updates the rooms by QR code ---------- */

function showScan(place) {
  $('scan-line').textContent = place.caretakers
    ? `Only caretakers with the code update the rooms of ${place.name}. When one taps "Everyone has left", the room's lights, fans and ACs go off. Other people who scan only see whether the room is in use.`
    : 'Everyone who scans a room\'s QR code can say that they use the room. For a mosque, a hall or a shop, leave it to the people in charge: set a caretaker code.';
  $('scan-save').textContent = place.caretakers ? 'Change the code' : 'Caretakers only';
  $('scan-all').hidden = !place.caretakers;
  $('scan-code').value = '';
}

async function setCode(button, code) {
  const place = current;
  await run(button, async () => {
    Object.assign(place, await Api.patch('api/plan.php', { site_id: place.id, caretaker_code: code }));
    if (current === place) showScan(place);
    showMessage(code === null ? `Everyone who scans a code can check in at ${place.name} again.` : `Only caretakers with this code now update the rooms of ${place.name}. Write the code down: it is not shown again.`, false);
  });
}

$('scan-form').addEventListener('submit', (event) => {
  event.preventDefault();
  setCode($('scan-save'), $('scan-code').value.trim());
});
$('scan-all').addEventListener('click', (event) => setCode(event.target, null));

/* ---------- The building builder ---------- */

function floorName(n) {
  return n === 0 ? 'Ground floor' : `Floor ${n}`;
}

function field(tag, value, label) {
  const input = el(tag);
  input.setAttribute('aria-label', label);
  if (tag === 'select') input.append(...data.kits.map((kit) => option(kit.kind, kit.label)));
  input.value = String(value);
  return input;
}

function addRow(label, rooms, first, kind) {
  const row = el('tr');
  const cells = [['label', 'input', label, 'Floor'], ['rooms', 'input', rooms, 'Rooms'], ['first_number', 'input', first, 'First room number'], ['kind', 'select', kind, 'Kind']];
  cells.forEach(([key, tag, value, title]) => {
    const td = el('td');
    td.dataset.label = title;
    const input = field(tag, value, `${title}, ${label}`);
    input.dataset.key = key;
    if (key === 'label') input.maxLength = 50;
    if (key === 'rooms') Object.assign(input, { type: 'number', min: '0', max: String(data.limits.rooms_per_floor), inputMode: 'numeric' });
    if (key === 'first_number') Object.assign(input, { type: 'number', min: '0', max: '9999', inputMode: 'numeric' });
    input.value = String(value);
    td.append(input);
    row.append(td);
  });
  const remove = el('button', 'secondary', 'Remove');
  remove.type = 'button';
  remove.setAttribute('aria-label', `Remove ${label}`);
  remove.addEventListener('click', () => { row.remove(); total(); });
  const td = el('td');
  td.append(remove);
  row.append(td);
  $('floor-rows').append(row);
}

// The next free floor number, so new floors continue where the building ends.
function nextFloor() {
  const labels = [...(current?.floors ?? []).map((floor) => floor.label), ...rows().map((row) => row.label)];
  const numbers = labels.map((label) => (/^ground/i.test(label) ? 0 : Number(/^floor (\d+)$/i.exec(label)?.[1] ?? -1)));
  return Math.max(-1, ...numbers) + 1;
}

const clamp = (value, min, max) => Math.min(max, Math.max(min, Number.parseInt(value, 10) || 0));

function suggest() {
  $('floor-rows').replaceChildren();
  const rooms = clamp($('room-count').value, 0, data.limits.rooms_per_floor);
  const count = clamp($('floor-count').value, 1, data.limits.floors);
  for (let i = 0; i < count; i += 1) {
    const n = nextFloor();
    addRow(floorName(n), rooms, n * 100 + 1, $('room-kind').value);
  }
  total();
}

function rows() {
  return [...$('floor-rows').rows].map((row) => {
    const value = (key) => row.querySelector(`[data-key="${key}"]`).value;
    return { label: value('label').trim(), rooms: Number(value('rooms')), first_number: Number(value('first_number')), kind: value('kind') };
  });
}

// U-17: how many rooms over the account's limit this list would go; 0 or less fits. Counted as the server does: every
// place's rooms, the set-aside ones too, a corridor per floor, and a room whose name is already there is not added.
function overLimit(list) {
  const have = data.places.reduce((sum, place) => sum + place.rooms.length + place.set_aside.rooms, 0);
  const names = new Set((current?.rooms ?? []).map((room) => room.name.toLowerCase()));
  const before = names.size;
  list.forEach((row) => {
    for (let i = 0; i < Math.min(row.rooms, data.limits.rooms_per_floor); i += 1) names.add(`room ${row.first_number + i}`);
    if ($('shared').checked) names.add(`${row.label} corridor`.toLowerCase());
  });
  return have + names.size - before - data.limits.rooms;
}

function total() {
  const list = rows();
  const kit = (kind) => data.kits.find((k) => k.kind === kind);
  const rooms = list.reduce((sum, row) => sum + row.rooms, 0);
  const devices = list.reduce((sum, row) => sum + row.rooms * kit(row.kind).devices, 0) + ($('shared').checked ? list.length * 2 : 0);
  const watts = list.reduce((sum, row) => sum + row.rooms * kit(row.kind).watts, 0);
  $('builder-total').textContent = `${plural(list.length, 'floor')}, ${plural(rooms, 'room')}, ${plural(devices, 'device')}, ${(watts / 1000).toFixed(0)} kW if every room ran at once.`;
  const over = overLimit(list);
  if (over > 0) $('builder-total').textContent += ` That is ${plural(over, 'room')} too many: one account can have up to ${data.limits.rooms} rooms, corridors and rooms you already have or set aside included. Use fewer floors or rooms.`;
  $('builder-total').classList.toggle('over', over > 0);
  $('builder-save').disabled = list.length === 0 || over > 0;
  draw();
  $('kind-hint').textContent = kit($('room-kind').value).contents ? `Each room gets: ${kit($('room-kind').value).contents}.` : 'Rooms start with no devices.';
}

// The list as a small building, top floor first. A floor that did not change keeps its node, so only new ones move.
const drawn = new WeakMap(); // table row => its floor
function draw() {
  $('tower-hint').hidden = rows().length === 0;
  $('tower').replaceChildren(...[...$('floor-rows').rows].map((row) => {
    const value = (key) => row.querySelector(`[data-key="${key}"]`).value;
    const rooms = clamp(value('rooms'), 0, data.limits.rooms_per_floor);
    const key = `${rooms} ${value('kind')}`;
    const old = drawn.get(row);
    if (old?.dataset.key === key) {
      old.firstChild.textContent = value('label'); // typing a name does not make the floor drop in again
      return old;
    }
    const floor = el('div', `tower-floor ${value('kind')}`);
    floor.dataset.key = key;
    floor.append(el('b', '', value('label')), ...Array.from({ length: rooms }, () => el('i')));
    floor.addEventListener('click', () => { // the row in the list above it; a keyboard goes there directly
      row.scrollIntoView({ block: 'center' });
      row.querySelector('[data-key="rooms"]').select();
    });
    drawn.set(row, floor);
    return floor;
  }).reverse());
}

$('fill').addEventListener('click', suggest);
$('room-kind').addEventListener('change', total);
$('floor-rows').addEventListener('input', total);
$('shared').addEventListener('change', total);
$('floor-more').addEventListener('click', () => {
  if (rows().length >= data.limits.floors) {
    showMessage(`Add up to ${data.limits.floors} floors at a time.`, true);
    return;
  }
  const n = nextFloor();
  addRow(floorName(n), clamp($('room-count').value, 0, data.limits.rooms_per_floor), n * 100 + 1, $('room-kind').value);
  total();
  $('floor-rows').lastElementChild.querySelector('input').focus();
});

$('builder-form').addEventListener('submit', async (event) => {
  event.preventDefault();
  const name = $('building-name').value.trim();
  if (current === null && name === '') {
    showMessage('Give your building a name.', true);
    $('building-name').focus();
    return;
  }
  const body = { floors: rows(), shared: $('shared').checked, ...(current === null ? { name } : { site_id: current.id }) };
  await run($('builder-save'), async () => {
    const added = await Api.post('api/plan.php', body);
    await load(added.place.id);
    const skipped = added.skipped > 0 ? ` ${plural(added.skipped, 'room')} already there, left as they were.` : '';
    showMessage(`Added ${plural(added.rooms, 'room')} and ${plural(added.devices, 'device')} to ${added.place.name}.${skipped} See them on the Rooms page.`, false);
  });
});

/* ---------- Page ---------- */

async function run(button, work) {
  button.disabled = true;
  showMessage('', false);
  try {
    await work();
  } catch (error) {
    showMessage(error.message, true);
  } finally {
    button.disabled = false;
    if (!$('message').hidden) $('message').scrollIntoView({ block: 'center' });
  }
}

async function load(selectId) {
  data = await Api.get('api/plan.php');
  if ($('room-kind').options.length === 0) {
    $('room-kind').append(...data.kits.map((kit) => option(kit.kind, kit.label)));
    $('room-kind').value = 'OFFICE';
  }
  const pick = $('place-select');
  pick.replaceChildren(...data.places.map((place) => option(place.id, place.name)), option(NEW, 'New building ...'));
  $('place-pick').hidden = data.places.length === 0;
  const place = data.places.find((p) => p.id === selectId) ?? data.places[0] ?? null;
  pick.value = place === null ? NEW : String(place.id);
  showPlace(place);
}

$('place-select').addEventListener('change', (event) => {
  showMessage('', false);
  showPlace(data.places.find((place) => String(place.id) === event.target.value) ?? null);
});

$('refresh').addEventListener('click', () => load(current?.id).catch((error) => showMessage(error.message, true)));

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
  $('role').textContent = ROLE_NAMES[me.role];
  $('users-link').hidden = true;
  const query = new URLSearchParams(window.location.search);
  await load(Number(query.get('place')) || null); // from a room's QR code
  if (window.location.hash === '#scan' && current !== null) $('scan').scrollIntoView({ block: 'center' }); // it was hidden when the page opened
  if (query.has('new')) { // from the set-up page
    $('place-select').value = NEW;
    showPlace(null);
  }
})().catch((error) => showMessage(error.message, true));
