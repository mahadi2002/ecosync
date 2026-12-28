// The changing text beside the sign-in card (login.html and signup.html). Loaded with "defer".
//   - The first message is in the HTML, so the page is complete without this script.
//   - The figures come from the public Eco Board data (no session). A message whose figures are missing is left out,
//     so nothing here is ever an invented or old number.
//   - The bar of the current dot is the clock: when it is full, the next message comes. It waits while the pointer or the
//     keyboard is on the text and while the tab is hidden, stops for good when somebody picks a message, and never
//     starts for people who asked for less motion (WCAG 2.2.2).
//   - The scene at the bottom lights up the part that the message is about (body[data-story], app.css).
(() => {
  const intro = document.querySelector('.auth-intro');
  const stage = intro?.querySelector('.story-stage');
  if (!stage) return;
  const calm = window.matchMedia('(prefers-reduced-motion: reduce)');
  const isNumber = (value) => typeof value === 'number' && Number.isFinite(value);
  const say = (value, digits = 0) => value.toLocaleString('en-US', { maximumFractionDigits: digits });

  function node(tag, className, text) {
    const element = document.createElement(tag);
    element.className = className;
    if (text !== undefined) element.textContent = text;
    return element;
  }

  function build({ eyebrow, headline, lead, points }) {
    const box = node('div', 'story');
    const list = node('ul', 'auth-points');
    list.append(...points.map((point) => node('li', '', point)));
    box.append(node('p', 'auth-eyebrow', eyebrow), node('p', 'auth-headline', headline), node('p', 'auth-lead', lead), list);
    return box;
  }

  function stories(board) {
    const all = [{ scene: 'rooms', note: 'Watching every room', box: stage.querySelector('.story') }];
    const add = (scene, note, eyebrow, headline, lead, points) => all.push({ scene, note, box: build({ eyebrow, headline, lead, points }) });
    const { air, weather } = board ?? {};
    if (board && [board.saved_kwh, board.saved_co2_kg, board.saved_bdt].every(isNumber) && board.saved_kwh > 0) {
      add('rooms', 'Room empty: lights off', 'One simulated day at UIU', `${say(board.saved_kwh, 2)} kWh saved in a single day.`,
        `That is ${say(board.saved_co2_kg, 2)} kg of CO2 and BDT ${say(board.saved_bdt, 2)}, with nobody walking around to switch things off.`,
        ['The same day, with and without the rules', ...(isNumber(board.held_back_kwh) && board.held_back_kwh > 0 ? [`${say(board.held_back_kwh, 2)} kWh of car charging held back, not counted as saved`] : []), 'Every figure can be traced in the reports']);
    }
    add('solar', 'Solar fills the battery', 'Solar, battery and grid', 'The sun first. The grid last.',
      'EcoSync uses your own solar power, stores what is left and buys only the rest.',
      [...(weather?.status === 'LIVE' && isNumber(weather.solar_w_m2) && weather.solar_w_m2 > 0 ? [`Sunlight in Dhaka now: ${say(weather.solar_w_m2)} W per square metre`] : []), 'The battery helps in the expensive evening hours', 'Extra solar power goes back to the grid']);
    add('rules', 'Your switch wins', 'You stay in charge', 'Flip a switch, and it stays your way.',
      'Your own choice holds for 60 minutes before the energy rules may act again.',
      ['Safety always comes first', 'Every automatic switch says why it happened', 'Rules in your place start only when you allow them']);
    if (air?.status === 'LIVE' && isNumber(air.us_aqi) && air.category?.label) {
      add('grid', 'Reading the city', 'Dhaka right now', `The air outside: AQI ${say(air.us_aqi)}, ${air.category.label.toLowerCase()}.`,
        'EcoSync shows the air and the weather of the city beside what your building uses.',
        [...(isNumber(air.pm2_5) ? [`Fine dust (PM2.5): ${say(air.pm2_5, 1)} µg per cubic metre`] : []), ...(weather?.status === 'LIVE' && isNumber(weather.temperature_c) ? [`Temperature: ${say(weather.temperature_c, 1)} °C`] : []), 'Open data from Open-Meteo, refreshed during the day']);
    }
    if (board && isNumber(board.devices_total) && isNumber(board.zones_total) && board.devices_total > 0) {
      add('grid', 'One room or a campus', 'Grows with you', `${say(board.devices_total)} devices, ${say(board.zones_total)} rooms, one dashboard.`,
        'That is the simulated UIU building. Yours can start with a single room.',
        ['Room, home, floor or whole building', 'Move up or down at any time', 'Your rooms stay private, also from the admins']);
    }
    return all;
  }

  function start(all) {
    const dots = node('div', 'story-dots');
    dots.setAttribute('role', 'group');
    dots.setAttribute('aria-label', 'More about EcoSync');
    const note = document.querySelector('.as-note text');
    let current = 0;

    function show(index) {
      current = index;
      all.forEach(({ box }, i) => box.classList.toggle('is-on', i === index));
      [...dots.children].forEach((dot, i) => {
        if (i === index) dot.setAttribute('aria-current', 'true');
        else dot.removeAttribute('aria-current');
      });
      document.body.dataset.story = all[index].scene;
      if (note) note.textContent = all[index].note;
    }

    all.forEach(({ box }, i) => {
      if (i > 0) stage.append(box);
      const dot = node('button', 'story-dot');
      dot.type = 'button';
      dot.setAttribute('aria-label', `Message ${i + 1} of ${all.length}: ${box.querySelector('.auth-headline').textContent}`);
      dot.append(node('span', ''));
      dot.addEventListener('click', () => {
        dots.classList.add('is-stopped');
        show(i);
      });
      dots.append(dot);
    });
    dots.addEventListener('animationend', (event) => {
      if (event.animationName === 'story-clock' && !calm.matches) show((current + 1) % all.length);
    });
    intro.append(dots);
    show(0);
  }

  // Not Api.get: it would start a session, and the first Sign in must not race with a second one.
  fetch('api/public/ecoboard.php', { credentials: 'omit' })
    .then((response) => (response.ok ? response.json() : null))
    .then((body) => body?.data ?? null, () => null)
    .then((board) => start(stories(board)));
})();
