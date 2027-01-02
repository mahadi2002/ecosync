'use strict';

// The floor picker of a large building: the dashboard and the Rooms page show one floor at a time
// when a user has more than BIG rooms. With fewer rooms nothing changes and no picker is drawn.
const Floors = (() => {
  const BIG = 24;
  const KEY = 'ecosync.floor';
  let shown = null; // { key, names: Set } while a floor is picked, else null

  const keyOf = (zone) => `${zone.site_id ?? ''}|${zone.floor}`;
  const isNumber = (zone) => /^\d+$/.test(String(zone.floor));
  // The basement first, then 0, 1, 2 ..., then named areas such as the campus grounds.
  function order(zone) {
    if (isNumber(zone)) return Number(zone.floor);
    return /^basement/i.test(zone.floor) ? -1 : 1000;
  }
  function label(zone) {
    if (zone.floor_name) return zone.floor_name;
    if (!isNumber(zone)) return zone.floor;
    return String(zone.floor) === '0' ? 'Ground floor' : `Floor ${zone.floor}`;
  }
  function saved() { try { return sessionStorage.getItem(KEY); } catch { return null; } }
  function save(key) { try { sessionStorage.setItem(KEY, key); } catch { /* the choice lasts until the page closes */ } }

  function group(zones) {
    const floors = new Map();
    zones.forEach((zone) => {
      const key = keyOf(zone);
      if (!floors.has(key)) floors.set(key, { key, label: label(zone), order: order(zone), site: zone.site_name ?? '', zones: [] });
      floors.get(key).zones.push(zone);
    });
    return [...floors.values()].sort((a, b) => a.site.localeCompare(b.site) || a.order - b.order);
  }

  function text(tag, className, content) {
    const node = document.createElement(tag);
    node.className = className;
    node.textContent = content;
    return node;
  }

  function floorButton(floor, most, manySites, pick, mayClose) {
    const b = document.createElement('button');
    b.type = 'button';
    b.className = 'floor';
    b.dataset.floor = floor.key;
    b.setAttribute('aria-pressed', String(floor.key === shown.key));
    const rooms = `${floor.zones.length} ${floor.zones.length === 1 ? 'room' : 'rooms'}`;
    b.append(text('span', 'floor-name', manySites ? `${floor.site}: ${floor.label}` : floor.label));
    if (floor.zones[0].load_watts === undefined) { // the Rooms page: no live figures
      b.append(text('span', 'floor-meta', rooms));
    } else {
      const kw = floor.watts / 1000;
      b.append(
        text('span', 'floor-load', `${kw.toFixed(kw < 10 ? 1 : 0)} kW`),
        text('span', 'floor-meta', `${floor.zones.filter((zone) => zone.occupied).length} of ${rooms} in use`),
      );
      const bar = text('span', 'floor-bar', '');
      const fill = document.createElement('i');
      fill.style.transform = `scaleX(${most > 0 ? floor.watts / most : 0})`;
      bar.append(fill);
      b.append(bar);
    }
    b.addEventListener('click', () => {
      if (floor.key !== shown.key) save(floor.key);
      else if (mayClose) save('');
      else return;
      pick();
    });
    return b;
  }

  /**
   * Draws the picker into holder and returns the rooms to show: one floor's, or all in a small place.
   * mayClose (the dashboard on a phone, D-12): no floor is open until one is pressed, and pressing it again closes it.
   */
  function filter(holder, zones, onPick, mayClose = false) {
    if (zones.length <= BIG) {
      holder.hidden = true;
      holder.replaceChildren();
      shown = null;
      return zones;
    }
    const floors = group(zones);
    floors.forEach((floor) => { floor.watts = floor.zones.reduce((sum, zone) => sum + (Number(zone.load_watts) || 0), 0); });
    // First visit: the floor of the oldest room, which in the UIU building is the pilot floor.
    const oldest = zones.reduce((a, b) => (b.id < a.id ? b : a));
    const current = floors.find((floor) => floor.key === saved()) ?? (mayClose ? null : floors.find((floor) => floor.key === keyOf(oldest)));
    shown = { key: current?.key ?? null, names: new Set((current?.zones ?? []).map((zone) => zone.name)) };
    const focused = document.activeElement?.dataset?.floor;
    const most = Math.max(...floors.map((floor) => floor.watts));
    const manySites = new Set(floors.map((floor) => floor.site)).size > 1;
    holder.replaceChildren(...floors.map((floor) => floorButton(floor, most, manySites, onPick, mayClose)));
    holder.hidden = false;
    if (focused) [...holder.children].find((b) => b.dataset.floor === focused)?.focus({ preventScroll: true });
    document.dispatchEvent(new CustomEvent('ecosync:floor'));
    return current?.zones ?? [];
  }

  return {
    filter,
    show: (zone) => { if (zone) save(keyOf(zone)); }, // the next drawing starts on this room's floor
    /** "Ground floor", "Floor 3", or the name the owner gave it. */
    label,
    /** Whether a floor is picked, i.e. the user has many rooms. */
    active: () => shown !== null,
    /** After a room is saved: show the floor it is on. */
    showRoom(zones, name) {
      const zone = zones.find((z) => z.name === name);
      if (shown && zone) save(keyOf(zone));
    },
    /** Whether a room belongs to the floor on screen; always true in a small place. */
    includes: (roomName) => shown === null || shown.names.has(roomName),
  };
})();
