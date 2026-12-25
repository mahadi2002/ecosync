'use strict';

// Set-up wizard (SCRUM-112): type of place, name and floors, units and rooms, appliances, summary.
// Nothing is saved until "Save my place", which sends the whole place to POST api/setup.php in one
// request (one transaction on the server). Names go into the page with textContent only.
const $ = (id) => document.getElementById(id);
const ROLE_NAMES = { SUPER_ADMIN: 'Super Admin', ADMIN: 'Admin', USER: 'User' };
const LAST_STEP = 5;
const SINGLE = ['HOME', 'FLAT'];
const PLACE_NAMES = { HOME: 'home', FLAT: 'flat', OFFICE_FLOOR: 'office floor', OFFICE_BUILDING: 'office building', SOCIETY: 'society' };
const UNIT_TYPES = { FLAT: 'Flat', OFFICE: 'Office', SHOP: 'Shop', LAB: 'Lab', COMMON_AREA: 'Common area', OTHER: 'Other' };
const HOME_ROOMS = [['Bedroom', 'HOME_ROOM'], ['Living room', 'HOME_ROOM'], ['Kitchen', 'HOME_ROOM'], ['Dining room', 'HOME_ROOM'], ['Bathroom', 'HOME_ROOM'], ['Study room', 'HOME_ROOM'], ['Balcony', 'HOME_ROOM'], ['Store room', 'HOME_ROOM']];
const OFFICE_ROOMS = [['Office room', 'OFFICE'], ['Meeting room', 'OFFICE'], ['Reception', 'OFFICE'], ['Server room', 'OFFICE'], ['Classroom', 'CLASSROOM'], ['Lab', 'LAB'], ['Pantry', 'OFFICE'], ['Washroom', 'OFFICE'], ['Store room', 'OFFICE'], ['Corridor', 'COMMON'], ['Parking', 'COMMON']];
const OTHER_ROOMS = [['Main hall', 'OFFICE'], ['Room', 'OFFICE'], ['Store room', 'OFFICE'], ['Washroom', 'OFFICE'], ['Office room', 'OFFICE'], ['Prayer room', 'OFFICE'], ['Classroom', 'CLASSROOM'], ['Lab', 'LAB'], ['Kitchen', 'OFFICE'], ['Corridor', 'COMMON'], ['Parking', 'COMMON']]; // SCRUM-120
const COMMON_ROOMS = ['Corridor', 'Stairs', 'Lobby', 'Main gate', 'Parking', 'Pump room', 'Generator room', 'Rooftop', 'Guard room'].map((name) => [name, 'COMMON']);
// The type is only a label in the room list, so it is read from the room's name instead of asked. The Rooms page can change it.
const TYPES_BY_NAME = [[/class ?room|lecture/i, 'CLASSROOM'], [/\blab(oratory)?\b/i, 'LAB'], [/\bev\b|charging bay/i, 'EV_BAY'], [/corridor|lobby|stair|parking|garage|hallway|common/i, 'COMMON']];
const roomType = (room, unit) => TYPES_BY_NAME.find(([word]) => word.test(room.name))?.[1] ?? roomPresets(unit)[0][1];
// A starting guess for hours a day; the user changes it.
const HOURS_BY_KEY = {
  refrigerator: 24, deep_freezer: 24, wifi_router: 24, cctv_dvr: 24, medical_equipment: 24, microwave: 0.5, electric_kettle: 0.5, clothes_iron: 0.5, rice_cooker: 1, geyser: 1, washing_machine: 1, water_pump: 1,
  // SCRUM-120 additions
  aquarium_pump: 24, aquarium_heater: 24, incubator: 24, ips_inverter: 24, ups: 24, network_switch: 24, cctv_camera: 24, water_purifier: 24,
  oxygen_concentrator: 8, cpap: 8, street_light: 12, flood_light: 12, mosquito_killer: 10, phone_charger: 3, easy_bike_charger: 8, e_scooter_charger: 4,
  room_heater: 4, oil_heater: 4, water_heater_instant: 0.5, hair_dryer: 0.25, vacuum_cleaner: 0.5, treadmill: 1, induction_cooker: 1, electric_stove: 1,
  oven_otg: 0.5, air_fryer: 0.5, toaster: 0.25, sandwich_maker: 0.25, coffee_maker: 0.5, blender: 0.25, mixer_grinder: 0.25, juicer: 0.25,
  deep_tube_well_pump: 2, booster_pump: 2, photocopier: 2,
};
const HOURS_BY_CATEGORY = { FAN: 8, LIGHTING: 6, HVAC: 6, ENTERTAINMENT: 4, IT_LOAD: 8, REFRIGERATION: 24, KITCHEN: 1, WATER_PUMP: 1, EV_CHARGER: 3, OTHER: 2, HEATER: 4 };
const LIMITS = { count: 50, hours: 24, minWatts: 1, maxWatts: 20000 };

let me = null;
let options = { needs_setup: false, can_save: true, tariffs: {}, days_per_month: 30 };
let catalogue = [];
let state = freshState();
let nextId = 0;

function freshState() {
  return { step: 1, type: null, scope: 'WHOLE', typeLabel: '', name: '', floors: [] };
}

const uid = (prefix) => `${prefix}-${++nextId}`;
const byKey = (key) => catalogue.find((a) => a.key === key) || null;
const isSingle = () => SINGLE.includes(state.type);
const isOneRoom = () => isSingle() && state.scope === 'ROOM'; // SCRUM-120: one room skips the rooms step
const placeName = () => (state.type === 'OTHER' ? (state.typeLabel.trim() || 'place').toLowerCase() : PLACE_NAMES[state.type]);
const fmt = (value, places) => String(Estimate.round(value, places));

function el(tag, className, text) {
  const node = document.createElement(tag);
  if (className) node.className = className;
  if (text !== undefined) node.textContent = text; // never innerHTML: names come from users
  return node;
}

