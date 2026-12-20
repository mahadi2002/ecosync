'use strict';

// Stand-in for public/assets/js/api.js on the showcase site (SCRUM-68).
// Same members: session, me, get, post, put, patch, delete. Every answer comes from the
// recording in ../data/ (made by site/recorder/record.php from the app's own classes) plus
// what this visitor did. No network calls except reading those four JSON files.
const Api = (() => {
  const DATA = new URL('../data/', document.currentScript.src).href;
  const CHECKINS_KEY = 'ecosync-demo-checkins'; // { "Room 301": { occupied, minute } }, shared by tabs
  const CLOCK_KEY = 'ecosync-demo-clock'; // minute of the dashboard's clock, read by the check-in tab
  const DAY_SECONDS = 86399;
  const MAX_REAL_SECONDS_PER_TICK = 5; // the engine's cap
  const SPEEDS = [1, 10, 60];
  const OVERRIDE_MINUTES = 60;
  const USER = { id: 0, full_name: 'Demo visitor', role: 'ADMIN', status: 'ACTIVE' };

  // Only the dashboard runs the clock. The other pages read the minute it last published, so their
  // alerts, activity and "Updated at" match it; with no dashboard visit yet they show the whole day.
  const ON_DASHBOARD = document.getElementById('simulation') !== null;

  let loaded = null;
  const clock = { seconds: ON_DASHBOARD ? 0 : (publishedMinute(null) ?? DAY_SECONDS / 60) * 60, speed: 60, running: false, lastTickMs: null };
  const toggles = new Map(); // device id => { state, override_until, recorded } until reset or reload
  const readAlerts = new Set(); // alert ids this visitor marked read, until reload

  const fail = (status, message) => Object.assign(new Error(message), { status });

  // The same 5 lines as DashboardService::activeLoadWatts (checked against the recording in site/tests/demo.mjs).
  function activeLoadWatts(devices) {
    return devices.reduce((sum, d) => (d.state === 'ON' ? sum + d.rated_watt : sum), 0);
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
    return { timeline, full, refusals, checkin, extras: { ...extras, alerts: shownAlerts(extras.alerts, timeline) }, day: timeline[0].sim_time.slice(0, 10) };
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

  // The recorded devices with this visitor's switches on top, until the recording moves that device.
  function devicesAt(data, minute) {
    const devices = structuredClone(entryAt(data, minute).devices);
    for (const device of devices) {
      const mine = toggles.get(device.id);
      if (!mine) continue;
      if (mine.recorded !== device.state) toggles.delete(device.id); // the recording changed it since
      else Object.assign(device, { state: mine.state, override_until: mine.override_until });
    }
    return devices;
  }

  function eventsBetween(data, key, fromMinute, toMinute) {
    return data.timeline.filter((e) => e.minute > fromMinute && e.minute <= toMinute).flatMap((e) => e[key] ?? []);
  }

  function simState(data, events = [], decisions = []) {
    const minute = clockMinute();
    publishClock(minute);
    return {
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
    const devices = devicesAt(data, minute);
    const occupancy = occupancyAt(data, minute);
    const byZone = new Map();
    for (const device of devices) {
      if (!byZone.has(device.zone_id)) byZone.set(device.zone_id, []);
      byZone.get(device.zone_id).push(device);
    }
    for (const zone of answer.zones) {
      const mine = devices.filter((d) => d.zone_id === zone.id);
      zone.devices = zone.devices.map((d) => mine.find((m) => m.id === d.id) ?? d);
      zone.load_watts = activeLoadWatts(zone.devices);
      zone.occupied = occupancy[zone.name] ?? zone.occupied;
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
    return structuredClone(entryAt(data, minute).zones).map((z) => ({ ...z, occupied: occupancy[z.name] ?? z.occupied }));
  }

  function devices(data, query) {
    const all = devicesAt(data, clockMinute());
    const zoneId = query.get('zone_id');
    if (zoneId === null || zoneId === '') return all;
    if (!Number.isInteger(Number(zoneId)) || Number(zoneId) <= 0) throw fail(422, 'A valid zone_id filter is required.');
    if (!all.some((d) => d.zone_id === Number(zoneId))) throw fail(404, 'Zone not found.');
    return all.filter((d) => d.zone_id === Number(zoneId));
  }

  // The recording decides: DeviceToggleService::checkManualChange was run for every case.
  function toggle(data, query, body) {
    if (body.state !== 'ON' && body.state !== 'OFF') throw fail(422, 'state must be ON or OFF');
    const minute = clockMinute();
    const device = devicesAt(data, minute).find((d) => d.id === Number(query.get('id')));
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

    const recorded = entryAt(data, minute).devices.find((d) => d.id === device.id).state;
    const until = stamp(data, Math.min(clock.seconds + OVERRIDE_MINUTES * 60, DAY_SECONDS));
    toggles.set(device.id, { state: body.state, override_until: until, recorded });
    device.state = body.state;
    device.override_until = until;
    return output();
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
      return { zone: publicZone(data, name, occupancyAt(data, checkinMinute())[name] ?? false) };
    }
    if (typeof body.occupied !== 'boolean') throw fail(422, 'occupied must be true or false');
    const name = zoneForToken(data, body.token);
    const minute = checkinMinute();
    const mine = readCheckins();
    mine[name] = { occupied: body.occupied, minute };
    window.localStorage.setItem(CHECKINS_KEY, JSON.stringify(mine)); // other tabs get the storage event
    return { zone: publicZone(data, name, body.occupied), sim_time: stamp(data, minute * 60) };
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

  // POST api/alerts.php {ids} or {all: true}: marked read in this tab only, until reload.
  function markRead(data, body) {
    const unread = alerts(data, new URLSearchParams('unread=1&limit=200'));
    let ids;
    if (body.all === true) ids = unread.map((a) => a.id);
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
    return structuredClone(found.answer);
  }

  async function send(method, url, body) {
    const [path, search = ''] = String(url).split('?');
    const query = new URLSearchParams(search);
    const data = await load();
    const route = `${method} ${path}`;

    switch (route) {
      case 'GET api/auth/me.php':
        return { user: USER, csrf_token: 'demo', super_admin_exists: true };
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
      case 'POST api/devices/toggle.php':
        return toggle(data, query, body ?? {});
      case 'GET api/occupancy.php':
      case 'POST api/occupancy.php':
        return occupancyApi(data, method, query, body ?? {});
      case 'GET api/alerts.php':
        return alerts(data, query);
      case 'POST api/alerts.php':
        return markRead(data, body ?? {});
      case 'GET api/activity.php':
        return activity(data, query);
      case 'GET api/rules.php':
        return structuredClone(data.extras.rules);
      case 'GET api/savings.php':
        return structuredClone(data.extras.savings);
      case 'GET api/scenarios.php':
        return structuredClone(data.extras.scenarios ?? []);
      case 'POST api/savings/whatif.php':
        return whatIf(data, body ?? {});
      case 'GET api/setup.php': // SCRUM-112: the wizard saves places, so the online demo leaves its link hidden
        throw fail(404, 'Not in the online demo');
      case 'GET api/comfort.php': // SCRUM-123: the recorded day has no room readings, so the Zones page hides comfort
        throw fail(404, 'Not in the online demo');
      case 'GET api/schedules.php': // SCRUM-121: the recorded day has no schedules, and the visitor may not add one
        return { schedules: [], sun: null, can_manage_sites: [] };
      case 'GET api/sites.php': // SCRUM-122: no place settings in the online demo, so the Zones page hides them
        return [];
      case 'GET api/after-hours.php': // SCRUM-122: nobody is asked in the recorded day; no per-place settings
        if (query.has('site_id')) throw fail(404, 'Not in the online demo');
        return [];
      case 'GET api/solar.php': // SCRUM-124: the recorded campus has no rooftop solar, so both solar panels stay hidden
        return { radiation_w_m2: null, radiation_source: null, performance_ratio: 0.75, sites: [] };
      case 'GET api/sensor-keys.php': // CR-001: the demo visitor is an Operator, like the app answers it
        throw fail(403, 'Only the Super Admin manages sensor keys');
      default:
        break;
    }
    if (['POST', 'PUT', 'PATCH', 'DELETE'].includes(method) && /^api\/(zones|devices|rules|schedules|after-hours|comfort|savings\/run|auth\/logout)\.php$/.test(path)) {
      throw fail(403, 'Not available in the demo');
    }
    console.error(`demo-api: no recorded answer for ${route}`);
    throw fail(404, 'Not found');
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
