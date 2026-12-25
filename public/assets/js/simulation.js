'use strict';

// Simulation panel on the dashboard (FR-12, NFR-02, SCRUM-31).
// While the clock runs, this page calls POST api/simulation/tick.php once a second.
// The server moves the clock by the real time since the last tick, so a second tab
// that also ticks does not make the clock run faster.
//   SimPanel.start({ onTick(state, changed) {...} });  // errors show in the panel's own #sim-message
// Every place but UIU follows the real time of day (mode real, CR-007), and so does UIU in live mode (CR-001): then the clock is the real clock and moves on the server; the panel only shows it,
// asking every 15 seconds. The controls show only when the server says this user may use them.
const SimPanel = (() => {
  const TICK_MS = 1000;
  const LIVE_TICK_MS = 15000;
  const $ = (id) => document.getElementById(id);
  let timer = null;
  let timerMs = 0;
  let ticking = false; // a slow tick is never overlapped by the next one
  let acting = false; // one button action at a time
  let actions = 0; // counts button actions, so a tick answer older than the last action is dropped
  let hooks = { onTick() {} };
  let last = null; // the latest state from the server
  let scenarios = []; // [{id, name, file}] for the picker (SCRUM-84)

  function showError(text) {
    $('sim-message').textContent = text;
    $('sim-message').hidden = text === '';
  }

  // Play needs a day that is not over; reset always works.
  function enableButtons(state) {
    document.querySelectorAll('#sim-speeds button, #sim-reset').forEach((button) => { button.disabled = false; });
    $('sim-scenario').disabled = scenarios.length < 2;
    $('sim-play').disabled = state.day_over && !state.running;
    $('sim-step').disabled = state.day_over;
  }

  function render(state) {
    if (state.can_control === undefined && last) state.can_control = last.can_control; // tick answers omit it
    if (state.also_real === undefined && last) state.also_real = last.also_real;
    last = state;
    const live = state.mode !== 'simulation';
    const real = state.mode === 'real';
    const [day, clock] = state.sim_time.split(' ');
    $('sim-clock').textContent = clock;
    $('sim-day').textContent = real
      ? `Your place runs on the real time of day, ${Format.date(day)}. A device or room without a sensor shows an estimate.`
      : live
      ? `Real time, ${Format.date(day)}. Rooms without a sensor follow a simulated day${state.scenario ? ` (${state.scenario.name})` : ''}.`
      : state.scenario ? `${state.can_control === false ? 'Building day: ' : ''}${state.scenario.name}, ${Format.date(day)}` : Format.date(day);
    $('sim-title').textContent = real ? 'Real time' : live ? 'Live' : state.can_control === false ? 'Simulated day' : 'Simulation';
    $('sim-controls').hidden = live || state.can_control === false;

    const status = live ? 'Live' : state.day_over ? 'Day over' : state.running ? 'Running' : 'Paused';
    $('sim-status').textContent = status;
    $('sim-status').className = `badge ${state.running ? 'active' : state.day_over ? 'pending' : ''}`;

    if (state.scenario && scenarios.some((s) => s.id === state.scenario.id)) $('sim-scenario').value = String(state.scenario.id);
    $('sim-play').textContent = state.running ? 'Pause' : 'Play';
    $('sim-play').setAttribute('aria-label', state.running ? 'Pause the simulation' : 'Play the simulation');
    document.querySelectorAll('#sim-speeds button').forEach((button) => {
      button.setAttribute('aria-pressed', String(Number(button.dataset.speed) === state.speed));
    });
    enableButtons(state);

    const event = state.events.at(-1);
    if (state.can_control === false && !live) {
      $('sim-last').textContent = `The UIU building's account plays, pauses and resets this day${state.running ? '' : ', so the figures wait until it plays again'}.`;
    } else if (event && !live) {
      const what = {
        occupancy: () => `${event.target} ${event.value === 1 ? 'occupied' : 'empty'}`,
        carbon: () => `grid carbon ${event.value} g/kWh`,
        solar: () => `sunshine ${event.value} W/m²`,
      }[event.type]?.() ?? `${event.target} drew ${event.value} W`;
      $('sim-last').textContent = `Last event of the day: ${event.time} ${what}`;
    } else if (state.day_over) {
      $('sim-last').textContent = 'The simulated day is over. Reset to play it again.';
    }
    $('sim-other').hidden = state.also_real !== true;

    if (state.running && !live) startTicking(TICK_MS);
    else if (live || state.also_real) startTicking(LIVE_TICK_MS); // the real clock moves on every tick.php
    else stopTicking();
  }

  // changed: the clock moved and the scenario or the rules may have changed devices.
  function apply(state, changed) {
    render(state);
    hooks.onTick(state, changed);
  }

  async function call(action, body) {
    if (acting) return;
    acting = true;
    actions += 1;
    const focused = document.activeElement; // SCRUM-81: disabling the buttons drops focus; put it back after
    document.querySelectorAll('#simulation button, #sim-scenario').forEach((control) => { control.disabled = true; });
    try {
      const state = await Api.post('api/simulation/control.php', { action, ...body });
      showError('');
      apply(state, true); // buttons are rare: refresh the whole dashboard after each
      if (action === 'reset') ActivityFeed.restart();
    } catch (error) {
      showError(error.message);
    } finally {
      acting = false;
      enableButtons(last);
      if (last && last.scenario) $('sim-scenario').value = String(last.scenario.id); // a refused switch shows the day that runs
      if (focused?.isConnected && !focused.disabled && document.activeElement === document.body) focused.focus();
    }
  }

  async function tick() {
    if (ticking || acting) return;
    ticking = true;
    const before = actions;
    try {
      const state = await Api.post('api/simulation/tick.php');
      // A pause clicked while this tick was on its way must not show "Running" again.
      const changed = state.events.length > 0 || state.rule_decisions.length > 0
        || (state.mode === 'simulation' && !state.running && last?.also_real === true); // only the other places moved
      showError('');
      if (before === actions) apply(state, changed);
      else if (changed) hooks.onTick(state, true); // still reload what this tick changed
    } catch (error) {
      showError(`Simulation stopped updating: ${error.message}`);
      // Logged out or no longer allowed: ticking again every second would only repeat the error.
      if (error.status === 401 || error.status === 403) stopTicking();
    } finally {
      ticking = false;
    }
  }

  function startTicking(ms) {
    if (timer !== null && timerMs === ms) return;
    stopTicking();
    timerMs = ms;
    timer = window.setInterval(tick, ms);
  }

  function stopTicking() {
    if (timer !== null) window.clearInterval(timer);
    timer = null;
  }

  async function start(callbacks) {
    hooks = { ...hooks, ...callbacks };
    $('sim-play').addEventListener('click', () => call(last.running ? 'pause' : 'play'));
    $('sim-step').addEventListener('click', () => call('step', { minutes: 15 }));
    $('sim-reset').addEventListener('click', () => {
      if (window.confirm('Reset the simulated day to 00:00? Its readings and the people it put in the rooms are cleared.')) {
        $('sim-last').textContent = '';
        call('reset');
      }
    });
    document.querySelectorAll('#sim-speeds button').forEach((button) => {
      button.addEventListener('click', () => call('speed', { speed: Number(button.dataset.speed) }));
    });
    // SCRUM-84: another kind of day starts from 00:00, so switching is a reset with that scenario.
    $('sim-scenario').addEventListener('change', () => {
      const picked = scenarios.find((s) => String(s.id) === $('sim-scenario').value);
      const ask = picked ? `Switch to "${picked.name}"? The clock goes back to 00:00`
        + `${last.running ? ' and pauses' : ''}, and the day's readings are cleared.` : '';
      if (picked && window.confirm(ask)) {
        $('sim-last').textContent = '';
        call('reset', { scenario_id: picked.id });
      } else if (last.scenario) {
        $('sim-scenario').value = String(last.scenario.id);
      }
    });

    const state = await Api.get('api/simulation/control.php');
    render(state); // at once: a clock left running by another tab or a reload keeps going, and the list of days can wait
    $('simulation').classList.remove('reserving');
    if (state.can_control !== false && state.mode === 'simulation') { // the same test that shows #sim-controls
      try {
        scenarios = await Api.get('api/scenarios.php');
      } catch {
        scenarios = []; // the picker stays empty and disabled; the rest of the panel works
      }
      $('sim-scenario').replaceChildren(...scenarios.map((s) => {
        const option = document.createElement('option');
        option.value = String(s.id);
        option.textContent = s.name; // never innerHTML
        return option;
      }));
      // From the newest state, not the first one: the clock may have moved while the list loaded.
      if (last.scenario) $('sim-scenario').value = String(last.scenario.id);
      if (!acting) enableButtons(last);
    }
    return last;
  }

  return { start };
})();