function showMessage(text, isError) {
  $('message').textContent = text;
  $('message').classList.toggle('error', Boolean(isError));
  $('message').setAttribute('role', isError ? 'alert' : 'status');
  $('message').hidden = text === '';
}

// ---------- The place's shape ----------

// SCRUM-129: an "Add an appliance" row starts empty, so nobody saves a ceiling fan they did not pick.
const emptyAppliance = () => ({ key: '', name: '', count: 1, watts: '', useAmps: false, amps: '', hours: '' });

function newAppliance(key) {
  const entry = byKey(key) || catalogue[0];
  return {
    key: entry.key,
    name: entry.name,
    count: 1,
    watts: entry.typical_watts,
    useAmps: false,
    amps: '',
    hours: HOURS_BY_KEY[entry.key] ?? HOURS_BY_CATEGORY[entry.category] ?? 2,
  };
}

const newUnit = (name, type) => ({ name, type, rooms: [] });

function defaultFloors(type) {
  if (type === 'OFFICE_FLOOR') return [{ label: 'Floor 1', units: [newUnit('Office 1', 'OFFICE')] }];
  if (type === 'OFFICE_BUILDING') return [{ label: 'Ground floor', units: [newUnit('Office 1', 'OFFICE')] }];
  if (type === 'SOCIETY') return [{ label: 'Block A, floor 1', units: [newUnit('Flat A1', 'FLAT')] }];
  if (type === 'OTHER') return [{ label: 'Ground floor', units: [newUnit('Main area', 'COMMON_AREA')] }];
  return [{ label: 'Main floor', units: [newUnit('', type === 'FLAT' ? 'FLAT' : 'OTHER')] }];
}

// From a home to an office or back: a flat becomes an office, and a suggested room nobody filled ("Bedroom" in an
// office) goes. A room with appliances or a name of its own stays.
function changeKind(toOffice) {
  const suggested = (toOffice ? HOME_ROOMS : OFFICE_ROOMS).map(([name]) => name.toLowerCase());
  const untouched = (room) => room.appliances.length === 0 && suggested.includes(room.name.trim().toLowerCase().replace(/ \d+$/, ''));
  state.floors.forEach((floor) => floor.units.forEach((unit) => {
    if (toOffice && unit.type === 'FLAT') Object.assign(unit, { type: 'OFFICE', name: unit.name.replace(/^Flat /, 'Office ') });
    unit.rooms = unit.rooms.filter((room) => !untouched(room));
    unit.rooms.forEach((room) => {
      if (toOffice && room.type === 'HOME_ROOM') room.type = 'OFFICE';
    });
  }));
}

function unitTypes() {
  if (!isOffice(state.type)) return UNIT_TYPES;
  const { FLAT, ...types } = UNIT_TYPES;
  return types;
}

// Keeps what the user typed when the type changes: a home or flat keeps every room in one unit,
// an office floor keeps its first floor.
const isOffice = (type) => ['OFFICE_FLOOR', 'OFFICE_BUILDING'].includes(type);

// The questions follow the chosen type at once, but the floors and rooms are only reshaped by Next: a type that is
// just passed on the way (an arrow key fires on every radio) must not cost anybody a floor.
function setType(type) {
  if (type === state.shapedAs) return;
  bringRoomsBack();
  const wasOffice = isOffice(state.shapedAs);
  const before = defaultFloors(state.shapedAs)[0];
  state.shapedAs = type;
  if (isOffice(type) !== wasOffice) changeKind(isOffice(type));
  if (state.floors.length === 1 && state.floors[0].label === before.label && state.floors[0].units.every((u) => u.rooms.length === 0)) state.floors = [];
  const rooms = state.floors.flatMap((f) => f.units.flatMap((u) => u.rooms));
  if (SINGLE.includes(type)) {
    state.floors = defaultFloors(type);
    state.floors[0].units[0].rooms = rooms;
  } else if (state.floors.length === 0 || (state.floors.length === 1 && state.floors[0].label === 'Main floor')) {
    state.floors = defaultFloors(type);
    state.floors[0].units[0].rooms = rooms;
  } else if (type === 'OFFICE_FLOOR') {
    state.floors = state.floors.slice(0, 1);
  }
}

// "One room" sets the other rooms aside; "Whole home" brings them back, with what was changed in the one room.
function bringRoomsBack() {
  if (!state.setAside) return;
  const unit = state.floors[0].units[0];
  const [first, ...others] = state.setAside;
  unit.rooms = [{ ...first, appliances: unit.rooms[0]?.appliances ?? first.appliances }, ...others];
  state.setAside = null;
}

function roomPresets(unit) {
  if (state.type === 'OTHER') return OTHER_ROOMS;
  if (unit.type === 'COMMON_AREA') return COMMON_ROOMS;
  return isOffice(state.type) ? OFFICE_ROOMS : HOME_ROOMS;
}

// SCRUM-120: one room is a home or flat whose single unit holds just one room, named like the place.
// Its appliances are kept when the name changes or the user goes back and forth.
function syncOneRoom() {
  if (!isOneRoom()) return;
  const unit = state.floors[0].units[0];
  if (unit.rooms.length > 1) state.setAside = unit.rooms;
  const first = unit.rooms[0];
  unit.rooms = [{ name: state.name.trim(), type: 'HOME_ROOM', appliances: first ? first.appliances : [] }];
}

// Shows the questions that belong to the chosen type: whole home or one room, and the custom type name.
function showTypeExtras() {
  $('scope-block').hidden = !isSingle();
  $('other-block').hidden = state.type !== 'OTHER';
  $('scope-block').querySelector('legend').textContent = state.type === 'FLAT'
    ? 'How much of the flat do you want to manage?'
    : 'How much of the home do you want to manage?';
}

