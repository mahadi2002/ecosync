'use strict';

// Zones page, "Room comfort" (SCRUM-123): each room's latest readings and its comfort thresholds.
// Uses el, cell, button and showMessage from zones.js. Rows the user may not change are read-only.
// The section stays hidden where the comfort API is not there (an older server, the recorded demo).
(() => {
  const rows = document.getElementById('comfort-rows');
  const section = document.getElementById('comfort');
  if (!rows || !section) return;

  function now(c) {
    if (!c) return '–';
    const parts = [];
    if (c.temperature_c !== null) parts.push(`${c.temperature_c.toFixed(1)} °C`);
    if (c.co2_ppm !== null) parts.push(`CO2 ${c.co2_ppm} ppm`);
    if (c.pm25 !== null) parts.push(`PM2.5 ${c.pm25}`);
    return parts.length ? parts.join(', ') : '–';
  }

  function numberInput(value, label) {
    const input = el('input');
    input.type = 'number';
    input.min = '5';
    input.max = '45';
    input.step = '0.5';
    input.value = String(value);
    input.setAttribute('aria-label', label);
    return input;
  }

  function row(z) {
    const tr = el('tr');
    const hot = numberInput(z.hot_c, `${z.name}: cool above, degrees C`);
    const cold = numberInput(z.cold_c, `${z.name}: heat below, degrees C`);
    const on = el('input');
    on.type = 'checkbox';
    on.checked = z.enabled;
    on.setAttribute('aria-label', `${z.name}: comfort rules on`);
    [hot, cold, on].forEach((i) => { i.disabled = !z.can_manage; });
    const actions = el('div', 'row-actions');
    if (z.can_manage) {
      actions.append(button('Save', 'secondary small', `Save comfort settings for ${z.name}`, async (event) => {
        const b = event.currentTarget;
        b.disabled = true;
        try {
          await Api.put(`api/comfort.php?zone_id=${z.id}`, { hot_c: Number(hot.value), cold_c: Number(cold.value), enabled: on.checked });
          showMessage(`${z.name}: comfort settings saved.`, false);
        } catch (error) {
          showMessage(error.message, true);
        }
        b.disabled = false;
      }));
    }
    tr.append(
      cell(z.name, 'Room'),
      cell(z.site ?? '', 'Place'),
      cell(now(z.climate), 'Now'),
      cell(hot, 'Cool above (°C)'),
      cell(cold, 'Heat below (°C)'),
      cell(on, 'On'),
      cell(actions, 'Actions'),
    );
    return tr;
  }

  (async () => {
    try {
      const data = await Api.get('api/comfort.php');
      const draw = () => rows.replaceChildren(...data.zones.filter((z) => Floors.includes(z.name)).map(row));
      draw();
      document.addEventListener('ecosync:floor', draw); // the floor picker (floors.js)
      section.hidden = false;
    } catch {
      // No comfort API (older server, recorded demo): leave the section hidden.
    }
  })();
})();
