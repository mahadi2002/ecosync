'use strict';

// Dashboard: the power-cut drill inside the Energy flow card, from GET api/power-cut.php. It compares how long the battery
// lasts with everything on and with only the devices that are kept, and starts or ends the cut (POST, the owner only).
(() => {
  const $ = (id) => document.getElementById(id);
  let place = null;
  let busy = false;
  let switching = false; // hundreds of devices take a second or two

  const kw = (n) => `${Number(n).toFixed(2)} kW`;
  const overload = (plan) => plan.kw > place.max_kw; // the battery cannot give that much at once
  function lasts(plan) {
    if (plan.minutes === null) return 'Nothing is on';
    if (plan.minutes === 0) return overload(plan) ? 'Goes dark at once' : 'The battery is empty';
    return `${Math.floor(plan.minutes / 60)} h ${plan.minutes % 60} min`;
  }

  function time(label, plan, longest, name) {
    const [dt, dd, bar, words] = ['dt', 'dd', 'span', 'strong'].map((tag) => document.createElement(tag));
    dt.textContent = label;
    bar.className = `power-cut-bar ${name}`;
    bar.style.setProperty('--share', (plan.minutes ?? longest) / longest);
    words.textContent = lasts(plan);
    dd.append(bar, words);
    if (overload(plan)) {
      const why = document.createElement('small');
      why.textContent = `It needs ${kw(plan.kw)}. The battery can give ${kw(place.max_kw)}.`;
      dd.append(why);
    }
    return [dt, dd];
  }

  function item(device, stays) {
    const li = document.createElement('li');
    const text = document.createElement('span');
    text.textContent = `${device.name}, ${device.room} (${Math.round(device.watts)} W)${device.safety_critical ? ', safety-critical' : ''}`; // never innerHTML
    li.append(text);
    if (place.can_manage && place.since === null && !device.safety_critical) {
      const button = document.createElement('button');
      button.type = 'button';
      button.className = 'link-button';
      button.textContent = stays ? 'Let it go off' : 'Keep it on';
      button.setAttribute('aria-label', `${button.textContent}: ${device.name}, ${device.room}`);
      button.disabled = busy;
      button.addEventListener('click', () => choose(device, stays ? 'SHED' : 'KEEP'));
      li.append(button);
    }
    return li;
  }

  function render() {
    $('power-cut').hidden = !place || place.battery_kwh <= 0;
    const down = !$('power-cut').hidden && place.since !== null;
    $('power-cut-top').hidden = !down;
    $('power-cut-top').textContent = down ? `Power cut in ${place.name} since ${place.since.slice(11, 16)}. ${place.sheds.count} ${place.sheds.count === 1 ? 'device is' : 'devices are'} off${place.charge_kwh > 0 ? '; the rest runs on the battery' : ''}.` : '';
    if ($('power-cut').hidden) return;
    $('power-cut').classList.toggle('down', down);
    $('power-cut-line').textContent = down
      ? `Power cut since ${place.since.slice(11, 16)}. ${place.sheds.count} ${place.sheds.count === 1 ? 'device is' : 'devices are'} off to save the battery (${place.charge_kwh} kWh, without sun).`
      : `If the power went now, how long would the battery last? It holds ${place.charge_kwh} kWh.`;
    const longest = Math.max(place.everything_on.minutes ?? 0, place.kept_only.minutes ?? 0, 1);
    $('power-cut-times').replaceChildren(
      ...(down ? [] : time('Everything stays on', place.everything_on, longest, 'all')),
      ...time(down ? 'Battery left' : 'Only what matters', place.kept_only, longest, 'kept'),
    );
    $('power-cut-button').textContent = switching ? 'Switching…' : down ? 'The grid is back' : 'Start a power cut';
    $('power-cut-button').disabled = busy;
    $('power-cut-button').hidden = !place.can_manage;
    $('power-cut-summary').textContent = `${place.keeps.count} stay on, ${place.sheds.count} ${down ? 'are' : 'would be'} off`;
    for (const [id, group, title] of [['power-cut-on', place.keeps, 'On'], ['power-cut-off', place.sheds, 'Off']]) {
      const { count, first } = group;
      $(`${id}-title`).textContent = count > first.length ? `${title}: the ${first.length} biggest of ${count}` : `${title}: ${count}`;
      $(id).replaceChildren(...first.map((d) => item(d, id === 'power-cut-on')));
    }
  }

  async function load() {
    const id = $('energy').dataset.siteId;
    if (!id || typeof Api === 'undefined') { place = null; render(); return; }
    try {
      const { places } = await Api.get('api/power-cut.php');
      place = places.find((p) => String(p.site_id) === id) ?? null;
    } catch (error) {
      if (String(place?.site_id) === id && (error.status === 0 || error.status >= 500)) return; // a lost answer: keep what is shown
      place = null; // an older server without the drill shows none
    }
    render();
  }

  async function press() {
    if (place.since === null && document.querySelector('#sim-jump:not([hidden])')) { // else the cut starts at an hour the day only passes through
      $('power-cut-message').textContent = 'The day is still being played up to the chosen time. Wait until the clock stops, then start the power cut.';
      $('power-cut-message').hidden = false;
      return;
    }
    busy = true;
    switching = true;
    render();
    $('power-cut-message').hidden = true;
    try {
      place = await Api.post('api/power-cut.php', { site_id: place.site_id, action: place.since === null ? 'start' : 'end' });
      document.dispatchEvent(new Event('ecosync:power-cut')); // the Energy flow card draws the new state at once
      $('refresh')?.click(); // and the rooms below show which devices changed
    } catch (error) {
      $('power-cut-message').textContent = error.message;
      $('power-cut-message').hidden = false;
    } finally {
      busy = false;
      switching = false;
      render();
    }
  }

  async function choose(device, choice) {
    busy = true;
    $('power-cut-message').hidden = true;
    try {
      await Api.patch('api/power-cut.php', { device_id: device.id, in_power_cut: choice });
    } catch (error) {
      $('power-cut-message').textContent = error.message;
      $('power-cut-message').hidden = false;
    }
    busy = false;
    await load();
    $('power-cut-summary').focus(); // the pressed button is gone from the list
  }

  document.addEventListener('DOMContentLoaded', () => {
    if (!$('power-cut')) return;
    $('power-cut-button').addEventListener('click', press);
    document.addEventListener('ecosync:energy-shown', load);
    let last = 0;
    new MutationObserver(() => { // with every refresh of the dashboard, at most every 2 s
      if (Date.now() - last < 2000 || busy) return;
      last = Date.now();
      load();
    }).observe($('updated'), { childList: true, characterData: true, subtree: true });
  });
})();