// "Bedroom", then "Bedroom 2", "Bedroom 3" in the same unit.
function freeName(base, taken) {
  const used = new Set(taken.map((n) => n.trim().toLowerCase()));
  if (!used.has(base.toLowerCase())) return base;
  let i = 2;
  while (used.has(`${base} ${i}`.toLowerCase())) i++;
  return `${base} ${i}`;
}

function loadSample() {
  const fan = (n, hours) => ({ ...newAppliance('ceiling_fan'), count: n, hours });
  const bulb = (n, hours) => ({ ...newAppliance('led_bulb'), count: n, hours });
  state = freshState();
  state.type = 'FLAT';
  state.shapedAs = 'FLAT';
  state.name = 'Sample flat';
  state.floors = defaultFloors('FLAT');
  state.floors[0].units[0].rooms = [
    { name: 'Bedroom', type: 'HOME_ROOM', appliances: [fan(1, 8), bulb(2, 5)] },
    { name: 'Living room', type: 'HOME_ROOM', appliances: [fan(2, 10), { ...newAppliance('led_tube'), count: 1, hours: 6 }, { ...newAppliance('tv_led_32'), hours: 4 }, { ...newAppliance('refrigerator') }] },
  ];
  document.querySelector('input[name="type"][value="FLAT"]').checked = true;
  document.querySelector('input[name="scope"][value="WHOLE"]').checked = true;
  showTypeExtras();
  goTo(2);
  showMessage('Sample flat loaded. Press Next to walk through it and change anything you like. It is saved only if you press Save my place at the end.', false);
}

// ---------- Steps ----------

function goTo(step, focus = true) {
  // The new step slides in from the side it comes from: Next from the right, Back from the left (motion
  // tied to moving through the wizard; transform and opacity only).
  const from = state.step;
  state.step = step;
  for (let i = 1; i <= LAST_STEP; i++) $(`step-${i}`).hidden = i !== step;
  const panel = $(`step-${step}`);
  panel.classList.remove('step-fwd', 'step-back');
  if (from && from !== step) {
    void panel.offsetWidth;
    panel.classList.add(step > from ? 'step-fwd' : 'step-back');
  }
  document.querySelectorAll('#steps li').forEach((li) => {
    const n = Number(li.dataset.step);
    li.hidden = n === 3 && isOneRoom();
    li.classList.toggle('done', n < step);
    if (n === step) li.setAttribute('aria-current', 'step');
    else li.removeAttribute('aria-current');
  });
  $('back').hidden = step === 1;
  $('next').hidden = step === LAST_STEP;
  $('save').hidden = step !== LAST_STEP;
  showMessage('', false);
  ({ 2: renderNameStep, 3: renderUnits, 4: foldAppliances, 5: renderSummary }[step] || (() => {}))();
  if (focus) $(`step-${step}-title`).focus();
}

// An error of one field sits under that field and the keyboard goes there (fields.js, D-27).
function fail(text, field) {
  if (field?.matches('input, select, textarea')) {
    showMessage('', false);
    return Fields.fail(field, text);
  }
  showMessage(text, true);
  field?.focus();
  return false;
}

function checkStep(step) {
  if (step === 1) {
    if (!state.type) return fail('Choose the type of place.', document.querySelector('input[name="type"]'));
    if (state.type === 'OTHER') {
      state.typeLabel = $('type-label').value.trim();
      if (state.typeLabel === '') return fail('Say what kind of place it is, for example "Mosque".', $('type-label'));
    }
    setType(state.type);
    return true;
  }
  if (step === 2) {
    state.name = $('place-name').value.trim();
    if (state.name === '') return fail(isOneRoom() ? 'Give the room a name.' : 'Give the place a name.', $('place-name'));
    if (isOneRoom()) syncOneRoom();
    else bringRoomsBack();
    if (isSingle()) return true;
    const seen = new Set();
    for (const [i, floor] of state.floors.entries()) {
      const input = $(`floor-${i}`);
      const label = floor.label.trim();
      if (label === '') return fail('Give every floor a label.', input);
      if (seen.has(label.toLowerCase())) return fail(`Two floors are called "${label}".`, input);
      seen.add(label.toLowerCase());
    }
    return state.floors.length > 0 || fail('Add at least one floor.', $('floor-add'));
  }
  if (step === 3) {
    for (const floor of state.floors) {
      const unitNames = new Set();
      for (const unit of floor.units) {
        if (!isSingle()) {
          const name = unit.name.trim();
          if (name === '') return fail(`Give every unit on ${floor.label} a name.`, $(unit.inputId));
          if (unitNames.has(name.toLowerCase())) return fail(`${floor.label} has two units called "${name}".`, $(unit.inputId));
          unitNames.add(name.toLowerCase());
        }
        if (unit.rooms.length === 0) return fail(isSingle() ? 'Add at least one room.' : `Add at least one room to ${unit.name}.`, $(unit.addId));
        const roomNames = new Set();
        for (const room of unit.rooms) {
          const name = room.name.trim();
          if (name === '') return fail('Give every room a name.', $(room.inputId));
          if (roomNames.has(name.toLowerCase())) return fail(`Two rooms are called "${name}". Give each room its own name.`, $(room.inputId));
          roomNames.add(name.toLowerCase());
        }
      }
    }
    return true;
  }
  if (step === 4) {
    // A folded appliance is opened first, so the message has a field to sit under.
    const refuse = (a, text, id) => {
      if (!isOpen(a)) {
        a.open = true;
        renderAppliances();
      }
      return fail(text, $(id()));
    };
    for (const room of allRooms()) {
      for (const [i, a] of room.appliances.entries()) {
        if (!byKey(a.key)) return refuse(a, `${room.name}, appliance ${i + 1}: choose an appliance from the list.`, () => a.keyId);
        const where = `${room.name}, ${a.name || 'appliance'}`;
        if (!Number.isInteger(a.count) || a.count < 1 || a.count > LIMITS.count) return refuse(a, `${where}: how many must be from 1 to ${LIMITS.count}.`, () => a.countId);
        if (!Number.isFinite(a.hours) || a.hours < 0 || a.hours > LIMITS.hours) return refuse(a, `${where}: hours a day must be from 0 to 24.`, () => a.hoursId);
        const w = wattsOf(a);
        if (!Number.isInteger(w) || w < LIMITS.minWatts || w > LIMITS.maxWatts) {
          return refuse(a, a.useAmps ? `${where}: amps must give 1 to 20000 W (about 0.01 to 90.9 A).` : `${where}: watts must be a whole number from 1 to 20000.`, () => a.useAmps ? a.ampsId : a.wattsId);
        }
        if (a.name.trim().length > 90) return refuse(a, `${where}: the name must be 90 characters or fewer.`, () => a.nameId);
      }
    }
    return true;
  }
  return true;
}

