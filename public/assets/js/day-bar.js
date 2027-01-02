'use strict';

// The bar under the menu draws the place's day so far (api/day.php): grey is the power in use, yellow the part that came
// straight from solar. Slide along it with the pointer, a finger or the arrow keys to read any hour.
(() => {
  const $ = (id) => document.getElementById(id);
  const bar = $('day');
  const ride = $('day-ride');
  if (!bar || !ride || typeof Api === 'undefined') return;
  const svg = ride.firstElementChild;
  const EVERY_MS = 60000;
  const MIN_GAP_MS = 5000;
  let day = null;
  let at = null; // the step being read; null is now
  let last = 0;
  let waiting = 0;

  const steps = () => 1440 / day.step_minutes;
  const nowStep = () => { const [h, m] = day.time.split(':').map(Number); return (h * 60 + m) / day.step_minutes; };
  const clock = (step) => { const m = step * day.step_minutes; return `${String(Math.floor(m / 60)).padStart(2, '0')}:${String(m % 60).padStart(2, '0')}`; };
  const kw = (value) => `${value.toFixed(value < 10 ? 2 : 1)} kW`;

  function draw() {
    if (!day) return;
    const w = ride.clientWidth;
    const h = ride.clientHeight;
    if (w === 0) return;
    const now = nowStep();
    const points = day.points;
    const most = Math.max(0.05, day.now.load_kw, ...points.map((p) => p[1]));
    const x = (step) => (step / steps()) * w;
    const y = (value) => h - (value / most) * (h - 22);
    // Steps, not slopes: each ten minutes is one average. A gap in the data stays a gap.
    const area = (value) => points.map((p) => {
      const end = Math.min(p[0] + 1, now);
      return end <= p[0] ? '' : `M${x(p[0]).toFixed(1)} ${h}V${y(value(p)).toFixed(1)}H${(x(end) + 0.5).toFixed(1)}V${h}Z`;
    }).join('');
    const read = at === null ? null : points.find((p) => p[0] === at);
    const load = at === null ? day.now.load_kw : read?.[1];
    const sun = at === null ? day.now.solar_kw : read?.[2];
    const here = Math.min(w - 5, Math.max(5, x(at === null ? now : Math.min(at + 0.5, now)))); // the whole dot, also at midnight
    const every = w < 480 ? 6 : 3;
    const hours = [];
    for (let t = every; t < 24; t += every) if (Math.abs(x((t * 60) / day.step_minutes) - here) > 30) hours.push(t);
    svg.setAttribute('viewBox', `0 0 ${w} ${h}`);
    // Numbers only, all made here.
    svg.innerHTML = `<path class="day-use" d="${area((p) => p[1])}"/><path class="day-sun" d="${area((p) => p[2])}"/>`
      + hours.map((t) => `<text x="${x((t * 60) / day.step_minutes).toFixed(1)}" y="13">${String(t).padStart(2, '0')}:00</text>`).join('')
      + `<path class="day-line" d="M${here.toFixed(1)} 0V${h}"/>`
      + (load === undefined ? '' : `<circle class="day-dot" cx="${here.toFixed(1)}" cy="${Math.min(h - 5, y(load)).toFixed(1)}" r="5"/>`);

    const when = at === null ? 'Now' : `At ${clock(at)}`;
    const share = !day.has_solar || !load ? '' : sun > 0 ? `, ${Math.round((sun / load) * 100)}% solar` : ', no solar';
    $('day-kw').textContent = load === undefined ? 'No data' : kw(load);
    $('day-when').textContent = when + share;
    ride.setAttribute('aria-valuemax', String(Math.floor(now)));
    ride.setAttribute('aria-valuenow', String(at ?? Math.floor(now)));
    ride.setAttribute('aria-valuetext', `${at === null ? `Now, ${day.time}` : clock(at)}: ${load === undefined ? 'no data' : kw(load)}${share}`);
  }

  function go(step) {
    if (!day) return;
    const now = Math.floor(nowStep());
    at = step === null || step >= now ? null : Math.max(0, step);
    draw();
  }
  const slide = (event) => {
    if (!day) return;
    const box = ride.getBoundingClientRect();
    go(Math.floor(((event.clientX - box.left) / box.width) * steps()));
  };
  ride.addEventListener('pointerdown', slide);
  ride.addEventListener('pointermove', slide);
  ride.addEventListener('pointerleave', () => go(null));
  ride.addEventListener('blur', () => go(null));
  ride.addEventListener('keydown', (event) => {
    if (!day) return;
    const from = at ?? Math.floor(nowStep());
    const to = { ArrowLeft: from - 1, ArrowDown: from - 1, ArrowRight: from + 1, ArrowUp: from + 1, PageDown: from - 6, PageUp: from + 6, Home: 0, End: Infinity }[event.key];
    if (to === undefined) return;
    event.preventDefault();
    go(to);
  });
  new ResizeObserver(draw).observe(ride);

  async function load() {
    window.clearTimeout(waiting);
    waiting = 0;
    last = Date.now();
    try {
      day = await Api.get('api/day.php');
      draw();
    } catch (error) {
      if (day === null && error.status > 0 && error.status < 500) bar.hidden = true; // a server without this API shows no day
    }
  }
  // Soon, but not more often than every five seconds: the dashboard asks after each of its own updates.
  function soon() {
    if (waiting || document.hidden) return;
    waiting = window.setTimeout(load, Math.max(300, MIN_GAP_MS - (Date.now() - last)));
  }

  document.addEventListener('DOMContentLoaded', async () => {
    const user = await Api.me();
    if (user.role === 'SUPER_ADMIN' || user.role === 'ADMIN') return;
    await load();
    const updated = $('updated');
    if (updated) new MutationObserver(soon).observe(updated, { childList: true, characterData: true, subtree: true });
    $('refresh').addEventListener('click', load);
    document.addEventListener('ecosync:power-cut', soon);
    document.addEventListener('visibilitychange', () => { if (!document.hidden) soon(); });
    window.setInterval(() => { if (!document.hidden) soon(); }, EVERY_MS);
  });
})();
