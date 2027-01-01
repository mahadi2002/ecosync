'use strict';

// Stand-in for public/assets/js/api.js on the showcase site (SCRUM-68).
// Same members: session, me, get, post, put, patch, delete. Every answer comes from the
// recording in ../data/ (made by site/recorder/record.php from the app's own classes) plus
// what this visitor did. No network calls except reading those JSON files.
// SCRUM-127: a visitor's own account and place, kept in this browser's localStorage.
// SCRUM-128: schedules, after-hours alerts, rooftop solar, the monthly and yearly summaries and the
// Eco Board, each worked out from the recording and the visitor's own input, never made up.
const Api = (() => {
  const DATA = new URL('../data/', document.currentScript.src).href;
  const CHECKINS_KEY = 'ecosync-demo-checkins'; // { "Room 301": { occupied, minute } }, shared by tabs
  const CLOCK_KEY = 'ecosync-demo-clock'; // minute of the dashboard's clock, read by the check-in tab
  const DAY_SECONDS = 86399;
  const MAX_REAL_SECONDS_PER_TICK = 5; // the engine's cap
  const SPEEDS = [1, 10, 60];
  const OVERRIDE_MINUTES = 60;
  const USER = { id: 0, full_name: 'Demo visitor', role: 'USER', status: 'ACTIVE' };
  // SCRUM-127: the visitor's accounts, who is logged in, and the places they set up (shared by tabs, kept on reload).
  const ACCOUNTS_KEY = 'ecosync-demo-accounts';
  const SESSION_KEY = 'ecosync-demo-session';
  const PLACES_KEY = 'ecosync-demo-places';
  // SCRUM-128: the visitor's schedules and their settings for the pilot floor (solar, working hours, auto-off marks).
  const SCHEDULES_KEY = 'ecosync-demo-schedules';
  const PILOT_KEY = 'ecosync-demo-pilot';
  const PILOT = { id: 1, name: 'UIU campus', type: 'CAMPUS' }; // the seed's site 1, where the recorded rooms are
  // Dawn and dusk at UIU on the recorded day, from the app's SunTimes (date_sun_info for Dhaka, 21 Dec 2026).
  const SUN = { dawn: '06:34', dusk: '17:17' };
  const DEFAULT_HOURS = { work_start: '09:00', work_end: '18:00', work_days: ['MON', 'TUE', 'WED', 'THU', 'FRI', 'SAT', 'SUN'], grace_minutes: 30 };
  const DAYS = ['MON', 'TUE', 'WED', 'THU', 'FRI', 'SAT', 'SUN'];
  const PERFORMANCE_RATIO = 0.75; // SolarMath::PERFORMANCE_RATIO
  // The login and sign-up pages show their form to anyone not logged in to an account of their own.
  const AUTH_PAGE = document.getElementById('login-form') !== null || document.getElementById('signup-form') !== null;

  // Only the dashboard runs the clock. The other pages read the minute it last published, so their
  // alerts, activity and "Updated at" match it; with no dashboard visit yet they show the whole day.
  const ON_DASHBOARD = document.getElementById('simulation') !== null;

  let loaded = null;
  const clock = { seconds: ON_DASHBOARD ? 0 : (publishedMinute(null) ?? DAY_SECONDS / 60) * 60, speed: 60, running: false, lastTickMs: null };
  const toggles = new Map(); // device id => { state, override_until, base, minute } until reset or reload
  const readAlerts = new Set(); // alert ids this visitor marked read, until reload
  const keptOn = new Map(); // SCRUM-128: device id => minute until which an after-hours "Keep on" holds, until reset or reload
  let setupData = null; // SCRUM-127: setup.json, loaded by the set-up pages only

  const fail = (status, message) => Object.assign(new Error(message), { status });

  // The same rule as DashboardService::activeLoadWatts (checked against the recording in site/tests/demo.mjs).
  function activeLoadWatts(devices) {
    return devices.reduce((sum, d) => (d.state === 'ON' ? sum + (d.now_watts ?? d.rated_watt) : sum), 0);
  }

  // DashboardRepository::devices: what an ON device draws now, its latest reading of the day so far, else its rated watts.
  function nowWatts(data, device, minute) {
    if (device.state !== 'ON') return device.rated_watt;
    const reading = eventsBetween(data, 'events', -1, minute).filter((e) => e.type === 'reading' && e.target === device.name).at(-1);
    return reading === undefined ? device.rated_watt : Math.round(reading.value);
  }

  async function load() {
    if (loaded === null) {
      loaded = (async () => {
        try {
          const [timeline, refusals, checkin, extras] = await Promise.all(
            ['timeline', 'refusals', 'checkin', 'extras'].map(async (name) => {
              const response = await fetch(`${DATA}${name}.json`, { credentials: 'omit' });
              if (!response.ok) throw new Error(`HTTP ${response.status}`);
              return response.json();
            }),
          );
          return prepare(timeline, refusals, checkin, extras);
        } catch {
          loaded = null;
          throw fail(0, 'Cannot reach the server. Try again.');
        }
      })();
    }
    return loaded;
  }

  // Entries hold only what changed: lay them over each other so every minute has a full state.
  function prepare(timeline, refusals, checkin, extras) {
    const full = [];
    let state = {};
    for (const entry of timeline) {
      state = { ...state, ...entry };
      full.push(state);
    }
    // SCRUM-128: when each recorded device changed state, for "on since" in after-hours alerts.
    const changes = new Map();
    full.forEach((entry, i) => entry.devices.forEach((d) => {
      const before = i === 0 ? undefined : full[i - 1].devices.find((x) => x.id === d.id)?.state;
      if (before !== d.state) {
        if (!changes.has(d.id)) changes.set(d.id, []);
        changes.get(d.id).push([entry.minute, d.state]);
      }
    }));
    pilotFloors = [...new Set(timeline[0].zones.map((z) => String(z.floor)))].sort((a, b) => Number(a) - Number(b));
    return {
      timeline, full, refusals, checkin, changes,
      extras: { ...extras, alerts: shownAlerts(extras.alerts, timeline) }, day: timeline[0].sim_time.slice(0, 10),
    };
  }

  // SCRUM-105: the demo never calls the weather or carbon API (the recording holds sample values),
  // so "API is not responding" would be noise. A recording made before AlertService stopped raising
  // empty-room and after-hours alerts for safety-critical devices may still hold those: they go too.
  function shownAlerts(alerts, timeline) {
    const safety = new Set(timeline[0].devices.filter((d) => d.safety_critical).map((d) => d.id));
    return alerts.filter((a) => a.type !== 'API_DOWN'
      && !(safety.has(a.device_id) && (a.type === 'EMPTY_ZONE' || a.type === 'AFTER_HOURS')));
  }

  const clockMinute = () => Math.floor(clock.seconds / 60);

  function entryAt(data, minute) {
    let found = data.full[0];
    for (const entry of data.full) {
      if (entry.minute > minute) break;
      found = entry;
    }
    return found;
  }

  const pad = (n) => String(n).padStart(2, '0');
  const stamp = (data, seconds) => `${data.day} ${pad(Math.floor(seconds / 3600))}:${pad(Math.floor(seconds / 60) % 60)}:${pad(seconds % 60)}`;

  function readJson(key, fallback) {
    try {
      return JSON.parse(window.localStorage.getItem(key)) ?? fallback;
    } catch {
      return fallback;
    }
  }

  const readCheckins = () => readJson(CHECKINS_KEY, {});

  // Occupancy by zone name at a minute: the recording, with a visitor's check-in on top until the
  // recording changes that room after the check-in (the latest log row wins, as in the app).
  function occupancyAt(data, minute) {
    const occupancy = { ...entryAt(data, minute).occupancy };
    for (const [name, mine] of Object.entries(readCheckins())) {
      if (!(name in occupancy) || mine.minute > minute) continue;
      const changedSince = data.full.some((e, i) => e.minute > mine.minute && e.minute <= minute
        && e.occupancy[name] !== (data.full[i - 1]?.occupancy[name]));
      if (!changedSince) occupancy[name] = mine.occupied;
    }
    return occupancy;
  }

  // The recorded devices as the visitor sees them: the recording, then their schedules and after-hours
  // answers (SCRUM-128), then their own switches until the recording or a schedule moves that device.
  function devicesAt(data, minute) {
    const devices = structuredClone(entryAt(data, minute).devices);
    for (const device of devices) {
      const base = baseState(data, device, minute);
      const mine = toggles.get(device.id);
      if (mine && mine.base !== base) toggles.delete(device.id); // the recording or a schedule changed it since
      if (toggles.has(device.id)) {
        Object.assign(device, { state: mine.state, override_until: mine.override_until });
      } else {
        device.state = base;
        if (autoOffNow(data, device, PILOT.id, minute, onSinceRecorded(data, device.id, minute))) device.state = 'OFF';
      }
      device.now_watts = nowWatts(data, device, minute);
    }
    return devices;
  }

  // Every device: the recorded floor and the visitor's own places (SCRUM-127), as at this minute.
  function allDevicesAt(data, minute) {
    return [...devicesAt(data, minute), ...placeDevicesAt(data, minute)];
  }

  function eventsBetween(data, key, fromMinute, toMinute) {
    return data.timeline.filter((e) => e.minute > fromMinute && e.minute <= toMinute).flatMap((e) => e[key] ?? []);
  }

  function simState(data, events = [], decisions = []) {
    const minute = clockMinute();
    publishClock(minute);
    return {
      mode: 'simulation',
      scenario: { id: 1, name: 'UIU weekday' },
      sim_time: stamp(data, clock.seconds),
      speed: clock.speed,
      running: clock.running,
      day_over: clock.seconds >= DAY_SECONDS,
      occupancy: occupancyAt(data, minute),
      events,
      rule_decisions: decisions,
    };
  }

  function publishClock(minute) {
    if (!ON_DASHBOARD) return;
    try {
      window.localStorage.setItem(CLOCK_KEY, String(minute));
    } catch { /* storage blocked: the check-in tab then uses 00:00 */ }
  }

  // Moves the clock like SimulationEngine::advance and returns what happened on the way.
  function advance(data, simSeconds) {
    const from = clock.seconds;
    const to = Math.min(from + Math.max(simSeconds, 0), DAY_SECONDS);
    if (to === from) {
      if (from >= DAY_SECONDS) clock.running = false;
      return simState(data);
    }
    clock.seconds = to;
    if (to >= DAY_SECONDS) {
      clock.running = false;
      clock.lastTickMs = null;
    }
    const fromMinute = from === 0 ? -1 : Math.floor(from / 60);
    const toMinute = Math.floor(to / 60);
    return simState(data, eventsBetween(data, 'events', fromMinute, toMinute), eventsBetween(data, 'rule_decisions', fromMinute, toMinute));
  }

  function control(data, body) {
    switch (body.action) {
      case 'play':
        if (clock.seconds >= DAY_SECONDS) throw fail(409, 'The simulated day is over. Reset it to play again.');
        clock.running = true;
        clock.lastTickMs = Date.now();
        return simState(data);
      case 'pause':
        clock.running = false;
        clock.lastTickMs = null;
        return simState(data);
      case 'speed':
        if (!SPEEDS.includes(body.speed)) throw fail(422, 'speed must be 1, 10 or 60');
        clock.speed = body.speed;
        if (clock.running) clock.lastTickMs = Date.now();
        return simState(data);
      case 'step': {
        const minutes = body.minutes ?? 15;
        if (!Number.isInteger(minutes) || minutes < 1 || minutes > 240) throw fail(422, 'minutes must be a whole number from 1 to 240');
        return advance(data, minutes * 60);
      }
      case 'reset': {
        // The online demo holds one recorded day; the Planner compares the others (SCRUM-82, SCRUM-84).
        const recorded = 1; // simState's recorded scenario, the UIU weekday
        if (body.scenario_id !== undefined && body.scenario_id !== null && body.scenario_id !== recorded) {
          throw fail(409, 'The online demo replays the recorded UIU weekday only. Compare the other days on the Planner page.');
        }
      }
        clock.seconds = 0;
        clock.running = false;
        clock.lastTickMs = null;
        toggles.clear();
        keptOn.clear();
        return simState(data);
      default:
        throw fail(422, 'action must be play, pause, speed, step or reset');
    }
  }

  function tick(data) {
    if (!clock.running) return simState(data);
    const now = Date.now();
    const realSeconds = clock.lastTickMs === null ? 0 : (now - clock.lastTickMs) / 1000;
    clock.lastTickMs = now;
    return advance(data, Math.floor(Math.min(Math.max(realSeconds, 0), MAX_REAL_SECONDS_PER_TICK) * clock.speed));
  }

  function dashboard(data) {
    const minute = clockMinute();
    const answer = structuredClone(entryAt(data, minute).dashboard);
    const devices = allDevicesAt(data, minute);
    const occupancy = occupancyAt(data, minute);
    for (const zone of answer.zones) {
      const mine = devices.filter((d) => d.zone_id === zone.id);
      zone.devices = zone.devices.map((d) => mine.find((m) => m.id === d.id) ?? d);
      zone.load_watts = activeLoadWatts(zone.devices);
      zone.occupied = occupancy[zone.name] ?? zone.occupied;
      Object.assign(zone, pilotZone(zone));
    }
    // SCRUM-127: the visitor's own rooms after the pilot floor, grouped by their place, floor and unit.
    for (const zone of placeZones()) {
      const own = devices.filter((d) => d.zone_id === zone.id);
      answer.zones.push({ ...zone, occupied: false, load_watts: activeLoadWatts(own), devices: own });
    }
    answer.kpis.active_load = {
      watts: activeLoadWatts(devices),
      devices_on: devices.filter((d) => d.state === 'ON').length,
      devices_total: devices.length,
    };
    answer.kpis.today_carbon = todayCarbon(data, answer.kpis.today_carbon);
    // The savings run compares the whole day, so its figure shows once the day has been played.
    if (answer.kpis.carbon_saved.kg === null && clock.seconds >= DAY_SECONDS && data.extras.savings.latest) {
      const run = data.extras.savings.latest;
      answer.kpis.carbon_saved = { kg: Math.round(Number(run.co2_saved_kg) * 100) / 100, run_at: run.created_at };
    }
    answer.generated_at = stamp(data, clock.seconds);
    return answer;
  }

  // SCRUM-105: the recording has the day's energy only where readings changed it (every 30 minutes or
  // so). In between, the figure moves in a straight line from one recorded value to the next, so the
  // KPI follows the clock minute by minute and still equals the recording at each recorded minute.
  function todayCarbon(data, recorded) {
    const seconds = clock.seconds;
    let before = null;
    let after = null;
    for (const entry of data.timeline) {
      if (!entry.dashboard) continue;
      if (entry.minute * 60 <= seconds) before = entry;
      else {
        after = entry;
        break;
      }
    }
    if (before === null || after === null) return recorded;
    const a = before.dashboard.kpis.today_carbon;
    const b = after.dashboard.kpis.today_carbon;
    const share = (seconds - before.minute * 60) / ((after.minute - before.minute) * 60);
    const between = (x, y, places) => Math.round((x + (y - x) * share) * 10 ** places) / 10 ** places;
    return { kwh: between(a.kwh, b.kwh, 3), kg: between(a.kg, b.kg, 2) };
  }

  function zones(data) {
    const minute = clockMinute();
    const occupancy = occupancyAt(data, minute);
    const devices = placeDevicesAt(data, minute);
    return [
      ...structuredClone(entryAt(data, minute).zones).map((z) => ({ ...z, occupied: occupancy[z.name] ?? z.occupied, ...pilotZone(z) })),
      ...placeZones().map((z) => ({
        ...z, description: '', occupied: false, last_occupied_at: null, qr_token: null, created_at: `${data.day} 00:00:00`,
        device_count: devices.filter((d) => d.zone_id === z.id).length,
      })),
    ];
  }

  function devices(data, query) {
    const all = allDevicesAt(data, clockMinute());
    const zoneId = query.get('zone_id');
    if (zoneId === null || zoneId === '') return all;
    if (!Number.isInteger(Number(zoneId)) || Number(zoneId) <= 0) throw fail(422, 'A valid zone_id filter is required.');
    const known = zones(data).some((z) => z.id === Number(zoneId));
    if (!known) throw fail(404, 'Zone not found.');
    return all.filter((d) => d.zone_id === Number(zoneId));
  }

  // The recording decides: DeviceToggleService::checkManualChange was run for every case.
  // POST api/devices/room-off.php?id=<room>: DeviceToggleService::roomOff, one switch at a time.
  function roomOff(data, query) {
    const on = allDevicesAt(data, clockMinute()).filter((d) => d.zone_id === Number(query.get('id')) && d.state !== 'OFF');
    const answer = { switched: 0, kept_on: [] };
    on.forEach((d) => {
      try {
        if (d.safety_critical) throw fail(403, '');
        toggle(data, new URLSearchParams({ id: String(d.id) }), { state: 'OFF' });
        answer.switched += 1;
      } catch {
        answer.kept_on.push(d.name);
      }
    });
    return answer;
  }

  function toggle(data, query, body) {
    if (body.state !== 'ON' && body.state !== 'OFF') throw fail(422, 'state must be ON or OFF');
    const minute = clockMinute();
    const device = allDevicesAt(data, minute).find((d) => d.id === Number(query.get('id')));
    if (!device) throw fail(404, 'Device not found');
    const output = () => ({
      id: device.id,
      zone_id: device.zone_id,
      name: device.name,
      state: device.state,
      safety_critical: device.safety_critical,
      override_until: device.override_until,
    });
    if (device.state === body.state) return output();

    const refusal = data.refusals[`${device.state}>${body.state}|${device.safety_critical ? 1 : 0}|${device.category}`];
    if (refusal) throw fail(refusal.status, refusal.message);

    const until = stamp(data, Math.min(clock.seconds + OVERRIDE_MINUTES * 60, DAY_SECONDS));
    if (isPlaceDevice(device.id)) {
      setPlaceDeviceState(device.id, body.state, minute); // the visitor's own device: kept in this browser
    } else {
      const recorded = entryAt(data, minute).devices.find((d) => d.id === device.id);
      toggles.set(device.id, { state: body.state, override_until: until, base: baseState(data, recorded, minute), minute });
    }
    device.state = body.state;
    device.override_until = until;
    return output();
  }

  // POST api/devices/hand-back.php?id=<device>: the switch by hand is forgotten, so the recorded day decides again.
  function handBack(data, query) {
    const id = Number(query.get('id'));
    toggles.delete(id);
    const device = allDevicesAt(data, clockMinute()).find((d) => d.id === id);
    if (!device) throw fail(404, 'Device not found');
    return { id, zone_id: device.zone_id, name: device.name, state: device.state, safety_critical: device.safety_critical, override_until: device.override_until };
  }

  function zoneForToken(data, token) {
    const name = typeof token === 'string' ? data.checkin.tokens[token] : undefined;
    if (name === undefined) throw fail(data.checkin.bad_token.status, data.checkin.bad_token.message);
    return name;
  }

  function publicZone(data, name, occupied) {
    const zone = entryAt(data, 0).zones.find((z) => z.name === name);
    return { name, floor: zone ? zone.floor : 0, occupied };
  }

  function publishedMinute(fallback) {
    try {
      const raw = window.localStorage.getItem(CLOCK_KEY);
      const minute = Number(raw);
      return raw !== null && Number.isInteger(minute) && minute >= 0 ? Math.min(minute, Math.floor(DAY_SECONDS / 60)) : fallback;
    } catch {
      return fallback;
    }
  }

  const checkinMinute = () => publishedMinute(0);

  function occupancyApi(data, method, query, body) {
    if (method === 'GET') {
      const name = zoneForToken(data, query.get('token'));
      return { zone: publicZone(data, name, occupancyAt(data, checkinMinute())[name] ?? false), leave: 'ANY' }; // the visitor plays the owner
    }
    if (typeof body.occupied !== 'boolean') throw fail(422, 'occupied must be true or false');
    const name = zoneForToken(data, body.token);
    const minute = checkinMinute();
    const mine = readCheckins();
    mine[name] = { occupied: body.occupied, minute };
    window.localStorage.setItem(CHECKINS_KEY, JSON.stringify(mine)); // other tabs get the storage event
    return { zone: publicZone(data, name, body.occupied), leave: 'ANY', sim_time: stamp(data, minute * 60) };
  }

  // Alerts and activity appear as the clock reaches them: the dashboard's own clock there, the minute it
  // last published on the other pages (the whole day if the dashboard was not opened yet).
  const visibleMinute = () => clockMinute();
  const minuteOf = (simTime) => Number(simTime.slice(11, 13)) * 60 + Number(simTime.slice(14, 16));

  // GET api/alerts.php?unread=1&limit=N, newest first, like AlertService::list.
  function alerts(data, query) {
    const limit = query.has('limit') ? Number(query.get('limit')) : 50;
    if (!Number.isInteger(limit) || limit < 1 || limit > 200) throw fail(422, 'limit must be from 1 to 200');
    const upTo = visibleMinute();
    return data.extras.alerts
      .filter((a) => a.sim_time === null || minuteOf(a.sim_time) <= upTo)
      .map((a) => ({ ...a, is_read: a.is_read || readAlerts.has(a.id) }))
      .filter((a) => query.get('unread') !== '1' || !a.is_read)
      .slice(0, limit);
  }

  // Every alert so far with its room, for the grouped views (AlertRepository::groups and list).
  function alertsWithRoom(data) {
    const byZone = new Map(zones(data).map((z) => [z.id, z]));
    const zoneOf = new Map(allDevicesAt(data, visibleMinute()).map((d) => [d.id, byZone.get(d.zone_id)]));
    const upTo = visibleMinute();
    return data.extras.alerts
      .filter((a) => a.sim_time === null || minuteOf(a.sim_time) <= upTo)
      .map((a) => ({ ...a, is_read: a.is_read || readAlerts.has(a.id), zone: zoneOf.get(a.device_id) ?? null }));
  }

  // GET api/alerts.php?view=groups: one group for each kind of alert in each room, the newest first.
  function alertGroups(data, query) {
    const order = ['INFO', 'WARNING', 'CRITICAL'];
    const grouped = (list) => {
      const out = new Map();
      list.forEach((a) => {
        const key = `${a.type}:${a.zone?.id ?? ''}`;
        const g = out.get(key);
        if (!g) {
          out.set(key, {
            type: a.type, zone_id: a.zone?.id ?? null, room: a.zone?.name ?? null, site: a.zone?.site_name ?? null, alerts: 1,
            unread: a.is_read ? 0 : 1, ids: new Set([a.device_id]), severity: a.severity, latest_id: a.id, message: a.message,
            sim_time: a.sim_time, created_at: a.created_at ?? a.sim_time,
          });
          return;
        }
        g.alerts += 1;
        g.unread += a.is_read ? 0 : 1;
        g.ids.add(a.device_id);
        if (order.indexOf(a.severity) > order.indexOf(g.severity)) g.severity = a.severity;
      });
      return [...out.values()].map(({ ids, ...g }) => ({ ...g, devices: [...ids].filter((id) => id !== null).length }));
    };
    const all = alertsWithRoom(data).sort((a, b) => b.id - a.id);
    const unread = grouped(all.filter((a) => !a.is_read));
    const shown = query.get('unread') === '1' ? unread : grouped(all);
    const ofType = query.has('type') ? shown.filter((g) => g.type === query.get('type')) : shown;
    const offset = Number(query.get('offset') ?? 0);
    return {
      groups: ofType.slice(offset, offset + Number(query.get('limit') ?? 20)),
      total: ofType.length,
      unread_groups: unread.length,
      unread_alerts: unread.reduce((sum, g) => sum + g.unread, 0),
      types: [...new Set(shown.map((g) => g.type))],
    };
  }

  const inGroup = (a, type, zoneId) => a.type === type && (a.zone?.id ?? null) === zoneId;

  // GET api/alerts.php?view=group: the alerts of one group, newest first.
  function alertsOfGroup(data, query) {
    const zoneId = query.has('zone_id') ? Number(query.get('zone_id')) : null;
    const before = query.has('before') ? Number(query.get('before')) : Infinity;
    return alertsWithRoom(data)
      .filter((a) => inGroup(a, query.get('type'), zoneId) && a.id < before && (query.get('unread') !== '1' || !a.is_read))
      .sort((a, b) => b.id - a.id)
      .slice(0, Number(query.get('limit') ?? 50));
  }

  // POST api/alerts.php {ids}, {group} or {all: true}: marked read in this tab only, until reload.
  function markRead(data, body) {
    const unread = alertsWithRoom(data).filter((a) => !a.is_read);
    let ids;
    if (body.group) ids = unread.filter((a) => inGroup(a, body.group.type, body.group.zone_id) && a.id <= body.group.latest_id).map((a) => a.id);
    else if (body.all === true) ids = unread.map((a) => a.id);
    else if (Array.isArray(body.ids)) ids = unread.filter((a) => body.ids.includes(a.id)).map((a) => a.id);
    else throw fail(422, 'Send {"ids": [1, 2]} or {"all": true}');
    ids.forEach((id) => readAlerts.add(id));
    return { marked: ids.length };
  }

  // GET api/activity.php?since=&limit=, newest first, like ActivityService::feed.
  function activity(data, query) {
    const since = query.get('since');
    const after = since === null || since === '' ? 0 : Number(since);
    const limit = Math.min(Number(query.get('limit') ?? 50) || 50, 200);
    const upTo = visibleMinute();
    const items = data.extras.activity
      .filter((i) => i.id > after && (i.sim_time === null || minuteOf(i.sim_time) <= upTo))
      .slice(0, limit);
    const next = items.length > 0 ? String(items[0].id) : (since === null || since === '' ? null : since);
    return { items: structuredClone(items), next_since: next };
  }

  // Planner (SCRUM-84): the recorded answers for all rules, none, or one rule alone, per scenario.
  function whatIf(data, body) {
    const ids = Array.isArray(body.rule_ids) ? [...body.rule_ids].sort((a, b) => a - b) : null;
    const found = ids === null ? null : (data.extras.whatif ?? []).find((w) => w.scenario === body.scenario
      && w.rule_ids.length === ids.length && w.rule_ids.every((id, i) => id === ids[i]));
    if (!found) {
      throw fail(400, 'The online demo has recorded answers for all rules, no rule, or one rule alone. '
        + 'Tick one of those sets, or run EcoSync on a laptop to compare any set.');
    }
    return withPrice(structuredClone(found.answer));
  }

  // ---------- Stored by the visitor (SCRUM-127, SCRUM-128) ----------
  // Cached and dropped when another tab changes them (the storage event), so a page reads localStorage once.
  const stored = new Map();
  function readStored(key, fallback) {
    if (!stored.has(key)) stored.set(key, readJson(key, null) ?? fallback());
    return stored.get(key);
  }
  function writeStored(key, value) {
    try {
      window.localStorage.setItem(key, JSON.stringify(value));
    } catch {
      throw fail(500, 'This browser does not let the demo save anything. Allow site data for this page and try again.');
    }
    stored.set(key, value);
  }
  window.addEventListener('storage', (event) => stored.delete(event.key));

  const readAccounts = () => readStored(ACCOUNTS_KEY, () => []);
  const readPlaces = () => readStored(PLACES_KEY, () => ({ sites: [], zones: [], devices: [], next: 0 }));
  const readSchedules = () => readStored(SCHEDULES_KEY, () => ({ list: [], next: 0 }));
  const readPilot = () => readStored(PILOT_KEY, () => ({ solar_kw: null, battery_kwh: null, hours: null, auto_off: {} }));
  // Ids far above the recording's, so a visitor's place never meets a recorded zone or device.
  const ID_BASE = { site: 1000, floor: 2000, unit: 3000, zone: 4000, device: 10000 };
  function nextId(places, kind) {
    places.next += 1;
    return ID_BASE[kind] + places.next;
  }

  // ---------- Accounts (SCRUM-127) ----------
  function accountUser(account) {
    return { id: account.id, full_name: account.full_name, email: account.email, role: 'USER', status: 'ACTIVE' };
  }

  // The account logged in in this browser, or null (pages then use the demo account, the login page shows its form).
  function currentAccount() {
    const id = readJson(SESSION_KEY, null);
    const account = readAccounts().find((a) => a.id === id);
    return account ? accountUser(account) : null;
  }
  const currentUser = () => currentAccount() ?? USER;

  // Never the password itself: a hash, kept in this browser only (the sign-up page says not to use a real one).
  async function passwordHash(email, password) {
    const text = `ecosync-demo|${email}|${password}`;
    if (window.crypto?.subtle) {
      const digest = await window.crypto.subtle.digest('SHA-256', new TextEncoder().encode(text));
      return [...new Uint8Array(digest)].map((b) => b.toString(16).padStart(2, '0')).join('');
    }
    let h = 0x811c9dc5;
    for (const c of text) h = Math.imul(h ^ c.codePointAt(0), 0x01000193) >>> 0;
    return `fnv-${h.toString(16)}`;
  }

  const textOf = (input, key, fallback = '') => {
    const value = input[key];
    if (value === undefined || value === null) return fallback;
    if (typeof value === 'string') return value;
    if (typeof value === 'number') return String(value);
    throw fail(400, `${key} must be text`);
  };

  // AuthService::signup's checks and messages. Approved at once in the demo (the app waits for a Super Admin).
  async function signup(body) {
    const fullName = textOf(body, 'full_name').trim();
    const email = textOf(body, 'email').trim().toLowerCase();
    const password = textOf(body, 'password');
    if (fullName.length < 2 || fullName.length > 100) throw fail(400, 'Name must be 2 to 100 characters');
    if (email.length > 190 || !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) throw fail(400, 'Enter a valid email address');
    if (password.length < 8 || password.length > 72) throw fail(400, 'Password must be 8 to 72 characters');
    const accounts = readAccounts();
    if (accounts.some((a) => a.email === email)) throw fail(409, 'This email is already registered');
    const account = { id: 100 + accounts.length + 1, full_name: fullName, email, hash: await passwordHash(email, password) };
    writeStored(ACCOUNTS_KEY, [...accounts, account]);
    return accountUser(account);
  }

  async function login(body) {
    const email = textOf(body, 'email').trim().toLowerCase();
    const account = readAccounts().find((a) => a.email === email);
    if (!account || account.hash !== await passwordHash(email, textOf(body, 'password'))) {
      throw fail(401, 'Invalid email or password');
    }
    writeStored(SESSION_KEY, account.id);
    return { user: accountUser(account) };
  }

  function logout() {
    try {
      window.localStorage.removeItem(SESSION_KEY);
    } catch { /* storage blocked: nobody was logged in */ }
    stored.delete(SESSION_KEY);
    return { logged_out: true };
  }

  // ---------- The visitor's own places (SCRUM-127) ----------
  function placeSite(id) {
    return readPlaces().sites.find((s) => s.id === id) ?? null;
  }
  const isPlaceDevice = (id) => readPlaces().devices.some((d) => d.id === id);

  // The rooms of the visitor's places, with their place, floor and unit, in the order the app sends them.
  function placeZones() {
    const places = readPlaces();
    const out = [];
    for (const site of places.sites) {
      for (const floor of site.floors) {
        for (const unit of floor.units) {
          const rooms = places.zones.filter((z) => z.unit_id === unit.id).sort((a, b) => a.name.localeCompare(b.name));
          for (const z of rooms) {
            out.push({
              id: z.id, name: z.name, floor: floor.label, type: z.type,
              site_id: site.id, site_name: site.name, site_type_label: site.type_label,
              floor_id: floor.id, floor_name: floor.label, unit_id: unit.id, unit_name: unit.name,
            });
          }
        }
      }
    }
    return out;
  }

  const siteOfZone = (zoneId) => readPlaces().zones.find((z) => z.id === zoneId)?.site_id ?? PILOT.id;

  // The visitor's devices: as they left them, on in a schedule's window, off when nobody answered after hours.
  function placeDevicesAt(data, minute) {
    return readPlaces().devices.map((d) => {
      const device = {
        id: d.id, zone_id: d.zone_id, name: d.name, category: d.category, rated_watt: d.rated_watt, priority: d.priority,
        safety_critical: d.safety_critical, state: d.state, override_until: null, active_hours: 0, energy_kwh: 0, source: 'SIMULATED',
      };
      if (!device.safety_critical && inWindow(data, scheduleOf(d.id), minute)) device.state = 'ON';
      else if (autoOffNow(data, device, siteOfZone(d.zone_id), minute, d.on_since ?? 0)) device.state = 'OFF';
      return device;
    });
  }

  function setPlaceDeviceState(id, state, minute) {
    const places = structuredClone(readPlaces());
    const device = places.devices.find((d) => d.id === id);
    device.state = state;
    device.on_since = state === 'ON' ? minute : null;
    writeStored(PLACES_KEY, places);
  }

  // The recorded rooms are the UIU pilot (seed site 1), one unit per floor, named like the floor.
  let pilotFloors = []; // the recorded floors in order ("0", "3", "4"): the seed's floor and unit ids are 1, 2, 3
  function pilotZone(zone) {
    const id = pilotFloors.indexOf(String(zone.floor)) + 1;
    const label = `Floor ${zone.floor}`;
    return { site_id: PILOT.id, site_name: PILOT.name, site_type_label: null, floor_id: id, floor_name: label, unit_id: id, unit_name: label };
  }

  // GET api/sites.php: every place with its floors and units (SiteService::tree). In the demo the visitor
  // looks after the pilot floor too, in this browser, so every place can be changed.
  function sitesTree() {
    const pilot = {
      id: PILOT.id, name: PILOT.name, type: PILOT.type, type_label: null, created_by: null, can_manage: true,
      floors: pilotFloors.map((f, i) => ({ id: i + 1, label: `Floor ${f}`, units: [{ id: i + 1, name: `Floor ${f}`, type: 'OTHER' }] })),
    };
    return [pilot, ...readPlaces().sites.map((s) => ({
      id: s.id, name: s.name, type: s.type, type_label: s.type_label, created_by: s.created_by, can_manage: true,
      floors: s.floors.map((f) => ({ id: f.id, label: f.label, units: f.units.map((u) => ({ id: u.id, name: u.name, type: u.type })) })),
    }))];
  }

  function siteName(siteId) {
    if (siteId === PILOT.id) return PILOT.name;
    const site = placeSite(siteId);
    if (!site) throw fail(404, 'There is no site with this id.');
    return site.name;
  }

  // ---------- Set-up wizard (SCRUM-127): SetupService's checks, saved in this browser ----------
  async function loadSetup() {
    if (setupData === null) {
      const response = await fetch(`${DATA}setup.json`, { credentials: 'omit' }).catch(() => null);
      if (!response || !response.ok) throw fail(0, 'Cannot reach the server. Try again.');
      setupData = await response.json();
    }
    return setupData;
  }

  function setupOptions(setup) {
    const account = currentAccount();
    return {
      needs_setup: account !== null && !readPlaces().sites.some((s) => s.created_by === account.id),
      can_save: account !== null,
      tariffs: Object.fromEntries(Object.entries(setup.tariffs).map(([type, t]) => [type, t.flat])),
      ...setup.options,
    };
  }

  function setupText(input, key, label, max) {
    const value = textOf(input, key).trim();
    if (value === '') throw fail(400, `${label} is required.`);
    if (value.length > max) throw fail(400, `${label} must be ${max} characters or fewer.`);
    return value;
  }

  function setupList(input, key, what, min, max) {
    const value = input[key] ?? [];
    if (!Array.isArray(value)) throw fail(400, `${key} must be a list.`);
    if (value.length < min) throw fail(400, `Add at least one ${what}.`);
    if (value.length > max) throw fail(400, `Add up to ${max} of each ${what}.`);
    return value;
  }

  function setupObject(value, where) {
    if (value === null || typeof value !== 'object' || Array.isArray(value)) throw fail(400, `${where} must be an object.`);
    return value;
  }

  function setupWhole(input, key, min, max, label) {
    const raw = input[key] ?? min;
    const value = Number.isInteger(raw) || (typeof raw === 'string' && /^\d{1,6}$/.test(raw)) ? Number(raw) : null;
    if (value === null || value < min || value > max) throw fail(400, `${label} must be a whole number from ${min} to ${max}.`);
    return value;
  }

  function setupHours(row, where, max) {
    const raw = row.hours ?? null;
    const value = typeof raw === 'number' ? raw : (typeof raw === 'string' && /^\d{1,2}(\.\d{1,2})?$/.test(raw) ? Number(raw) : null);
    if (value === null || !Number.isFinite(value) || value < 0 || value > max) throw fail(400, `${where}: hours a day must be a number from 0 to ${max}.`);
    return value;
  }

  // RatedWatts: the label's watts (1 to 20000), or amps x 220 V, or the catalogue's typical value.
  function setupWatts(row, entry, where) {
    const given = (k) => row[k] !== undefined && row[k] !== null && row[k] !== '';
    if (given('rated_watt') && given('amps')) throw fail(400, `${where}: give watts or amps, not both.`);
    if (given('rated_watt')) {
      const raw = row.rated_watt;
      const watts = Number.isInteger(raw) || (typeof raw === 'string' && /^\d{1,5}$/.test(raw)) ? Number(raw) : 0;
      if (watts < 1 || watts > 20000) throw fail(400, `${where}: watts must be a whole number from 1 to 20000.`);
      return [watts, 'LABEL'];
    }
    if (given('amps')) {
      const raw = row.amps;
      const amps = typeof raw === 'number' ? raw : (typeof raw === 'string' && /^\d{1,3}(\.\d{1,3})?$/.test(raw) ? Number(raw) : null);
      const watts = amps === null || !Number.isFinite(amps) ? 0 : Math.round(220 * amps);
      if (watts < 1 || watts > 20000) throw fail(400, `${where}: amps must give 1 to 20000 W at 220 V (about 0.01 to 90.9 A).`);
      return [watts, 'AMPS_ESTIMATE'];
    }
    return [entry.typical_watts, 'TYPICAL'];
  }

  function setupDevices(setup, room, where, budget) {
    if (room.appliances === undefined || room.appliances === null) return [];
    const rows = [];
    const perName = new Map();
    setupList(room, 'appliances', `appliance in ${where}`, 0, setup.options.limits.appliances_per_room).forEach((raw, a) => {
      const rowWhere = `${where}, appliance ${a + 1}`;
      const row = setupObject(raw, rowWhere);
      const key = textOf(row, 'appliance_key').trim();
      const entry = setup.catalogue.appliances.find((e) => e.key === key);
      if (!entry) throw fail(400, `${rowWhere}: choose an appliance from the list.`);
      const name = textOf(row, 'name').trim() || entry.name;
      if (name.length > 90) throw fail(400, `${rowWhere}: the name must be 90 characters or fewer.`);
      const count = setupWhole(row, 'count', 1, setup.options.limits.count, `${where}, ${name}: how many`);
      const hours = setupHours(row, `${where}, ${name}`, setup.options.limits.hours);
      budget.left -= count;
      if (budget.left < 0) throw fail(400, `A set-up can add up to ${setup.options.limits.devices} appliances. Save this place in parts.`);
      const [watts, source] = setupWatts(row, entry, `${where}, ${name}`);
      rows.push({ name, count, hours, entry, watts, source });
      perName.set(name.toLowerCase(), (perName.get(name.toLowerCase()) ?? 0) + count);
    });
    const numbers = new Map();
    return rows.flatMap((r) => Array.from({ length: r.count }, () => {
      const key = r.name.toLowerCase();
      let name = r.name;
      if (perName.get(key) > 1) {
        numbers.set(key, (numbers.get(key) ?? 0) + 1);
        name = `${r.name} ${numbers.get(key)}`;
      }
      return { name, category: r.entry.category, rated_watt: r.watts, watt_source: r.source, safety_critical: !r.entry.auto_off_safe, hours: r.hours };
    }));
  }

  function setupRooms(setup, parent, where, budget, maxRooms) {
    const names = new Set();
    return setupList(parent, 'rooms', `room in ${where}`, 1, maxRooms).map((raw, r) => {
      const room = setupObject(raw, `${where}, room ${r + 1}`);
      const name = setupText(room, 'name', `${where}, room ${r + 1}: the name`, 100);
      if (names.has(name.toLowerCase())) throw fail(400, `${where} has two rooms called "${name}". Give each room its own name.`);
      names.add(name.toLowerCase());
      const type = textOf(room, 'type', 'HOME_ROOM').trim().toUpperCase();
      if (!setup.options.room_types.includes(type)) throw fail(400, `${where}, ${name}: choose a room type (${setup.options.room_types.join(', ')}).`);
      return { name, type, devices: setupDevices(setup, room, `${where}, ${name}`, budget) };
    });
  }

  // SetupService::plan: the checked place, its floors, units, rooms and devices.
  function setupPlan(setup, input) {
    const o = setup.options;
    const type = textOf(input, 'type').trim().toUpperCase();
    if (!o.place_types.includes(type)) throw fail(400, `Choose the type of place: ${o.place_types.join(', ')}.`);
    const name = setupText(input, 'name', 'The name of the place', 100);
    const typeLabel = type === 'OTHER' ? setupText(input, 'type_label', 'What kind of place it is', 50) : null;
    const budget = { left: o.limits.devices };
    let floors;
    if (type === 'HOME' || type === 'FLAT') {
      if ('floors' in input) throw fail(400, 'A home or a flat sends its rooms, not floors.');
      const scope = textOf(input, 'scope', 'WHOLE').trim().toUpperCase();
      if (!o.scopes.includes(scope)) throw fail(400, 'Choose the whole home or one room.');
      if (scope === 'ROOM' && Array.isArray(input.rooms) && input.rooms.length !== 1) {
        throw fail(400, 'One room means exactly one room. Choose the whole home to add more.');
      }
      const rooms = setupRooms(setup, input, name, budget, scope === 'ROOM' ? 1 : o.limits.rooms_per_unit);
      floors = [{ label: 'Main floor', units: [{ name, type: type === 'FLAT' ? 'FLAT' : 'OTHER', rooms }] }];
    } else {
      if ('rooms' in input) throw fail(400, 'Add the rooms inside the units of each floor.');
      const labels = new Set();
      floors = setupList(input, 'floors', 'floor', 1, type === 'OFFICE_FLOOR' ? 1 : o.limits.floors).map((rawFloor, f) => {
        const floor = setupObject(rawFloor, `Floor ${f + 1}`);
        const label = setupText(floor, 'label', `Floor ${f + 1}: the label`, 50);
        if (labels.has(label.toLowerCase())) throw fail(400, `Two floors are called "${label}". Give each floor its own label.`);
        labels.add(label.toLowerCase());
        const unitNames = new Set();
        const units = setupList(floor, 'units', `unit on ${label}`, 1, o.limits.units_per_floor).map((rawUnit, u) => {
          const unitWhere = `${label}, unit ${u + 1}`;
          const unit = setupObject(rawUnit, unitWhere);
          const unitName = setupText(unit, 'name', `${unitWhere}: the name`, 100);
          if (unitNames.has(unitName.toLowerCase())) throw fail(400, `${label} has two units called "${unitName}".`);
          unitNames.add(unitName.toLowerCase());
          const unitType = 'type' in unit ? textOf(unit, 'type').trim().toUpperCase() : 'OTHER';
          if (!o.unit_types.includes(unitType)) throw fail(400, `${label}, ${unitName}: choose a unit type (${o.unit_types.join(', ')}).`);
          return { name: unitName, type: unitType, rooms: setupRooms(setup, unit, `${label}, ${unitName}`, budget, o.limits.rooms_per_unit) };
        });
        return { label, units };
      });
    }
    // Room names are unique in a place: a name used in two units gets the unit's name after it.
    const uses = new Map();
    const unitUses = new Map();
    const bump = (map, key) => map.set(key, (map.get(key) ?? 0) + 1);
    floors.forEach((f) => f.units.forEach((u) => { bump(unitUses, u.name.toLowerCase()); u.rooms.forEach((r) => bump(uses, r.name.toLowerCase())); }));
    floors.forEach((f) => f.units.forEach((u) => {
      const place = unitUses.get(u.name.toLowerCase()) > 1 ? `${f.label}, ${u.name}` : u.name;
      u.rooms.forEach((r) => {
        if (uses.get(r.name.toLowerCase()) > 1) r.name = `${r.name.slice(0, Math.max(1, 100 - place.length - 3))} (${place})`.slice(0, 100);
      });
    }));
    return { name, type, typeLabel, floors };
  }

  // POST api/setup.php: saves the whole place in one go, like SetupService::save.
  function setupSave(setup, input) {
    const account = currentAccount();
    if (account === null) throw fail(403, 'The demo account cannot save a place. Sign up to save your own.');
    const body = setupObject(input, 'The set-up');
    const plan = setupPlan(setup, body);
    const solarKw = amount(body.solar_kw, 'Rooftop solar (kW)', 5000);
    const places = structuredClone(readPlaces());
    const site = {
      id: nextId(places, 'site'), name: plan.name, type: plan.type, type_label: plan.typeLabel, created_by: account.id,
      solar_kw: solarKw, battery_kwh: null, hours: null, floors: [],
    };
    const counts = { floors: 0, units: 0, rooms: 0, devices: 0 };
    let dailyKwh = 0;
    for (const f of plan.floors) {
      const floor = { id: nextId(places, 'floor'), label: f.label, units: [] };
      site.floors.push(floor);
      counts.floors += 1;
      for (const u of f.units) {
        const unit = { id: nextId(places, 'unit'), name: u.name, type: u.type };
        floor.units.push(unit);
        counts.units += 1;
        for (const r of u.rooms) {
          const zone = { id: nextId(places, 'zone'), site_id: site.id, floor_id: floor.id, unit_id: unit.id, name: r.name, type: r.type };
          places.zones.push(zone);
          counts.rooms += 1;
          for (const d of r.devices) {
            places.devices.push({
              id: nextId(places, 'device'), zone_id: zone.id, name: d.name, category: d.category, rated_watt: d.rated_watt,
              priority: 'LOW', safety_critical: d.safety_critical, state: d.safety_critical ? 'ON' : 'OFF', watt_source: d.watt_source,
              on_since: d.safety_critical ? 0 : null, auto_off_after_hours: false,
            });
            counts.devices += 1;
            dailyKwh += (d.rated_watt * d.hours) / 1000; // EnergyEstimate::dailyKwh
          }
        }
      }
    }
    places.sites.push(site);
    writeStored(PLACES_KEY, places);
    const monthly = dailyKwh * setup.options.days_per_month;
    return {
      site: { id: site.id, name: site.name, type: site.type, type_label: site.type_label, created_by: site.created_by, solar_kw: site.solar_kw },
      ...counts,
      estimate: {
        daily_kwh: Math.round(dailyKwh * 100) / 100,
        monthly_kwh: Math.round(monthly * 10) / 10,
        monthly_bdt: Math.round(monthly * setup.tariffs[site.type].flat),
        tariff_bdt_per_kwh: setup.tariffs[site.type].flat,
        days_per_month: setup.options.days_per_month,
      },
    };
  }

  // ---------- Schedules (SCRUM-128): ScheduleService's checks, kept in this browser ----------
  const toMinute = (hhmm) => Number(hhmm.slice(0, 2)) * 60 + Number(hhmm.slice(3, 5));
  const scheduleMinute = (value) => toMinute(value === 'DUSK' ? SUN.dusk : (value === 'DAWN' ? SUN.dawn : value));
  const scheduleOf = (deviceId) => readSchedules().list.find((s) => s.device_id === deviceId);

  // The recorded day and the day before it as MON..SUN.
  function dayKeys(data) {
    const index = (new Date(`${data.day}T00:00:00Z`).getUTCDay() + 6) % 7;
    return { today: DAYS[index], yesterday: DAYS[(index + 6) % 7] };
  }

  // ScheduleWindow: on from the on time to the off time on a chosen day; an off time before the on time ends the next morning.
  // A schedule has a first time and further ones (more), each with its own days.
  const scheduleTimes = (s) => (!s || !s.enabled ? [] : [s, ...(s.more ?? [])]);
  const inWindow = (data, schedule, minute) => scheduleTimes(schedule).some((s) => inOne(data, s, minute));
  function inOne(data, s, minute) {
    const on = scheduleMinute(s.on_at);
    const off = scheduleMinute(s.off_at);
    const { today, yesterday } = dayKeys(data);
    if (off > on) return s.days.includes(today) && minute >= on && minute < off;
    return (s.days.includes(today) && minute >= on) || (s.days.includes(yesterday) && minute < off);
  }

  // The off time already passed today, if the schedule ran up to it.
  function offEdge(data, schedule, minute) {
    const edges = scheduleTimes(schedule).map((s) => offEdgeOf(data, s, minute)).filter((edge) => edge !== null);
    return edges.length === 0 ? null : Math.max(...edges);
  }
  function offEdgeOf(data, s, minute) {
    const on = scheduleMinute(s.on_at);
    const off = scheduleMinute(s.off_at);
    const { today, yesterday } = dayKeys(data);
    const ran = off > on ? s.days.includes(today) : s.days.includes(yesterday);
    return ran && off <= minute ? off : null;
  }

  // A recorded device under its schedule: on in its window; switched off once at the off time, and off
  // until the recording moves it again. Outside that the recording (its rules and scenario) decides.
  function baseState(data, device, minute) {
    if (device.safety_critical) return device.state;
    const s = scheduleOf(device.id);
    if (inWindow(data, s, minute)) return 'ON';
    const edge = offEdge(data, s, minute);
    if (edge !== null && entryAt(data, edge).devices.find((d) => d.id === device.id)?.state === device.state) return 'OFF';
    return device.state;
  }

  function scheduleRow(data, s) {
    const device = allDevicesAt(data, clockMinute()).find((d) => d.id === s.device_id);
    if (!device) return null;
    const zone = zones(data).find((z) => z.id === device.zone_id);
    return {
      id: s.id, device_id: s.device_id, device: device.name, category: device.category, state: device.state,
      safety_critical: device.safety_critical, zone_id: device.zone_id, zone: zone?.name ?? '', site_id: zone?.site_id ?? PILOT.id,
      site: zone?.site_name ?? PILOT.name, days: s.days, on_at: s.on_at, off_at: s.off_at, more: s.more ?? [], enabled: s.enabled,
      created_by: currentUser().id, updated_at: s.updated_at,
    };
  }

  function schedulesList(data, query) {
    const rows = readSchedules().list.map((s) => scheduleRow(data, s)).filter((r) => r !== null);
    const siteId = query.get('site_id');
    const deviceId = query.get('device_id');
    const chosen = rows
      .filter((r) => !siteId || r.site_id === Number(siteId))
      .filter((r) => !deviceId || r.device_id === Number(deviceId))
      .sort((a, b) => a.site_id - b.site_id || a.zone.localeCompare(b.zone) || a.device.localeCompare(b.device));
    return { schedules: chosen, sun: { date: data.day, ...SUN }, can_manage_sites: sitesTree().map((s) => s.id) };
  }

  function scheduleSave(data, query, body) {
    const deviceId = Number(query.get('device_id'));
    const device = allDevicesAt(data, clockMinute()).find((d) => d.id === deviceId);
    if (!device) throw fail(404, 'There is no device with this id.');
    if (device.safety_critical) {
      throw fail(400, `${device.name} is safety-critical, so it cannot have a schedule: a schedule never switches it off.`);
    }
    const input = body ?? {};
    const checked = (time) => {
      if (!Array.isArray(time.days) || time.days.length === 0) throw fail(400, 'Choose at least one day.');
      if (time.days.some((d) => typeof d !== 'string' || !DAYS.includes(d))) throw fail(400, 'Days must be MON, TUE, WED, THU, FRI, SAT or SUN.');
      const times = { days: DAYS.filter((d) => time.days.includes(d)) };
      for (const [key, label] of [['on_at', 'on time'], ['off_at', 'off time']]) {
        const value = typeof time[key] === 'string' ? time[key].trim().toUpperCase() : null;
        if (value === null || !(value === 'DUSK' || value === 'DAWN' || /^([01]\d|2[0-3]):[0-5]\d$/.test(value))) {
          throw fail(400, `The ${label} must be a time such as 18:00, or DUSK or DAWN.`);
        }
        times[key] = value;
      }
      if (times.on_at === times.off_at) throw fail(400, 'The on time and the off time must be different.');
      return times;
    };
    const times = checked(input);
    if ((input.more ?? []).length > 4) throw fail(400, 'Choose up to 5 times.');
    times.more = (input.more ?? []).map((time) => checked({ days: times.days, ...time }));
    const enabled = input.enabled ?? true;
    if (typeof enabled !== 'boolean') throw fail(400, 'enabled must be true or false.');
    const schedules = structuredClone(readSchedules());
    let s = schedules.list.find((x) => x.device_id === deviceId);
    if (!s) {
      schedules.next += 1;
      s = { id: schedules.next, device_id: deviceId };
      schedules.list.push(s);
    }
    Object.assign(s, { ...times, enabled, updated_at: stamp(data, clock.seconds) });
    writeStored(SCHEDULES_KEY, schedules);
    toggles.delete(deviceId); // the schedule decides from now on, as when the app's schedule runs
    return scheduleRow(data, s);
  }

  function scheduleDelete(query) {
    const id = Number(query.get('id'));
    const schedules = structuredClone(readSchedules());
    if (!schedules.list.some((s) => s.id === id)) throw fail(404, 'There is no schedule with this id.');
    schedules.list = schedules.list.filter((s) => s.id !== id);
    writeStored(SCHEDULES_KEY, schedules);
    return { deleted: true, id };
  }

  // ---------- After-hours alerts (SCRUM-128): AfterHoursService's rules on the visitor's day ----------
  function hoursFor(siteId) {
    return (siteId === PILOT.id ? readPilot().hours : placeSite(siteId)?.hours) ?? DEFAULT_HOURS;
  }

  // WorkingHours::isAfterHours: a chosen day from the start to the end; an end before the start runs past midnight.
  function isAfterHours(data, hours, minute) {
    const start = toMinute(hours.work_start);
    const end = toMinute(hours.work_end);
    const { today, yesterday } = dayKeys(data);
    if (end > start) return !(hours.work_days.includes(today) && minute >= start && minute < end);
    return !((hours.work_days.includes(today) && minute >= start) || (hours.work_days.includes(yesterday) && minute < end));
  }

  // The first minute of the after-hours stretch that holds this minute, or null inside working hours.
  function afterHoursStart(data, hours, minute) {
    if (!isAfterHours(data, hours, minute)) return null;
    let m = minute;
    while (m > 0 && isAfterHours(data, hours, m - 1)) m -= 1;
    return m;
  }

  // The minute a recorded device last came on, from the recording's changes.
  function onSinceRecorded(data, id, minute) {
    let since = 0;
    for (const [at, state] of data.changes.get(id) ?? []) {
      if (at > minute) break;
      if (state === 'ON') since = at;
    }
    return since;
  }

  function onSince(data, device, minute) {
    const mine = toggles.get(device.id);
    if (mine && mine.state === 'ON') return mine.minute;
    const own = readPlaces().devices.find((d) => d.id === device.id);
    if (own) return own.on_since ?? 0;
    return onSinceRecorded(data, device.id, minute);
  }

  function autoOffMark(siteId, deviceId) {
    if (siteId === PILOT.id) return readPilot().auto_off[deviceId] === true;
    return readPlaces().devices.find((d) => d.id === deviceId)?.auto_off_after_hours === true;
  }

  // A device marked "switch off when nobody answers" is off once the wait is over, for the rest of that
  // after-hours stretch (in the app it stays off until someone switches it; the replay follows the recording again after).
  function autoOffNow(data, device, siteId, minute, since) {
    if (device.safety_critical || device.state !== 'ON' || !autoOffMark(siteId, device.id)) return false;
    const hours = hoursFor(siteId);
    if (hours.grace_minutes <= 0 || (keptOn.get(device.id) ?? -1) > minute || inWindow(data, scheduleOf(device.id), minute)) return false;
    const start = afterHoursStart(data, hours, minute);
    return start !== null && minute >= Math.max(start, since) + hours.grace_minutes;
  }

  // A time of the recorded day or, past 23:59, of the next day.
  function stampMinute(data, minute) {
    if (minute < 1440) return stamp(data, minute * 60);
    const next = new Date(`${data.day}T00:00:00Z`);
    next.setUTCDate(next.getUTCDate() + Math.floor(minute / 1440));
    const m = minute % 1440;
    return `${next.toISOString().slice(0, 10)} ${pad(Math.floor(m / 60))}:${pad(m % 60)}:00`;
  }

  // GET api/after-hours.php: every ON device outside its place's working hours that nobody has answered,
  // and that no schedule keeps on on purpose. The id stands for the device and the minute it was raised.
  function afterHoursPending(data) {
    const minute = visibleMinute();
    const byZone = new Map(zones(data).map((z) => [z.id, z]));
    const out = [];
    for (const d of allDevicesAt(data, minute)) {
      if (d.state !== 'ON' || d.safety_critical || (keptOn.get(d.id) ?? -1) > minute || inWindow(data, scheduleOf(d.id), minute)) continue;
      const zone = byZone.get(d.zone_id);
      const siteId = zone?.site_id ?? PILOT.id;
      const hours = hoursFor(siteId);
      const start = afterHoursStart(data, hours, minute);
      if (start === null) continue;
      const raised = Math.max(start, onSince(data, d, minute));
      const marked = autoOffMark(siteId, d.id) && hours.grace_minutes > 0;
      out.push({
        id: 100000 + d.id * 1440 + raised,
        device_id: d.id,
        device: d.name,
        zone_id: d.zone_id,
        zone: zone?.name ?? '',
        floor_id: zone?.floor_id ?? null,
        floor: String(zone?.floor_name ?? zone?.floor ?? ''),
        floor_order: 0,
        site: zone?.site_name ?? null,
        message: `${d.name} is ON outside working hours (${pad(Math.floor(raised / 60))}:${pad(raised % 60)})`,
        sim_time: stamp(data, raised * 60),
        deadline: marked ? stampMinute(data, raised + hours.grace_minutes) : null,
        auto_off: marked,
      });
    }
    return out.sort((a, b) => b.id - a.id);
  }

  // POST api/after-hours.php: Turn off is a manual switch (refusals apply); Keep on holds until a time or the next working day.
  // {floor_id} or {zone_id} answers every question of that floor or room at once.
  function afterHoursAnswer(data, body) {
    if (body.floor_id !== undefined || body.zone_id !== undefined) {
      const items = afterHoursPending(data).filter((a) => (body.floor_id !== undefined ? a.floor_id === body.floor_id : a.zone_id === body.zone_id));
      const done = items.map((a) => afterHoursAnswer(data, { alert_id: a.id, action: body.action, until: body.until }));
      const off = body.action === 'TURN_OFF';
      return { turned_off: off ? done.length : 0, kept_on: off ? 0 : done.length, keep_until: done[0]?.keep_until ?? null, left_on: [] };
    }
    const id = body.alert_id;
    if (!Number.isInteger(id) || id < 1) throw fail(400, 'alert_id must be a positive number');
    const alert = afterHoursPending(data).find((a) => a.id === id);
    if (!alert) throw fail(409, 'This alert was already answered or is no longer needed.');
    if (body.action === 'TURN_OFF') {
      toggle(data, new URLSearchParams(`id=${alert.device_id}`), { state: 'OFF' });
      return { id, action_status: 'TURNED_OFF', keep_until: null };
    }
    if (body.action !== 'KEEP_ON') throw fail(400, 'action must be TURN_OFF or KEEP_ON.');
    const minute = visibleMinute();
    let until;
    if (body.until === 'TOMORROW') {
      const hours = hoursFor(siteOfZone(allDevicesAt(data, minute).find((d) => d.id === alert.device_id).zone_id));
      until = minute + 1;
      while (until < 1440 && isAfterHours(data, hours, until)) until += 1;
      if (until >= 1440) until = 1440 + toMinute(hours.work_start);
    } else if (typeof body.until === 'string' && /^([01]\d|2[0-3]):[0-5]\d$/.test(body.until)) {
      until = toMinute(body.until);
      if (until <= minute) until += 1440;
    } else {
      throw fail(400, 'until must be a time such as 21:00, or TOMORROW.');
    }
    keptOn.set(alert.device_id, until);
    return { id, action_status: 'KEPT_ON', keep_until: stampMinute(data, until) };
  }

  // GET api/after-hours.php?site_id=N: the place's hours and its devices' auto-off marks.
  function afterHoursSite(data, siteId) {
    const name = siteName(siteId);
    const own = (siteId === PILOT.id ? readPilot().hours : placeSite(siteId).hours) !== null;
    const hours = hoursFor(siteId);
    const byZone = new Map(zones(data).map((z) => [z.id, z]));
    const devices = allDevicesAt(data, clockMinute())
      .filter((d) => (byZone.get(d.zone_id)?.site_id ?? PILOT.id) === siteId)
      .map((d) => ({
        id: d.id, name: d.name, zone: byZone.get(d.zone_id)?.name ?? '', category: d.category,
        safety_critical: d.safety_critical, auto_off_after_hours: autoOffMark(siteId, d.id),
      }));
    return {
      site_id: siteId, site: name, own_hours: own, work_start: hours.work_start, work_end: hours.work_end,
      work_days: hours.work_days, grace_minutes: hours.grace_minutes, can_manage: true, devices,
    };
  }

  function afterHoursSave(data, query, body) {
    const input = body ?? {};
    if (query.has('site_id')) {
      const siteId = Number(query.get('site_id'));
      siteName(siteId);
      const isTime = (v) => typeof v === 'string' && /^([01]\d|2[0-3]):[0-5]\d$/.test(v);
      if (!isTime(input.work_start) || !isTime(input.work_end)) throw fail(400, 'Working hours must be times such as 09:00 and 18:00.');
      if (input.work_start === input.work_end) throw fail(400, 'Working hours must start and end at different times.');
      if (!Array.isArray(input.work_days) || input.work_days.length === 0 || input.work_days.some((d) => !DAYS.includes(d))) {
        throw fail(400, 'Choose at least one working day: MON, TUE, WED, THU, FRI, SAT or SUN.');
      }
      const grace = input.grace_minutes ?? DEFAULT_HOURS.grace_minutes;
      if (!Number.isInteger(grace) || grace < 0 || grace > 1440) {
        throw fail(400, 'The wait must be a whole number of minutes from 0 to 1440 (0: never switch off).');
      }
      const hours = { work_start: input.work_start, work_end: input.work_end, work_days: DAYS.filter((d) => input.work_days.includes(d)), grace_minutes: grace };
      if (siteId === PILOT.id) writeStored(PILOT_KEY, { ...readPilot(), hours });
      else {
        const places = structuredClone(readPlaces());
        places.sites.find((s) => s.id === siteId).hours = hours;
        writeStored(PLACES_KEY, places);
      }
      return afterHoursSite(data, siteId);
    }
    const deviceId = Number(query.get('device_id'));
    const autoOff = input.auto_off;
    if (typeof autoOff !== 'boolean') throw fail(400, 'auto_off must be true or false.');
    const device = allDevicesAt(data, clockMinute()).find((d) => d.id === deviceId);
    if (!device) throw fail(404, 'There is no device with this id.');
    if (autoOff && device.safety_critical) throw fail(400, `${device.name} is safety-critical, so it is never switched off after hours.`);
    if (isPlaceDevice(deviceId)) {
      const places = structuredClone(readPlaces());
      places.devices.find((d) => d.id === deviceId).auto_off_after_hours = autoOff;
      writeStored(PLACES_KEY, places);
    } else {
      const pilot = structuredClone(readPilot());
      pilot.auto_off[deviceId] = autoOff;
      writeStored(PILOT_KEY, pilot);
    }
    return { device_id: deviceId, auto_off: autoOff };
  }

  // ---------- Rooftop solar (SCRUM-128): SolarService's figures with the visitor's size ----------
  // SolarService::amount: empty means none; otherwise 0 to max, rounded to 2 places, and 0 means none.
  function amount(raw, label, max) {
    if (raw === undefined || raw === null || raw === '') return null;
    const value = typeof raw === 'number' ? raw : (typeof raw === 'string' && raw.trim() !== '' && !Number.isNaN(Number(raw.trim())) ? Number(raw.trim()) : null);
    if (value === null || !Number.isFinite(value) || value < 0 || value > max) throw fail(400, `${label} must be a number from 0 to ${max}.`);
    const rounded = Math.round(value * 100) / 100;
    return rounded > 0 ? rounded : null;
  }

  function solarOf(siteId) {
    const s = siteId === PILOT.id ? readPilot() : placeSite(siteId);
    return { solar_kw: s?.solar_kw ?? null, battery_kwh: s?.battery_kwh ?? null };
  }

  // PATCH api/sites.php?id=N {solar_kw, battery_kwh}
  function solarSave(query, body) {
    const siteId = Number(query.get('id'));
    const input = body ?? {};
    const name = siteId === PILOT.id ? PILOT.name : placeSite(siteId)?.name;
    if (name === undefined) throw fail(404, 'Site not found.');
    if (!('solar_kw' in input) && !('battery_kwh' in input)) throw fail(400, 'Send solar_kw, battery_kwh or both.');
    const current = solarOf(siteId);
    const kw = 'solar_kw' in input ? amount(input.solar_kw, 'Rooftop solar (kW)', 5000) : current.solar_kw;
    const battery = 'battery_kwh' in input ? amount(input.battery_kwh, 'Battery (kWh)', 5000) : current.battery_kwh;
    if (siteId === PILOT.id) writeStored(PILOT_KEY, { ...readPilot(), solar_kw: kw, battery_kwh: battery });
    else {
      const places = structuredClone(readPlaces());
      Object.assign(places.sites.find((s) => s.id === siteId), { solar_kw: kw, battery_kwh: battery });
      writeStored(PLACES_KEY, places);
    }
    return { site_id: siteId, solar_kw: kw, battery_kwh: battery };
  }

  // GET api/solar.php: solar now from the size and the scenario's sunlight at the clock's minute
  // (size x sunlight x 0.75), the part of the place's load it covers and what is taken from the grid.
  function solarNow(data) {
    const minute = visibleMinute();
    const weather = entryAt(data, minute).dashboard.kpis.weather;
    const radiation = weather.solar_w_m2 ?? null;
    const devices = allDevicesAt(data, minute);
    const sites = sitesTree().map((site) => {
      const { solar_kw: kw, battery_kwh: battery } = solarOf(site.id);
      const loadW = activeLoadWatts(devices.filter((d) => siteOfZone(d.zone_id) === site.id));
      let now = null;
      if (kw !== null) {
        const solar = radiation === null ? null : Math.max(0, (kw * radiation) / 1000 * PERFORMANCE_RATIO);
        const loadKw = loadW / 1000;
        const r3 = (n) => Math.round(n * 1000) / 1000;
        now = {
          solar_kw: solar === null ? null : r3(solar), solar_basis: 'estimated', load_kw: r3(loadKw),
          used_from_solar_kw: solar === null ? null : r3(Math.min(solar, loadKw)),
          grid_kw: r3(Math.max(0, loadKw - (solar ?? 0))), flow_basis: 'estimated',
        };
      }
      return { site_id: site.id, name: site.name, can_manage: true, solar_kw: kw, battery_kwh: battery, last_reading_at: null, now };
    });
    return { radiation_w_m2: radiation, radiation_source: radiation === null ? null : (weather.solar_source === 'scenario' ? 'scenario' : 'api'), performance_ratio: PERFORMANCE_RATIO, sites };
  }

  // ---------- Energy of the recorded day (SCRUM-128), as the app counts it ----------
  // DashboardRepository::kwhOfDay: one reading per ON device per minute, the scenario's latest reading
  // for that device or else its rated watts; kWh = sum of watts / 60000. Worked out once per page.
  let energy = null;
  function recordedEnergy(data) {
    if (energy !== null) return energy;
    const readings = new Map(); // device name => [[minute, watts], ...]
    const sunlight = []; // [[minute, W/m2], ...]
    for (const entry of data.timeline) {
      for (const e of entry.events ?? []) {
        const at = toMinute(e.time);
        if (e.type === 'reading') {
          if (!readings.has(e.target)) readings.set(e.target, []);
          readings.get(e.target).push([at, e.value]);
        } else if (e.type === 'solar') sunlight.push([at, e.value]);
      }
    }
    readings.forEach((list) => list.sort((a, b) => a[0] - b[0]));
    sunlight.sort((a, b) => a[0] - b[0]);
    const wattsOf = (name, rated, minute) => {
      let w = rated;
      for (const [at, value] of readings.get(name) ?? []) {
        if (at > minute) break;
        w = value;
      }
      return w;
    };
    const devices = new Map(); // id => { device, wattMinutes }
    const hourWh = new Array(24).fill(0); // the pilot's load per hour
    const zoneWatts = new Map(); // zone id => watts per minute
    let entryIndex = 0;
    for (let m = 0; m < 1440; m += 1) {
      // The reading for minute m counts the devices as they were after the tick before it.
      while (entryIndex + 1 < data.full.length && data.full[entryIndex + 1].minute <= m - 1) entryIndex += 1;
      for (const d of data.full[entryIndex].devices) {
        if (!devices.has(d.id)) devices.set(d.id, { device: d, wattMinutes: 0 });
        if (!zoneWatts.has(d.zone_id)) zoneWatts.set(d.zone_id, new Float64Array(1440));
        if (d.state !== 'ON') continue;
        const w = wattsOf(d.name, d.rated_watt, m);
        devices.get(d.id).wattMinutes += w;
        hourWh[Math.floor(m / 60)] += w / 60;
        zoneWatts.get(d.zone_id)[m] += w;
      }
    }
    const kwh = (wattMinutes) => Math.round((wattMinutes / 60000) * 1000) / 1000;
    const byDevice = [...devices.values()]
      .map(({ device, wattMinutes }) => ({
        device_id: device.id, name: device.name, category: device.category, rated_watt: device.rated_watt,
        watt_source: 'LABEL', kwh: kwh(wattMinutes), energy_basis: 'estimated',
      }))
      .filter((d) => d.kwh > 0)
      .sort((a, b) => b.kwh - a.kwh || a.device_id - b.device_id);
    const total = [...devices.values()].reduce((s, d) => s + d.wattMinutes, 0);
    // ScenarioLevels::solarForecast: each hour has the scenario's sunlight in effect at its start.
    const radiation = Array.from({ length: 24 }, (_, h) => {
      let w = 0;
      for (const [at, value] of sunlight) if (at <= h * 60) w = value;
      return w;
    });
    energy = { dayKwh: kwh(total), byDevice, hourKwh: hourWh.map((wh) => wh / 1000), zoneWatts, radiation };
    return energy;
  }

  // ---------- Monthly and yearly summaries (SCRUM-128), built from the recorded day ----------
  const WEEKDAY_NAMES = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
  const round = (n, places) => Math.round(n * 10 ** places) / 10 ** places;

  function isoWeek(ymd) {
    const date = new Date(`${ymd}T00:00:00Z`);
    const day = (date.getUTCDay() + 6) % 7;
    date.setUTCDate(date.getUTCDate() - day + 3); // the Thursday of this week decides its year
    const year = date.getUTCFullYear();
    const firstThursday = new Date(Date.UTC(year, 0, 4));
    const week = 1 + Math.round(((date - firstThursday) / 86400000 - 3 + ((firstThursday.getUTCDay() + 6) % 7)) / 7);
    return `${year}-W${pad(week)}`;
  }

  // App\Energy\Prices: each place pays its class's price in the hour it uses the power (whole hours here).
  const OLD_PRICE = 'BDT 8.00 per kWh all day, the price used until December 2026'; // SavingsCalculator::OLD_PRICE
  const withPrice = (run) => (run ? { ...run, price_note: run.price_note ?? OLD_PRICE } : null);
  const tariffOf = (setup, siteId) => setup.tariffs[siteId === PILOT.id ? 'CAMPUS' : placeSite(siteId)?.type] ?? setup.tariffs.HOME;
  const priceAt = (setup, siteId, hour) => {
    const t = tariffOf(setup, siteId);
    return hour >= Number(setup.peak.start.slice(0, 2)) && hour < Number(setup.peak.end.slice(0, 2)) ? t.peak : t.off_peak;
  };
  function priceNote(setup, siteId) {
    const t = tariffOf(setup, siteId);
    return `BDT ${t.off_peak.toFixed(2)} per kWh${t.peak === t.off_peak ? '' : `, BDT ${t.peak.toFixed(2)} from ${setup.peak.start} to ${setup.peak.end}`}`
      + (t.code === 'LT-A' ? ' (average home price)' : ` (class ${t.code})`);
  }

  // SolarReportService::period for the recorded day: each place with a size, its estimated solar per
  // hour, the load per hour (the pilot's recorded load; a visitor's place has no readings) and the battery.
  function solarPeriod(data, factor, setup, hasDay) {
    const e = recordedEnergy(data);
    const rows = sitesTree().map((site) => ({ site, ...solarOf(site.id) })).filter((s) => s.solar_kw !== null).map(({ site, solar_kw: kw, battery_kwh: battery }) => {
      let solar = 0;
      let used = 0;
      let bdt = 0;
      let stored = 0;
      if (hasDay) {
        for (let h = 0; h < 24; h += 1) {
          const made = Math.max(0, (kw * e.radiation[h]) / 1000 * PERFORMANCE_RATIO); // a whole hour of estimated kWh
          const load = site.id === PILOT.id ? e.hourKwh[h] : 0;
          const direct = Math.min(made, load);
          const fromBattery = Math.min(stored, load - direct);
          stored = Math.min(battery ?? 0, stored - fromBattery + (made - direct));
          solar += made;
          used += direct + fromBattery;
          bdt += (direct + fromBattery) * priceAt(setup, site.id, h);
        }
      }
      return {
        site_id: site.id, name: site.name, solar_kw: kw, battery_kwh: battery,
        solar_kwh: round(solar, 3), grid_avoided_kwh: round(used, 3), bdt_saved: round(bdt, 2), co2_avoided_kg: round(used * factor, 3),
        measured_kwh: 0, estimated_kwh: round(solar, 3), basis: 'estimated',
      };
    });
    return { performance_ratio: PERFORMANCE_RATIO, sites: rows, totals: solarSum(rows) };
  }

  function solarSum(rows) {
    const total = (key, places) => round(rows.reduce((s, r) => s + Number(r[key]), 0), places);
    return {
      solar_kwh: total('solar_kwh', 3), grid_avoided_kwh: total('grid_avoided_kwh', 3), bdt_saved: total('bdt_saved', 2),
      co2_avoided_kg: total('co2_avoided_kg', 3), measured_kwh: 0, estimated_kwh: total('estimated_kwh', 3), basis: 'estimated',
    };
  }

  // GET api/reports/monthly.php?month=YYYY-MM: MonthlyReportService's answer, where the recorded day is
  // the only day with energy. The visitor's switches are not counted, as the page's note says.
  async function monthly(data, month) {
    const setup = await loadSetup();
    const factor = setup.carbon_factor_kg_per_kwh;
    const m = month ?? data.day.slice(0, 7);
    if (!/^(20(2\d|[3-9]\d)|2100)-(0[1-9]|1[0-2])$/.test(m)) throw fail(400, 'Month must look like 2026-12 (years 2020 to 2100).');
    const [y, mo] = m.split('-').map(Number);
    const last = new Date(Date.UTC(y, mo, 0)).getUTCDate();
    const e = recordedEnergy(data);
    const days = [];
    const weeks = new Map();
    let busiest = null;
    for (let d = 1; d <= last; d += 1) {
      const date = `${m}-${pad(d)}`;
      const weekday = WEEKDAY_NAMES[(new Date(`${date}T00:00:00Z`).getUTCDay() + 6) % 7];
      const kwh = date === data.day ? e.dayKwh : 0;
      days.push({ date, weekday, kwh });
      if (kwh > 0 && (busiest === null || kwh > busiest.kwh)) busiest = { date, weekday, kwh };
      const key = isoWeek(date);
      if (!weeks.has(key)) weeks.set(key, { week: key, start: date, end: date, days: 0, kwh: 0 });
      const w = weeks.get(key);
      w.end = date;
      w.days += 1;
      w.kwh += kwh;
    }
    const hasDay = data.day.startsWith(m);
    const total = hasDay ? e.dayKwh : 0;
    const dayBdt = e.hourKwh.reduce((s, kwh, h) => s + kwh * priceAt(setup, PILOT.id, h), 0);
    const byType = {};
    if (hasDay) for (const a of data.extras.alerts) byType[a.type] = (byType[a.type] ?? 0) + 1;
    return {
      month: m,
      start: `${m}-01`,
      end: `${m}-${pad(last)}`,
      has_data: total > 0,
      carbon_factor_kg_per_kwh: factor,
      price_note: total > 0 ? priceNote(setup, PILOT.id) : '',
      totals: { kwh: round(total, 3), co2_kg: round(total * factor, 3), bdt: round(hasDay ? dayBdt : 0, 2) },
      weeks: [...weeks.values()].map((w) => ({ ...w, kwh: round(w.kwh, 3), co2_kg: round(w.kwh * factor, 3), bdt: round(w.kwh > 0 ? dayBdt : 0, 2) })),
      days,
      busiest_day: busiest,
      savings: { latest: withPrice(data.extras.savings.latest) },
      alerts: { total: Object.values(byType).reduce((s, n) => s + n, 0), by_type: byType },
      energy_basis: { measured_kwh: 0, estimated_kwh: round(total, 3) },
      by_device: hasDay ? structuredClone(e.byDevice) : [],
      solar: solarPeriod(data, factor, setup, hasDay),
    };
  }

  // GET api/reports/yearly.php?year=YYYY: YearlyReportService, the sum of the twelve months.
  async function yearly(data, year) {
    const y = year ?? data.day.slice(0, 4);
    if (!/^(20(2\d|[3-9]\d)|2100)$/.test(y)) throw fail(400, 'Year must look like 2026 (2020 to 2100).');
    const months = [];
    const sites = new Map();
    let factor = null;
    let note = '';
    for (let mo = 1; mo <= 12; mo += 1) {
      const r = await monthly(data, `${y}-${pad(mo)}`);
      factor = r.carbon_factor_kg_per_kwh;
      note = r.price_note || note;
      months.push({
        month: r.month, has_data: r.has_data, kwh: r.totals.kwh, co2_kg: r.totals.co2_kg, bdt: r.totals.bdt,
        measured_kwh: 0, estimated_kwh: r.energy_basis.estimated_kwh, solar: r.solar.sites.length > 0 ? r.solar.totals : null,
      });
      for (const s of r.solar.sites) {
        if (!sites.has(s.site_id)) sites.set(s.site_id, { site: { site_id: s.site_id, name: s.name, solar_kw: s.solar_kw, battery_kwh: s.battery_kwh }, months: [] });
        sites.get(s.site_id).months.push(s);
      }
    }
    const sum = (key, places) => round(months.reduce((s, x) => s + x[key], 0), places);
    const solarMonths = months.map((x) => x.solar).filter(Boolean);
    return {
      year: y, start: `${y}-01-01`, end: `${y}-12-31`, has_data: months.some((x) => x.has_data),
      carbon_factor_kg_per_kwh: factor, carbon_factor_varies: false, price_note: note,
      totals: { kwh: sum('kwh', 3), co2_kg: sum('co2_kg', 3), bdt: sum('bdt', 2) },
      energy_basis: { measured_kwh: 0, estimated_kwh: sum('estimated_kwh', 3) },
      months,
      solar: {
        totals: solarMonths.length === 0 ? null : solarSum(solarMonths),
        sites: [...sites.values()].map((s) => ({ ...s.site, ...solarSum(s.months) })),
      },
    };
  }

  // ---------- Eco Board (SCRUM-128): EcoBoardService at the dashboard's last minute ----------
  function ecoBoard(data) {
    clock.seconds = (publishedMinute(null) ?? DAY_SECONDS / 60) * 60; // follows the dashboard in another tab
    const minute = clockMinute();
    const devices = allDevicesAt(data, minute);
    const rooms = zones(data);
    const run = withPrice(data.extras.savings.latest);
    // Greenest rooms: kWh per occupied hour so far today, rooms used at least an hour, lowest first, top 3.
    const e = recordedEnergy(data);
    const scored = [];
    for (const z of entryAt(data, 0).zones) {
      let occupied = 0;
      for (let m = 0; m < minute; m += 1) if (entryAt(data, m).occupancy[z.name]) occupied += 1;
      if (occupied < 60) continue;
      const watts = e.zoneWatts.get(z.id);
      let wattMinutes = 0;
      for (let m = 0; m < minute; m += 1) wattMinutes += watts ? watts[m] : 0;
      scored.push({ zone: z.name, score: round((wattMinutes / 60000) / (occupied / 60), 2) });
    }
    scored.sort((a, b) => a.score - b.score || a.zone.localeCompare(b.zone));
    return {
      generated_at: stamp(data, clock.seconds),
      active_load_kw: round(activeLoadWatts(devices) / 1000, 2),
      devices_on: devices.filter((d) => d.state === 'ON').length,
      devices_total: devices.length,
      zones_occupied: rooms.filter((z) => z.occupied).length,
      zones_total: rooms.length,
      carbon_intensity_g_per_kwh: entryAt(data, minute).dashboard.kpis.grid_carbon.g_per_kwh, // the scenario's, as on the dashboard
      saved_kwh: run === null ? null : round(Number(run.saved_kwh), 3), // without the car charging held back, as SavingsCalculator::savedInRow
      saved_co2_kg: run === null ? null : round(Number(run.co2_saved_kg), 2),
      saved_bdt: run === null ? null : round(Number(run.bdt_saved), 2),
      saved_price_note: run?.price_note ?? null,
      held_back_kwh: run?.held_back?.kwh ?? null,
      leaderboard: scored.slice(0, 3).map((s, i) => ({ rank: i + 1, zone: s.zone, kwh_per_occupied_hour: s.score })),
    };
  }

  // SCRUM-127: answers that need no recording, so the login and sign-up pages load nothing else.
  async function sendAccount(route, body) {
    switch (route) {
      case 'GET api/auth/me.php': {
        // The login and sign-up pages show their form unless an account of the visitor's own is logged in.
        const user = AUTH_PAGE ? currentAccount() : currentUser();
        return { user, csrf_token: 'demo', super_admin_exists: true };
      }
      case 'POST api/auth/signup.php':
        return signup(body ?? {});
      case 'POST api/auth/login.php':
        return login(body ?? {});
      case 'POST api/auth/logout.php':
        return logout();
      case 'GET api/auth/demo.php': // "Continue with the demo account"
        return { available: true };
      case 'POST api/auth/demo.php':
        logout();
        return { user: USER };
      case 'GET api/setup.php':
        return setupOptions(await loadSetup());
      case 'POST api/setup.php':
        return setupSave(await loadSetup(), body);
      case 'GET api/appliances.php':
        return structuredClone((await loadSetup()).catalogue);
      default:
        return undefined;
    }
  }

  async function send(method, url, body) {
    const [path, search = ''] = String(url).split('?');
    const query = new URLSearchParams(search);
    const route = `${method} ${path}`;
    const own = await sendAccount(route, body);
    if (own !== undefined) return own;
    const data = await load();

    switch (route) {
      case 'GET api/simulation/control.php':
        return simState(data);
      case 'POST api/simulation/control.php':
        return control(data, body ?? {});
      case 'POST api/simulation/tick.php':
        return tick(data);
      case 'GET api/dashboard.php':
        return dashboard(data);
      case 'GET api/zones.php':
        return zones(data);
      case 'GET api/devices.php':
        return devices(data, query);
      case 'POST api/devices/room-off.php':
        return roomOff(data, query);
      case 'POST api/devices/toggle.php':
        return toggle(data, query, body ?? {});
      case 'POST api/devices/hand-back.php':
        return handBack(data, query);
      case 'GET api/occupancy.php':
      case 'POST api/occupancy.php':
        return occupancyApi(data, method, query, body ?? {});
      case 'GET api/alerts.php':
        if (query.get('view') === 'groups') return alertGroups(data, query);
        if (query.get('view') === 'group') return alertsOfGroup(data, query);
        return alerts(data, query);
      case 'POST api/alerts.php':
        return markRead(data, body ?? {});
      case 'GET api/activity.php':
        return activity(data, query);
      case 'GET api/charge-jobs.php':
        return { chargers: [] }; // the recorded day has no charging requests: the dashboard shows no panel
      case 'POST api/savings/certificate.php':
        throw fail(409, 'The online demo issues no certificates.');
      case 'GET api/home-bill.php':
        return { homes: [] }; // the recorded place is a university building, not a home
      case 'GET api/estimated-savings.php':
        return { cap_minutes: 60, totals: { kwh: 0, bdt: 0, co2_kg: 0, switch_offs: 0 }, places: [] }; // the recorded building has its comparison
      case 'GET api/rules.php':
        return structuredClone(data.extras.rules);
      case 'GET api/savings.php':
        return { ...structuredClone(data.extras.savings), latest: withPrice(data.extras.savings.latest), runs: (data.extras.savings.runs ?? []).map(withPrice) };
      case 'GET api/scenarios.php':
        return structuredClone(data.extras.scenarios ?? []);
      case 'POST api/savings/whatif.php':
        return whatIf(data, body ?? {});
      case 'GET api/schedules.php': // SCRUM-128
        return schedulesList(data, query);
      case 'PUT api/schedules.php':
        return scheduleSave(data, query, body);
      case 'DELETE api/schedules.php':
        return scheduleDelete(query);
      case 'GET api/sites.php':
        return sitesTree();
      case 'PATCH api/sites.php': // the rooftop solar settings (SCRUM-124's panel on the Zones page)
        return solarSave(query, body);
      case 'GET api/after-hours.php':
        return query.has('site_id') ? afterHoursSite(data, Number(query.get('site_id'))) : afterHoursPending(data);
      case 'POST api/after-hours.php':
        return afterHoursAnswer(data, body ?? {});
      case 'PUT api/after-hours.php':
        return afterHoursSave(data, query, body);
      case 'GET api/solar.php':
        return solarNow(data);
      case 'GET api/reports/monthly.php':
        return monthly(data, query.get('month'));
      case 'GET api/reports/yearly.php':
        return yearly(data, query.get('year'));
      case 'GET api/energy.php': // CR-003: the recorded day has no energy flow, so the dashboard hides its card
        throw fail(404, 'Not in the online demo');
      case 'GET api/day.php': // nor a curve for the bar under the menu
        throw fail(404, 'Not in the online demo');
      case 'GET api/comfort.php': // SCRUM-123: the recorded day has no room readings, so the Rooms page hides comfort
        throw fail(404, 'Not in the online demo');
      case 'GET api/sensor-keys.php': // CR-001: the demo visitor is an Operator, like the app answers it
        throw fail(403, 'Only the Super Admin manages sensor keys');
      default:
        break;
    }
    if (['POST', 'PUT', 'PATCH', 'DELETE'].includes(method) && /^api\/(zones|devices|rules|comfort|savings\/run)\.php$/.test(path)) {
      throw fail(403, 'Not available in the demo');
    }
    console.error(`demo-api: no recorded answer for ${route}`);
    throw fail(404, 'Not found');
  }

  // SCRUM-128: the Eco Board reads its public API with fetch(), not Api: answer that one address here.
  if (document.querySelector('main.board') !== null && typeof window.fetch === 'function') {
    const networkFetch = window.fetch.bind(window);
    window.fetch = async (input, init) => {
      const url = typeof input === 'string' ? input : input.url;
      if (!/^api\/public\/ecoboard\.php(\?|$)/.test(url)) return networkFetch(input, init);
      const json = (status, payload) => new Response(JSON.stringify(payload), { status, headers: { 'Content-Type': 'application/json' } });
      try {
        return json(200, { ok: true, data: ecoBoard(await load()) });
      } catch (error) {
        return json(200, { ok: false, error: error.message });
      }
    };
  }

  // Another tab changed a check-in: have the dashboard ask the clock for its state, which now includes it.
  if (document.getElementById('simulation') !== null) {
    try {
      window.localStorage.removeItem(CHECKINS_KEY); // a reload starts from the recording again
    } catch { /* storage blocked */ }
    window.addEventListener('storage', (event) => {
      if (event.key !== CHECKINS_KEY) return;
      let tries = 0;
      const poke = () => {
        const speed = document.querySelector('#sim-speeds button[aria-pressed="true"]');
        if (speed && !speed.disabled) speed.click(); // sets the speed it already has and redraws
        else if (tries++ < 20) window.setTimeout(poke, 100);
      };
      poke();
    });
  }

  return {
    session: () => send('GET', 'api/auth/me.php'),
    me: async () => (await send('GET', 'api/auth/me.php')).user,
    get: (url) => send('GET', url),
    post: (url, body) => send('POST', url, body),
    put: (url, body) => send('PUT', url, body),
    patch: (url, body) => send('PATCH', url, body),
    delete: (url) => send('DELETE', url),
    activeLoadWatts,
  };
})();