function allRooms() {
  return state.floors.flatMap((f) => f.units.flatMap((u) => u.rooms.map((r) => Object.assign(r, { floorLabel: f.label, unitName: u.name }))));
}

function wattsOf(a) {
  if (a.useAmps) {
    const amps = Number(a.amps);
    return a.amps === '' || !Number.isFinite(amps) ? NaN : Estimate.wattsFromAmps(amps);
  }
  return a.watts;
}

// ---------- Step 2: name and floors ----------

function renderNameStep() {
  $('place-name').value = state.name;
  $('place-name-label').textContent = isOneRoom() ? 'Name of the room' : 'Name of the place';
  $('step-2-title').textContent = isSingle() ? 'Name' : 'Name and floors';
  const example = isOneRoom() ? 'My bedroom'
    : { FLAT: 'Flat 4B', HOME: 'Our home', SOCIETY: 'Green Society', OTHER: 'Central Mosque' }[state.type] ?? 'Lake Tower';
  $('name-hint').textContent = `For example "${example}".`;
  $('single-note').hidden = !isSingle() || isOneRoom();
  $('room-note').hidden = !isOneRoom();
  $('floors-block').hidden = isSingle();
  if (isSingle()) return;
  $('floors-hint').textContent = state.type === 'OFFICE_FLOOR'
    ? 'An office floor has one floor. Give it the label people use, for example "Level 7".'
    : state.type === 'SOCIETY'
      ? 'Add one entry for each floor you manage. With several buildings, put the building in the label, for example "Block A, floor 2".'
      : 'Add one entry for each floor, for example "Ground floor", "Level 1".';
  $('floor-add').hidden = state.type === 'OFFICE_FLOOR';
  const list = $('floor-list');
  list.replaceChildren();
  state.floors.forEach((floor, i) => {
    const li = el('li', 'edit-row');
    const label = el('label', 'sr-only', `Floor ${i + 1} label`);
    label.htmlFor = `floor-${i}`;
    const input = el('input');
    input.id = `floor-${i}`;
    input.maxLength = 50;
    input.value = floor.label;
    input.addEventListener('input', () => { floor.label = input.value; });
    li.append(label, input);
    if (state.floors.length > 1) {
      const remove = el('button', 'secondary small', 'Remove');
      remove.type = 'button';
      remove.setAttribute('aria-label', `Remove floor ${floor.label || i + 1}`);
      remove.addEventListener('click', () => {
        state.floors.splice(i, 1);
        renderNameStep();
        $('floor-add').focus();
      });
      li.append(remove);
    }
    list.append(li);
  });
}

$('floor-add').addEventListener('click', () => {
  if (state.floors.length >= 50) {
    showMessage('A set-up can have up to 50 floors.', true);
    return;
  }
  const label = freeName(`Floor ${state.floors.length + 1}`, state.floors.map((f) => f.label));
  state.floors.push({ label, units: [newUnit(state.type === 'SOCIETY' ? 'Flat 1' : 'Office 1', state.type === 'SOCIETY' ? 'FLAT' : 'OFFICE')] });
  renderNameStep();
  $(`floor-${state.floors.length - 1}`).focus();
});

// ---------- Step 3: units and rooms ----------

function select(id, choices, value, onChange) {
  const node = el('select');
  node.id = id;
  for (const [key, text] of Object.entries(choices)) {
    const option = el('option', '', text);
    option.value = key;
    node.append(option);
  }
  node.value = value;
  node.addEventListener('change', () => onChange(node.value));
  return node;
}

function field(labelText, control, className) {
  const wrap = el('div', className || 'field');
  const label = el('label', '', labelText);
  label.htmlFor = control.id;
  wrap.append(label, control);
  return wrap;
}

function textInput(id, value, max, onInput) {
  const input = el('input');
  input.id = id;
  input.maxLength = max;
  input.value = value;
  input.autocomplete = 'off';
  input.addEventListener('input', () => onInput(input.value));
  return input;
}

function renderUnits() {
  $('rooms-hint').textContent = isSingle()
    ? 'Add the rooms you want to manage. Tap a name to add it, or add another room and type its name.'
    : `Each floor has units (${isOffice(state.type) ? 'an office, a shop, a lab' : 'an office, a shop, a flat'}), and each unit has rooms.`;
  const area = $('units-area');
  area.replaceChildren();
  state.floors.forEach((floor) => {
    const floorBox = el('section', 'floor-box');
    if (!isSingle()) floorBox.append(el('h3', 'sub-title', floor.label));
    floor.units.forEach((unit, u) => floorBox.append(unitCard(floor, unit, u)));
    if (!isSingle()) {
      const addUnit = el('button', 'secondary', `Add a unit on ${floor.label}`);
      addUnit.type = 'button';
      addUnit.addEventListener('click', () => {
        if (floor.units.length >= 50) {
          showMessage('A floor can have up to 50 units.', true);
          return;
        }
        const base = state.type === 'SOCIETY' ? 'Flat' : 'Office';
        const unitType = state.type === 'SOCIETY' ? 'FLAT' : 'OFFICE';
        floor.units.push(newUnit(freeName(`${base} ${floor.units.length + 1}`, floor.units.map((x) => x.name)), unitType));
        renderUnits();
        $(floor.units[floor.units.length - 1].inputId).focus();
      });
      floorBox.append(addUnit);
    }
    area.append(floorBox);
  });
}

