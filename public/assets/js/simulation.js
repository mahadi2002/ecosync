'use strict';

// Simulation panel on the dashboard (FR-12, NFR-02, SCRUM-31).
// While the clock runs, this page calls POST api/simulation/tick.php once a second.
// The server moves the clock by the real time since the last tick, so a second tab
// that also ticks does not make the clock run faster.
//   SimPanel.start({ onTick(state, changed) {...} });  // errors show in the panel's own #sim-message
// Live mode (CR-001): the clock is the real clock and moves on the server; the panel only shows it,
// asking every 15 seconds. The controls show only when the server says this user may use them.
const SimPanel = (() => {
  const TICK_MS = 1000;
  const LIVE_TICK_MS = 15000;
  const $ = (id) => document.getElementById(id);
  let timer = null;
  let ticking = false; // a slow tick is never overlapped by the next one
  let acting = false; // one button action at a time
  let actions = 0; // counts button actions, so a tick answer older than the last action is dropped
  let hooks = { onTick() {} };
  let last = null; // the latest state from the server

  function showError(text) {
    $('sim-message').textContent = text;
    $('sim-message').hidden = text === '';
  }

  // Play needs a day that is not over; reset always works.
  function enableButtons(state) {
    document.querySelectorAll('#sim-speeds button, #sim-reset').forEach((button) => { button.disabled = false; });
    $('sim-play').disabled = state.day_over && !state.running;
    $('sim-step').disabled = state.day_over;
  }

  function render(state) {
    if (state.can_control === undefined && last) state.can_control = last.can_control; // tick answers omit it
    last = state;
    const live = state.mode === 'live';
    const [day, clock] = state.sim_time.split(' ');
    $('sim-clock').textContent = clock;
    $('sim-day').textContent = live
      ? `Real time, ${day}. Rooms without a sensor follow ${state.scenario ? state.scenario.name : 'the scenario'}.`
      : state.scenario ? `${state.scenario.name}, ${day}` : day;
    $('sim-title').textContent = live ? 'Live' : 'Simulation';
    $('sim-controls').hidden = live || state.can_control === false;

    const status = live ? 'Live' : state.day_over ? 'Day over' : state.running ? 'Running' : 'Paused';
    $('sim-status').textContent = status;
    $('sim-status').className = `badge ${state.running ? 'active' : state.day_over ? 'pending' : ''}`;

    $('sim-play').textContent = state.running ? 'Pause' : 'Play';
    $('sim-play').setAttribute('aria-label', state.running ? 'Pause the simulation' : 'Play the simulation');
    document.querySelectorAll('#sim-speeds button').forEach((button) => {
      button.setAttribute('aria-pressed', String(Number(button.dataset.speed) === state.speed));
    });
    enableButtons(state);

    const event = state.events.at(-1);
    if (event && !live) {
      const what = {
        occupancy: () => `${event.target} ${event.value === 1 ? 'occupied' : 'empty'}`,
        carbon: () => `grid carbon ${event.value} g/kWh`,
        solar: () => `sunshine ${event.value} W/m²`,
      }[event.type]?.() ?? `${event.target} drew ${event.value} W`;
      $('sim-last').textContent = `Last scenario event: ${event.time} ${what}`;
    } else if (state.day_over) {
      $('sim-last').textContent = 'The simulated day is over. Reset to play it again.';
    }

    if (state.running || live) startTicking(live ? LIVE_TICK_MS : TICK_MS); // a live clock moves on every tick.php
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
    document.querySelectorAll('#simulation button').forEach((button) => { button.disabled = true; });
    try {
      const state = await Api.post('api/simulation/control.php', { action, ...body });
      showError('');
      apply(state, true); // buttons are rare: refresh the whole dashboard after each
    } catch (error) {
      showError(error.message);
    } finally {
      acting = false;
      enableButtons(last);
    }
  }

  async function tick() {
    if (ticking || acting) return;
    ticking = true;
    const before = actions;
    try {
      const state = await Api.post('api/simulation/tick.php');
      // A pause clicked while this tick was on its way must not show "Running" again.
      const changed = state.events.length > 0 || state.rule_decisions.length > 0;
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
    if (timer === null) timer = window.setInterval(tick, ms);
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
      if (window.confirm('Reset the simulated day to 00:00? Its replayed readings and scenario occupancy are cleared.')) {
        $('sim-last').textContent = '';
        call('reset');
      }
    });
    document.querySelectorAll('#sim-speeds button').forEach((button) => {
      button.addEventListener('click', () => call('speed', { speed: Number(button.dataset.speed) }));
    });

    const state = await Api.get('api/simulation/control.php');
    render(state); // a clock left running by another tab or a reload keeps going here
    $('simulation').hidden = false;
    return state;
  }

  return { start };
})();
