'use strict';

// Public Eco Board (SCRUM-39). Reads GET api/public/ecoboard.php every 15 s. No login, no Api helper
// (that one is for the logged-in pages). Text is set with textContent only; shapes with setAttribute.
// Every figure shows its source and time; a source with no fresh value says so instead of a number.
(() => {
  const REFRESH_MS = 15000;
  // The server answers first and asks Open-Meteo after that, so the first visitor after a quiet time gets no air and
  // weather, or old ones. The board then asks again after these waits (ms) instead of leaving the tiles empty for 15 s.
  const ASK_AGAIN_MS = [2000, 3000, 5000];
  const $ = (id) => document.getElementById(id);
  const SVG = 'http://www.w3.org/2000/svg';
  const motion = () => typeof EcoMotion !== 'undefined';
  const fixed = (d) => (n) => Number(n).toLocaleString('en-US', { minimumFractionDigits: d, maximumFractionDigits: d });
  const hhmm = (stamp) => (typeof stamp === 'string' && stamp.length >= 16 ? stamp.slice(11, 16) : '-');
  const AQI_STOPS = [0, 50, 100, 150, 200, 300, 500]; // equal-width bands on the scale
  const ADVICE = {
    good: 'Clean air. Fine for time outdoors.',
    moderate: 'Acceptable for most people. Very sensitive people may want to limit long hours outside.',
    sensitive: 'People with asthma, heart or lung conditions, children and older people should limit long hours outside.',
    unhealthy: 'Everyone should limit long hours outside. Keep windows closed.',
    'very-unhealthy': 'Avoid long or hard activity outside. Keep windows closed.',
    hazardous: 'Stay indoors with windows closed.',
  };
  const GROUP_CLASS = { always_on: 'g-always', ev: 'g-ev', cooling: 'g-cool', lighting: 'g-light', it: 'g-it', other: 'g-other' };
  let lastGood = null;
  let firstRender = true;
  let askedAgain = 0;

  function count(id, value, fmt) {
    const el = $(id);
    if (value === null || value === undefined) {
      el.textContent = '-';
      delete el.dataset.countValue;
      return;
    }
    if (motion()) EcoMotion.countTo(el, value, fmt);
    else el.textContent = fmt(value);
  }

  const isFresh = (source) => source?.status === 'LIVE';
  const onItsWay = (source) => !isFresh(source) && askedAgain < ASK_AGAIN_MS.length;

  // ---------- Power ----------
  function renderPower(d) {
    count('load', d.active_load_kw, fixed(2));
    $('load-sub').textContent = `${d.devices_on} of ${d.devices_total} devices on`;

    const groups = Array.isArray(d.load_now) ? d.load_now : [];
    const total = groups.reduce((s, g) => s + g.kw, 0);
    const split = $('split');
    const legend = $('split-legend');
    split.replaceChildren();
    legend.replaceChildren();
    split.setAttribute('aria-label', groups.length
      ? `Where the power goes now: ${groups.map((g) => `${g.label} ${fixed(2)(g.kw)} kW`).join(', ')}`
      : 'Nothing is switched on');
    for (const g of groups) {
      const seg = document.createElement('span');
      seg.className = `seg ${GROUP_CLASS[g.key] ?? 'g-other'}`;
      seg.style.setProperty('--w', String(total > 0 ? g.kw / total : 0)); // CSSOM: allowed by the CSP
      split.append(seg);
      const item = document.createElement('li');
      const sw = document.createElement('span');
      sw.className = `sw ${GROUP_CLASS[g.key] ?? 'g-other'}`;
      const label = document.createElement('span');
      label.textContent = g.label;
      const kw = document.createElement('span');
      kw.className = 'kw';
      kw.textContent = `${fixed(2)(g.kw)} kW`;
      item.append(sw, label, kw);
      legend.append(item);
    }
    // 11.85 kW with nobody in: say what keeps running, so the number makes sense.
    const note = $('base-note');
    note.hidden = !(d.zones_occupied === 0 && total > 0);
    if (!note.hidden) {
      const top = groups.slice(0, 2).map((g) => g.label).join(', then ');
      note.textContent = `No room is in use, so this is what runs anyway: mostly ${top}. The rules switch off the lights in rooms empty for 30 minutes.`;
    }

    renderSpark(Array.isArray(d.load_today) ? d.load_today : [], d.building_time, d.active_load_kw);
    const live = d.mode === 'live';
    $('foot-source').textContent = live ? 'EcoSync meters and room check-ins' : 'a simulated day, not meters';
    $('power-meta').textContent = live
      ? `EcoSync meters · updated ${hhmm(d.generated_at)}`
      : `EcoSync, simulated day · building clock ${hhmm(d.building_time)}`;
  }

  function minutesOf(t) {
    const [h, m] = t.split(':').map(Number);
    return h * 60 + m;
  }

  function renderSpark(rows, buildingTime, nowKw) {
    const empty = rows.length === 0;
    $('spark-empty').hidden = !empty;
    $('spark').classList.toggle('is-empty', empty);
    const nowMin = typeof buildingTime === 'string' ? minutesOf(buildingTime.slice(11, 16)) : 0;
    $('spark-now').setAttribute('x1', String((nowMin / 1440) * 288));
    $('spark-now').setAttribute('x2', String((nowMin / 1440) * 288));
    if (empty) {
      $('spark-line').setAttribute('d', '');
      $('spark-area').setAttribute('d', '');
      $('today-peak').textContent = '';
      $('spark-desc').textContent = 'No readings yet today.';
      return;
    }
    // The curve holds averages of quarter hours: when more is drawn right now than in any of them, now is the peak.
    const best = rows.reduce((a, r) => (r.kw > a.kw ? r : a), rows[0]);
    const peak = nowKw > best.kw ? { kw: nowKw, t: hhmm(buildingTime) } : best;
    const max = Math.max(peak.kw * 1.15, 0.5);
    const x = (r) => ((minutesOf(r.t) + 7.5) / 1440) * 288; // middle of the quarter hour
    const y = (r) => 72 - (r.kw / max) * 68;
    const line = rows.map((r, i) => `${i ? 'L' : 'M'}${x(r).toFixed(1)} ${y(r).toFixed(1)}`).join('');
    $('spark-line').setAttribute('d', line);
    $('spark-area').setAttribute('d', `${line}L${x(rows[rows.length - 1]).toFixed(1)} 72L${x(rows[0]).toFixed(1)} 72Z`);
    $('spark').classList.add('draw'); // the curve is wiped in once, left to right (a no-op afterwards)
    $('today-peak').textContent = `peak ${fixed(2)(peak.kw)} kW at ${peak.t}`;
    $('spark-desc').textContent = `Today's load so far, per quarter hour: peak ${fixed(2)(peak.kw)} kW at ${peak.t}, now ${fixed(2)(nowKw)} kW.`;
  }

  // ---------- Air ----------
  function renderAir(d) {
    const air = d.air ?? { status: 'NO_DATA' };
    const has = air.us_aqi !== null && air.us_aqi !== undefined;
    const tile = $('air-now').closest('.tile');
    tile.classList.toggle('is-off', !has);
    count('aqi', has ? air.us_aqi : null, fixed(0));
    const chip = $('aqi-chip');
    chip.hidden = !has;
    chip.className = `aqi-chip ${has ? `c-${air.category.key}` : ''}`;
    chip.textContent = has ? air.category.label : '';
    const marker = $('aqi-marker');
    marker.hidden = !has;
    if (has) {
      const v = Math.min(500, Math.max(0, air.us_aqi));
      let band = AQI_STOPS.findIndex((s, i) => i > 0 && v <= s);
      if (band < 1) band = 6;
      const within = (v - AQI_STOPS[band - 1]) / (AQI_STOPS[band] - AQI_STOPS[band - 1]);
      marker.style.setProperty('--pos', String(((band - 1) + within) / 6));
    }
    $('pm25').textContent = air.pm2_5 === null || air.pm2_5 === undefined ? '-' : `${fixed(0)(air.pm2_5)} µg/m³`;
    $('pm10').textContent = air.pm10 === null || air.pm10 === undefined ? '-' : `${fixed(0)(air.pm10)} µg/m³`;
    const indoor = d.indoor_pm2_5;
    $('indoor-row').hidden = indoor === null || indoor === undefined;
    if (!$('indoor-row').hidden) $('pm25-in').textContent = `${fixed(0)(indoor)} µg/m³`;
    $('air-advice').textContent = has ? ADVICE[air.category.key] ?? ''
      : onItsWay(air) ? 'Getting the latest outdoor air reading.' : 'No outdoor air reading right now.';
    renderAirToday(Array.isArray(air.hourly) ? air.hourly : []);
    $('air-meta').textContent = air.fetched_at
      ? `Open-Meteo Air Quality (CAMS model) · updated ${hhmm(air.fetched_at)}${air.observed_at ? ` · reading for ${air.observed_at.slice(11, 16)}` : ''}${onItsWay(air) ? ' · getting a new one' : air.status === 'STALE' ? ' · refresh failing' : ''}`
      : `Open-Meteo Air Quality · ${onItsWay(air) ? 'getting a reading' : 'not available'}`;
  }

  // Today's hourly AQI as 24 thin bars in their category colours; the current hour is outlined. Rebuilt only
  // when the hours change (once an hour), so a refresh does not replay anything.
  function renderAirToday(hours) {
    $('air-today').hidden = hours.length === 0;
    if (hours.length === 0) return;
    const bars = $('aqibars');
    const key = JSON.stringify(hours);
    if (bars.dataset.key !== key) {
      bars.dataset.key = key;
      const max = Math.max(200, ...hours.map((h) => h.us_aqi));
      bars.replaceChildren(...hours.map((h) => {
        const b = document.createElement('span');
        b.className = `ab k-${h.category}`;
        b.title = `${h.hour}: AQI ${h.us_aqi}`;
        b.dataset.hour = h.hour.slice(0, 2);
        b.style.setProperty('--h', String(Math.max(0.04, h.us_aqi / max)));
        return b;
      }));
      const nowH = Number(dhakaHour());
      const current = hours.find((h) => Number(h.hour.slice(0, 2)) === nowH);
      const ahead = hours.filter((h) => Number(h.hour.slice(0, 2)) > nowH);
      const best = ahead.reduce((a, h) => (a === null || h.us_aqi < a.us_aqi ? h : a), null);
      const lo = Math.min(...hours.map((h) => h.us_aqi));
      const hi = Math.max(...hours.map((h) => h.us_aqi));
      // Name a cleaner hour only when it is clearly cleaner (20 AQI points); otherwise give the day's range.
      $('air-best').textContent = best && current && current.us_aqi - best.us_aqi >= 20
        ? `cleaner later: ${best.hour} (AQI ${best.us_aqi})`
        : `range today ${lo}–${hi}`;
    }
    const nowHour = dhakaHour();
    bars.querySelectorAll('.ab').forEach((b) => b.classList.toggle('now', b.dataset.hour === nowHour));
  }

  function dhakaHour() {
    return new Intl.DateTimeFormat('en-GB', { hour: '2-digit', hour12: false, timeZone: 'Asia/Dhaka' }).format(new Date());
  }

  // ---------- Sun ----------
  function renderSun(d) {
    const w = d.weather ?? { status: 'NO_DATA', forecast: [] };
    const has = w.solar_w_m2 !== null && w.solar_w_m2 !== undefined;
    $('sun-sub').textContent = has
      ? `${w.temperature_c === null ? '-' : fixed(1)(w.temperature_c)} °C · ${w.cloud_cover_pct === null ? '-' : fixed(0)(w.cloud_cover_pct)}% cloud`
      : onItsWay(w) ? 'Getting the latest weather.' : 'No weather reading right now.';
    count('solar', has ? w.solar_w_m2 : null, fixed(0));
    $('solar').closest('.tile').classList.toggle('is-off', !has);

    // Today's hourly sun, 06:00 to 18:00, as thin bars; the current hour is marked.
    const bars = $('sunbars');
    const hours = (w.forecast ?? []).filter((h) => { const n = Number(h.hour.slice(0, 2)); return n >= 6 && n < 18; });
    if (bars.dataset.key !== JSON.stringify(hours)) {
      bars.dataset.key = JSON.stringify(hours);
      bars.replaceChildren();
      const max = Math.max(800, ...hours.map((h) => h.solar_w_m2));
      for (const h of hours) {
        const b = document.createElement('span');
        b.className = 'sb';
        b.dataset.hour = h.hour.slice(0, 2);
        b.style.setProperty('--h', String(h.solar_w_m2 / max));
        bars.append(b);
      }
    }
    const nowHour = dhakaHour();
    bars.querySelectorAll('.sb').forEach((b) => b.classList.toggle('now', b.dataset.hour === nowHour));
    $('sun-meta').textContent = w.fetched_at && has ? `Open-Meteo forecast · updated ${hhmm(w.fetched_at)}`
      : `Open-Meteo · ${onItsWay(w) ? 'getting a reading' : 'not available'}`;
  }

  // ---------- Carbon ----------
  function renderCarbon(d) {
    const c = d.carbon ?? { status: 'NO_DATA' };
    const has = c.g_per_kwh !== null && c.g_per_kwh !== undefined;
    const tile = $('carbon-live').closest('.tile');
    const wasOff = tile.classList.contains('is-off');
    $('carbon-live').hidden = !has;
    $('carbon-off').hidden = has;
    tile.classList.toggle('is-off', !has);
    // The cut-wire glyph plays its "break" once, when a feed goes away (or on first show without one).
    if (!has && (!wasOff || firstRender)) {
      $('carbon-off').classList.remove('cut-play');
      void $('carbon-off').offsetWidth; // restart the one-shot animation
      $('carbon-off').classList.add('cut-play');
    }
    if (has) {
      count('carbon', c.g_per_kwh, fixed(0));
      const level = c.g_per_kwh >= 600 ? 'high: heavy loads wait' : c.g_per_kwh >= 400 ? 'moderate' : 'low: a good time for heavy loads';
      $('carbon-sub').textContent = `Grid carbon is ${level}${c.estimated ? ' (estimate)' : ''}`;
    }
    $('carbon-why').textContent = c.status === 'NO_DATA'
      ? 'Bangladesh grid carbon needs an Electricity Maps key; no sample value is shown.'
      : `The last reading (${Format.dateTime(c.fetched_at, 'unknown')}) is too old to show, and no sample value is shown.`;
    if (d.mode !== 'live') $('carbon-then').textContent = 'The simulated day brings its own carbon figures, so the rules keep working.';
    $('carbon-meta').textContent = has ? `Electricity Maps · updated ${hhmm(c.fetched_at)}` : 'Electricity Maps · not available';
  }

  // ---------- Rooms ----------
  const MAX_ROOM_DOTS = 40;

  function renderRooms(d) {
    // Only some rooms have people data. "3 of 173" beside 200 kW of computers read as an empty building full of machines.
    const counted = Math.max(d.zones_counted || d.zones_total, d.zones_occupied);
    $('zones').textContent = `${d.zones_occupied} of ${counted}`;
    const dots = $('room-dots');
    // A dot per room for a floor; one bar for a building, where the dots would push the tile off the screen.
    const bar = counted > MAX_ROOM_DOTS;
    const parts = bar ? 1 : counted;
    dots.classList.toggle('as-bar', bar);
    if (dots.childElementCount !== parts) {
      dots.replaceChildren(...Array.from({ length: parts }, () => { const s = document.createElement('span'); s.className = 'rd'; return s; }));
    }
    if (bar) dots.firstElementChild.style.setProperty('--w', String(d.zones_occupied / counted));
    [...dots.children].forEach((s, i) => s.classList.toggle('on', i < d.zones_occupied));
    renderGreenest(Array.isArray(d.leaderboard) ? d.leaderboard : []);
    $('rooms-meta').textContent = `${d.mode === 'live' ? 'Room check-ins (QR) and sensors' : counted < d.zones_total ? `People are counted in ${counted} of ${d.zones_total} rooms. The others follow the class timetable` : 'Counts only rooms the simulated day has people for, and QR check-ins'} · ${d.mode === 'live' ? `updated ${hhmm(d.generated_at)}` : `building clock ${hhmm(d.building_time)}`}`;
  }

  // SCRUM-86: the greenest rooms today, lowest kWh per occupied hour first. Hidden until there is a ranking.
  function renderGreenest(rows) {
    const list = $('greenest');
    list.replaceChildren();
    list.hidden = rows.length === 0;
    $('greenest-title').hidden = list.hidden;
    for (const row of rows) {
      const item = document.createElement('li');
      const zone = document.createElement('span');
      zone.className = 'green-zone';
      zone.textContent = `${row.rank}. ${row.zone}`;
      const score = document.createElement('span');
      score.className = 'green-score';
      // 0 kWh means none of the room's devices drew power while people were in it: say that in words.
      score.textContent = row.kwh_per_occupied_hour > 0
        ? `${fixed(2)(row.kwh_per_occupied_hour)} kWh per hour in use`
        : 'no power drawn while in use';
      item.append(zone, score);
      list.append(item);
    }
  }

  // ---------- Savings ----------
  function renderSavings(d) {
    $('save-empty').hidden = d.saved_kwh !== null;
    $('saves').hidden = d.saved_kwh === null;
    count('saved-kwh', d.saved_kwh, fixed(2));
    count('saved-co2', d.saved_co2_kg, fixed(2));
    count('saved-bdt', d.saved_bdt, fixed(2));
    $('saved-bdt').title = d.saved_price_note ?? ''; // the card has no room for the price
    $('save-meta').textContent = d.saved_kwh === null
      ? 'EcoSync savings report'
      : `One weekday on the pilot floor, not the campus${d.saved_at ? ` (report of ${Format.date(d.saved_at)})` : ''}.${d.held_back_kwh > 0 ? ` Car charging held back (${fixed(2)(d.held_back_kwh)} kWh) is not counted.` : ''}`;
  }

  function render(d) {
    renderPower(d);
    renderAir(d);
    renderSun(d);
    renderCarbon(d);
    renderRooms(d);
    renderSavings(d);
    firstRender = false;
  }

  function setStatus(ok, d) {
    const status = $('status');
    status.classList.remove('connecting');
    status.classList.toggle('stale', !ok);
    status.classList.toggle('replay', ok && d && d.mode !== 'live');
    if (ok) {
      $('status-text').textContent = d.mode === 'live'
        ? `Live · updated ${hhmm(d.generated_at)}`
        : `Simulated day · ${hhmm(d.building_time)}`;
    } else {
      $('status-text').textContent = lastGood ? `Offline · figures from ${hhmm(lastGood.generated_at)}` : 'Offline';
    }
  }

  // Air and weather not there yet, or old: ask again soon, a few times. A source that stays away is left to the 15 s refresh.
  function askAgain(d) {
    if (isFresh(d.air) && isFresh(d.weather)) askedAgain = 0;
    else if (askedAgain < ASK_AGAIN_MS.length) {
      setTimeout(() => refresh('reload'), ASK_AGAIN_MS[askedAgain]); // past the browser's 15 s copy of the last answer
      askedAgain += 1;
    }
  }

  async function refresh(cache = 'default') {
    try {
      const response = await fetch('api/public/ecoboard.php', { cache, headers: { Accept: 'application/json' } });
      const result = await response.json();
      if (!result.ok) throw new Error(result.error);
      render(result.data);
      lastGood = result.data;
      setStatus(true, result.data);
      $('error').hidden = true;
      document.body.classList.remove('loading');
      askAgain(result.data);
    } catch {
      // Keep the last figures on screen and say they may be old.
      setStatus(false, null);
      if (!lastGood) $('foot-source').textContent = 'not loaded yet';
      $('error').textContent = 'Cannot load the latest figures. The numbers below may be out of date. Retrying every 15 seconds.';
      $('error').hidden = false;
      document.body.classList.remove('loading'); // show the tiles (with their dashes) even when the first try fails
    }
  }

  refresh();
  setInterval(() => refresh(), REFRESH_MS);
})();