function unitCard(floor, unit, u) {
  const card = el('div', 'unit-card');
  if (!isSingle()) {
    const head = el('div', 'form-grid unit-head');
    unit.inputId = uid('unit-name');
    unit.typeId = uid('unit-type');
    head.append(field('Unit name', textInput(unit.inputId, unit.name, 100, (v) => { unit.name = v; })));
    head.append(field('Unit type', select(unit.typeId, unitTypes(), unit.type, (v) => {
      unit.type = v;
      renderUnits(); // other rooms are suggested
      $(unit.typeId).focus();
    })));
    card.append(head);
    if (floor.units.length > 1) {
      const remove = el('button', 'secondary small', 'Remove unit');
      remove.type = 'button';
      remove.setAttribute('aria-label', `Remove unit ${unit.name}`);
      remove.addEventListener('click', () => {
        floor.units.splice(u, 1);
        renderUnits();
      });
      card.append(remove);
    }
  }

  const list = el('ul', 'room-list');
  list.setAttribute('aria-label', isSingle() ? 'Rooms' : `Rooms in ${unit.name}`);
  unit.rooms.forEach((room, r) => {
    const li = el('li', 'room-row');
    room.inputId = uid('room-name');
    li.append(field('Room name', textInput(room.inputId, room.name, 100, (v) => { room.name = v; })));
    const remove = el('button', 'secondary small', 'Remove');
    remove.type = 'button';
    remove.setAttribute('aria-label', `Remove room ${room.name}`);
    remove.addEventListener('click', () => {
      unit.rooms.splice(r, 1);
      renderUnits();
      $(unit.addId).focus();
    });
    li.append(remove);
    list.append(li);
  });
  if (unit.rooms.length === 0) list.append(el('li', 'muted empty-row', 'No rooms yet.'));
  card.append(list);

  const chips = el('div', 'chips');
  chips.setAttribute('role', 'group');
  chips.setAttribute('aria-label', isSingle() ? 'Add a room' : `Add a room to ${unit.name}`);
  const addRoom = (name, type) => {
    if (unit.rooms.length >= 30) {
      showMessage('A unit can have up to 30 rooms.', true);
      return;
    }
    unit.rooms.push({ name: freeName(name, unit.rooms.map((x) => x.name)), type, appliances: [] });
    renderUnits();
    $(unit.rooms[unit.rooms.length - 1].inputId).focus();
  };
  roomPresets(unit).forEach(([name, type], i) => {
    const chip = el('button', 'secondary chip', `+ ${name}`);
    chip.type = 'button';
    if (i === 0) unit.addId = chip.id = uid('room-add');
    chip.addEventListener('click', () => addRoom(name, type));
    chips.append(chip);
  });
  const other = el('button', 'secondary chip', '+ Another room');
  other.type = 'button';
  other.addEventListener('click', () => addRoom('Room', roomPresets(unit)[0][1]));
  chips.append(other);
  card.append(chips);
  return card;
}

// ---------- Step 4: appliances ----------

// One appliance at a time is a form; the others are one line each, so a new one stands out.
const isOpen = (a) => a.open === true || !a.key;

function foldAppliances() {
  allRooms().forEach((room) => room.appliances.forEach((a) => { a.open = false; }));
  renderAppliances();
}

const kwhOf = (a) => Estimate.kwhPerDay(wattsOf(a), a.hours, a.count);

function showRoomTotal(room) {
  const picked = room.appliances.filter((a) => a.key);
  const sum = picked.reduce((all, a) => all + kwhOf(a), 0);
  room.totalLine.textContent = picked.length === 0 ? '' : `${picked.length} ${picked.length === 1 ? 'appliance' : 'appliances'}${Number.isFinite(sum) ? `, ${fmt(sum, 2)} kWh a day` : ''}`;
}

function renderAppliances() {
  const area = $('appliances-area');
  area.replaceChildren();
  for (const room of allRooms()) {
    const card = el('section', 'room-card');
    const title = el('h3', 'sub-title', room.name);
    card.append(title);
    if (!isSingle()) card.append(el('p', 'muted room-path', `${room.floorLabel}, ${room.unitName}`));
    room.totalLine = el('p', 'room-total');
    card.append(room.totalLine);
    const list = el('div', 'appliance-list');
    room.appliances.forEach((a, i) => list.append(isOpen(a) ? applianceRow(room, a, i) : applianceLine(room, a, i)));
    showRoomTotal(room);
    if (room.appliances.length === 0) list.append(el('p', 'muted empty-row', 'No appliances yet.'));
    card.append(list);
    const add = el('button', 'secondary add-appliance', `Add an appliance to ${room.name}`);
    add.type = 'button';
    room.addApplianceId = add.id = uid('appliance-add');
    add.addEventListener('click', () => {
      if (room.appliances.length >= 30) {
        showMessage('A room can have up to 30 appliance rows.', true);
        return;
      }
      room.appliances.push(emptyAppliance());
      foldAppliances();
      const box = $(room.appliances[room.appliances.length - 1].keyId);
      box.focus();
      box.click(); // shows the suggestions at once
    });
    card.append(add);
    area.append(card);
  }
}

// SCRUM-120: "fan" finds every fan, by name or by key; "light" and "lamp" find every bulb too.
function matchesAppliance(entry, query) {
  const q = query.toLowerCase();
  return entry.name.toLowerCase().includes(q)
    || entry.key.includes(q.replace(/\s+/g, '_'))
    || (entry.category === 'LIGHTING' && ['lights', 'lamps'].some((word) => word.startsWith(q)));
}

function numberInput(id, value, attrs, onInput) {
  const input = el('input');
  input.id = id;
  input.type = 'number';
  input.inputMode = attrs.step === '1' ? 'numeric' : 'decimal';
  Object.assign(input, { min: attrs.min, max: attrs.max, step: attrs.step });
  input.value = value;
  input.addEventListener('input', () => onInput(input.value));
  return input;
}

function removeButton(room, a, i) {
  const remove = el('button', 'secondary small', 'Remove');
  remove.type = 'button';
  remove.setAttribute('aria-label', `Remove ${a.name || `appliance ${i + 1}`} from ${room.name}`);
  remove.addEventListener('click', () => {
    room.appliances.splice(i, 1);
    renderAppliances();
    $(room.addApplianceId).focus();
  });
  return remove;
}

function openButton(a, text, open) {
  const button = el('button', 'secondary small', text);
  button.type = 'button';
  button.setAttribute('aria-label', `${text} ${a.name}`);
  button.addEventListener('click', () => {
    a.open = open;
    renderAppliances();
    $(open ? a.countId : a.editId).focus();
  });
  return button;
}

// A folded appliance: what it is, in one line.
function applianceLine(room, a, i) {
  const row = el('div', 'appliance-row folded');
  const text = el('p', 'folded-text');
  const kwh = kwhOf(a);
  text.append(el('strong', '', a.name.trim() || byKey(a.key).name), document.createTextNode(Number.isFinite(kwh) ? ` ${a.count} x ${wattsOf(a)} W, ${a.hours} h a day` : ' Check its numbers'));
  const edit = openButton(a, 'Edit', true);
  a.editId = edit.id = uid('appliance-edit');
  row.append(el('span', 'appliance-num', String(i + 1)), text, el('p', 'row-kwh', Number.isFinite(kwh) ? `${fmt(kwh, 2)} kWh a day` : ''), edit, removeButton(room, a, i));
  return row;
}

// SCRUM-120: one box. Typing suggests appliances under it; a click, or the arrow keys and Enter, picks one.
function applianceBox(a, found, pick) {
  const input = el('input');
  input.id = a.keyId;
  input.autocomplete = 'off';
  input.placeholder = 'Type a name: fan, light, computer';
  const list = el('ul', 'suggestions');
  list.id = uid('suggestions');
  list.hidden = true;
  list.setAttribute('role', 'listbox');
  list.setAttribute('aria-label', 'Appliances');
  for (const [name, value] of [['role', 'combobox'], ['aria-autocomplete', 'list'], ['aria-expanded', 'false'], ['aria-controls', list.id]]) input.setAttribute(name, value);
  input.value = byKey(a.key)?.name ?? '';
  let active = -1;

  const mark = (n) => {
    active = n;
    [...list.children].forEach((option, at) => option.setAttribute('aria-selected', String(at === n)));
    const option = list.children[n];
    if (!option) {
      input.removeAttribute('aria-activedescendant');
      return;
    }
    input.setAttribute('aria-activedescendant', option.id);
    if (option.offsetTop < list.scrollTop) list.scrollTop = option.offsetTop;
    else if (option.offsetTop + option.offsetHeight > list.scrollTop + list.clientHeight) list.scrollTop = option.offsetTop + option.offsetHeight - list.clientHeight;
  };
  const close = () => {
    list.hidden = true;
    input.setAttribute('aria-expanded', 'false');
    mark(-1);
  };
  const choose = (key) => {
    close();
    found.textContent = '';
    input.value = byKey(key).name;
    pick(key);
  };
  const open = (typed) => {
    // A number typed here is meant as "how many", not as part of a name ("AC (1.5 ton)"): keep the whole list and say so.
    const isNumber = /^[\d.,\s]+$/.test(typed);
    const query = isNumber ? '' : typed;
    const matches = query === '' ? catalogue : catalogue.filter((c) => matchesAppliance(c, query));
    const shown = matches.length > 0 ? matches : catalogue.filter((c) => matchesAppliance(c, 'other'));
    list.replaceChildren(...shown.map((c) => {
      const option = el('li', '', c.name);
      option.id = uid('suggestion');
      option.dataset.key = c.key;
      option.setAttribute('role', 'option');
      return option;
    }));
    list.hidden = false;
    input.setAttribute('aria-expanded', 'true');
    mark(query === '' ? shown.findIndex((c) => c.key === a.key) : 0);
    found.textContent = isNumber ? 'Type a name here, such as fan or light. The number goes in "How many" below.' : matches.length === 0
      ? 'No match. Try another word, or pick "Other".'
      : query === '' ? '' : `${matches.length} ${matches.length === 1 ? 'match' : 'matches'}.`;
  };

  input.addEventListener('input', () => open(input.value.trim()));
  input.addEventListener('click', () => {
    if (!list.hidden) return;
    input.select();
    open('');
  });
  input.addEventListener('keydown', (event) => {
    if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
      event.preventDefault();
      if (list.hidden) open('');
      else mark((active + (event.key === 'ArrowDown' ? 1 : -1) + list.children.length) % list.children.length);
    } else if (event.key === 'Enter' && !list.hidden) {
      event.preventDefault();
      if (active >= 0) choose(list.children[active].dataset.key);
    } else if (event.key === 'Escape' && !list.hidden) {
      event.preventDefault();
      close();
    }
  });
  list.addEventListener('mousedown', (event) => event.preventDefault()); // the box keeps the focus
  list.addEventListener('click', (event) => {
    const option = event.target.closest('[role="option"]');
    if (option) choose(option.dataset.key);
  });
  input.addEventListener('blur', () => {
    close();
    found.textContent = '';
    if (a.key) input.value = byKey(a.key).name; // text that was not picked changes nothing
  });

  const wrap = field('Find an appliance', input, 'field half suggest');
  wrap.append(list);
  return wrap;
}

function applianceRow(room, a, i) {
  const row = el('fieldset', 'appliance-row open');
  const legend = el('legend', 'sr-only', `${room.name}, appliance ${i + 1}`);
  row.append(legend);
  const head = el('p', 'appliance-head');
  head.append(el('span', 'appliance-num', String(i + 1)), el('strong', '', a.key ? byKey(a.key).name : 'New appliance'));
  row.append(head);
  const grid = el('div', 'appliance-grid');

  a.keyId = uid('appliance');
  const hint = el('p', 'hint label-hint', (byKey(a.key) || {}).label_hint || '');
  const kwh = el('p', 'row-kwh');
  const ampsNote = el('p', 'hint');
  const update = () => {
    const w = wattsOf(a);
    ampsNote.textContent = a.useAmps ? (Number.isInteger(w) && w > 0 ? `About ${w} W (estimated from amps)` : 'Type the amps from the label') : '';
    kwh.textContent = Number.isFinite(w) && Number.isFinite(a.hours) && Number.isInteger(a.count)
      ? `${fmt(Estimate.kwhPerDay(w, a.hours, a.count), 2)} kWh a day`
      : '';
    showRoomTotal(room);
  };

  const found = el('p', 'hint search-count');
  found.setAttribute('aria-live', 'polite');
  const pick = (key) => {
    if (key === a.key) return; // the same one again keeps the numbers typed for it
    const fresh = newAppliance(key);
    Object.assign(a, { key, name: fresh.name, watts: fresh.watts, hours: fresh.hours, open: true });
    renderAppliances();
    $(a.countId).focus();
  };
  // One box for what it is. Only "Other" also asks for a name, because the list does not say what it is.
  const isOther = /^other\b/i.test(byKey(a.key)?.name ?? '');
  const box = applianceBox(a, found, pick);
  box.classList.toggle('half', isOther);
  box.classList.toggle('wide', !isOther);
  grid.append(box);
  a.nameId = uid('appliance-name');
  if (isOther) grid.append(field('Name', textInput(a.nameId, a.name, 90, (v) => { a.name = v; }), 'field half'));
  grid.append(found);
  a.countId = uid('count');
  grid.append(field('How many', numberInput(a.countId, a.count, { min: 1, max: LIMITS.count, step: '1' }, (v) => { a.count = Number(v); update(); })));
  a.wattsId = uid('watts');
  a.ampsId = uid('amps');
  const watts = field('Watts (W)', numberInput(a.wattsId, a.watts, { min: 1, max: LIMITS.maxWatts, step: '1' }, (v) => { a.watts = Number(v); update(); }));
  const amps = field('Amps (A)', numberInput(a.ampsId, a.amps, { min: 0.01, max: 90.9, step: '0.01' }, (v) => { a.amps = v; update(); }));
  watts.hidden = a.useAmps;
  amps.hidden = !a.useAmps;
  grid.append(watts, amps);
  a.hoursId = uid('hours');
  grid.append(field('Hours a day', numberInput(a.hoursId, a.hours, { min: 0, max: 24, step: '0.5' }, (v) => { a.hours = v === '' ? NaN : Number(v); update(); })));
  row.append(grid);

  const ampsBox = el('label', 'check inline-check');
  const ampsCheck = el('input');
  ampsCheck.type = 'checkbox';
  ampsCheck.checked = a.useAmps;
  ampsCheck.addEventListener('change', () => {
    a.useAmps = ampsCheck.checked;
    watts.hidden = a.useAmps;
    amps.hidden = !a.useAmps;
    update();
    $(a.useAmps ? a.ampsId : a.wattsId).focus();
  });
  ampsBox.append(ampsCheck, document.createTextNode(' My label shows amps (A), not watts'));
  row.append(ampsBox, ampsNote, hint);

  const foot = el('div', 'row-foot');
  const buttons = el('div', 'row-actions');
  if (a.key) buttons.append(openButton(a, 'Done', false));
  buttons.append(removeButton(room, a, i));
  foot.append(kwh, buttons);
  row.append(foot);
  update();
  return row;
}

// ---------- Step 5: summary and save ----------

function renderSummary() {
  const rows = $('summary-rows');
  rows.replaceChildren();
  let daily = 0;
  let devices = 0;
  const rooms = allRooms();
  for (const room of rooms) {
    if (room.appliances.length === 0) {
      const tr = el('tr');
      tr.append(cell(room.name, 'Room'), cell('No appliances', 'Appliance'), cell('-', 'Count', 'num'), cell('-', 'Watts', 'num'), cell('-', 'Hours a day', 'num'), cell('0', 'kWh a day', 'num'));
      rows.append(tr);
    }
    for (const a of room.appliances) {
      const w = wattsOf(a);
      const kwh = Estimate.kwhPerDay(w, a.hours, a.count);
      daily += kwh;
      devices += a.count;
      const tr = el('tr');
      tr.append(
        cell(room.name, 'Room'),
        cell(a.name.trim() || byKey(a.key)?.name, 'Appliance'),
        cell(String(a.count), 'Count', 'num'),
        cell(a.useAmps ? `${w} (est.)` : String(w), 'Watts', 'num'),
        cell(String(a.hours), 'Hours a day', 'num'),
        cell(fmt(kwh, 2), 'kWh a day', 'num'),
      );
      rows.append(tr);
    }
  }
  const monthly = Estimate.monthlyKwh(daily);
  const tariff = Number(options.tariffs[state.type] ?? 0);
  const home = state.type === 'HOME' || state.type === 'FLAT';
  $('summary-line').textContent = isOneRoom()
    ? `${state.name}, one room with ${devices} appliance${devices === 1 ? '' : 's'}.`
    : `${state.name}, ${/^[aeiou]/i.test(placeName()) ? 'an' : 'a'} ${placeName()} with ${rooms.length} room${rooms.length === 1 ? '' : 's'} and ${devices} appliance${devices === 1 ? '' : 's'}.`;
  $('sum-daily').textContent = fmt(daily, 2);
  $('sum-monthly').textContent = fmt(monthly, 1);
  $('sum-monthly-sub').textContent = `kWh over ${Estimate.DAYS_PER_MONTH} days`;
  $('sum-bill').textContent = `${Format.number(Math.round(monthly * tariff))} BDT`;
  $('sum-tariff').textContent = `at ${Format.number(tariff, 2)} BDT per kWh${home ? ', an average: the real home price rises with the month\'s use' : ''}`;
  $('save-note').hidden = options.can_save;
  $('save-note').textContent = options.can_save ? '' : 'The demo account cannot save places. Create your own account to save yours.';
  $('save').disabled = !options.can_save;
}

function cell(text, label, className) {
  const td = el('td', className, text);
  td.dataset.label = label;
  return td;
}

function payload() {
  const rooms = (unit) => unit.rooms.map((room) => ({
    name: room.name.trim(),
    type: roomType(room, unit),
    appliances: room.appliances.map((a) => ({
      appliance_key: a.key,
      name: a.name.trim(),
      count: a.count,
      hours: a.hours,
      ...(a.useAmps ? { amps: Number(a.amps) } : { rated_watt: a.watts }),
    })),
  }));
  const base = { type: state.type, name: state.name, ...(state.type === 'OTHER' ? { type_label: state.typeLabel.trim() } : {}) };
  // SCRUM-124: optional rooftop solar size; the server checks the range.
  const solar = $('solar-kw').value.trim();
  if (solar !== '') base.solar_kw = Number(solar);
  if (isSingle()) return { ...base, scope: state.scope, rooms: rooms(state.floors[0].units[0]) };
  return {
    ...base,
    floors: state.floors.map((f) => ({ label: f.label.trim(), units: f.units.map((u) => ({ name: u.name.trim(), type: u.type, rooms: rooms(u) })) })),
  };
}

async function save() {
  for (let step = 1; step < LAST_STEP; step++) {
    if (!checkStep(step)) {
      goTo(step);
      checkStep(step);
      return;
    }
  }
  $('save').disabled = true;
  showMessage('Saving...', false);
  try {
    const result = await Api.post('api/setup.php', payload());
    const e = result.estimate;
    $('wizard').hidden = true;
    $('steps').hidden = true;
    showMessage('', false);
    $('done-line').textContent = `${result.site.name} is saved with ${result.rooms} room${result.rooms === 1 ? '' : 's'} and ${result.devices} appliance${result.devices === 1 ? '' : 's'}. `
      + `Estimate: ${e.daily_kwh} kWh a day, ${e.monthly_kwh} kWh a month, about ${Format.number(e.monthly_bdt)} BDT a month.`;
    saved = true;
    $('done').hidden = false;
    $('done-title').focus();
  } catch (error) {
    showMessage(error.message, true);
    $('save').disabled = !options.can_save;
  }
}

// ---------- Wiring ----------

$('place-types').addEventListener('change', (event) => {
  if (event.target.name === 'type') {
    state.type = event.target.value;
    showTypeExtras();
  }
});
$('scope-block').addEventListener('change', (event) => {
  if (event.target.name === 'scope') state.scope = event.target.value;
});
$('type-label').addEventListener('input', () => { state.typeLabel = $('type-label').value; });
$('place-name').addEventListener('input', () => { state.name = $('place-name').value; });
$('sample').addEventListener('click', loadSample);
$('wizard').addEventListener('submit', (event) => {
  event.preventDefault();
  if (state.step < LAST_STEP && checkStep(state.step)) goTo(state.step === 2 && isOneRoom() ? 4 : state.step + 1);
});
$('back').addEventListener('click', () => {
  if (state.step === 2) state.name = $('place-name').value.trim();
  goTo(state.step === 4 && isOneRoom() ? 2 : state.step - 1);
});
$('save').addEventListener('click', save);
$('skip').addEventListener('click', () => {
  // A user who skips the first-run wizard goes to the dashboard at the next login too.
  try { if (me) localStorage.setItem(`ecosync-setup-skipped-${me.id}`, '1'); } catch { /* storage blocked */ }
});

async function loadOptions() {
  [options, { appliances: catalogue }] = await Promise.all([Api.get('api/setup.php'), Api.get('api/appliances.php')]);
  $('next').disabled = false; // before the lists are in, opening step 1 would throw somebody back from step 2
}

$('refresh').addEventListener('click', () => {
  loadOptions().then(() => { if (state.step === LAST_STEP) renderSummary(); }).catch((error) => showMessage(error.message, true));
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
  $('users-link').hidden = me.role !== 'SUPER_ADMIN';
  await loadOptions();
  $('skip').textContent = options.needs_setup ? 'Skip for now' : 'Cancel';
  goTo(1, false);
  $('sample').disabled = false; // it needs the appliance list, which is in now
  if (new URLSearchParams(window.location.search).get('sample') === '1') loadSample();
})().catch((error) => showMessage(error.message, true));

// Refresh or Back would lose the answers, so the browser asks first once something was typed or picked.
let touched = false;
let saved = false;
$('wizard').addEventListener('input', () => { touched = true; });
window.addEventListener('beforeunload', (event) => { if (touched && !saved) event.preventDefault(); });
