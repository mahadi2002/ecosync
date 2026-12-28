'use strict';

// Zones page "Rooftop solar" panel (SCRUM-124): a place's solar size and battery, read from
// GET api/solar.php and saved with PATCH api/sites.php?id=N. Only the place's creator and the
// Super Admin can save; everyone else sees the values.
(() => {
  const $ = (id) => document.getElementById(id);
  let sites = [];

  function say(text, isError) {
    $('solar-message').textContent = text;
    $('solar-message').classList.toggle('error', isError);
    $('solar-message').hidden = text === '';
  }

  // What is stored now, in words: "1.2 kW solar and a 0.42 kWh battery".
  function words(site) {
    if (!site.solar_kw && !site.battery_kwh) return 'no solar and no battery';
    return `${site.solar_kw ? `${site.solar_kw} kW solar` : 'no solar'} and ${site.battery_kwh ? `a ${site.battery_kwh} kWh battery` : 'no battery'}`;
  }

  function current() {
    return sites.find((s) => String(s.site_id) === $('solar-site').value) || null;
  }

  function show() {
    const site = current();
    if (!site) return;
    $('solar-kw').value = site.solar_kw === null ? '' : String(site.solar_kw);
    $('battery-kwh').value = site.battery_kwh === null ? '' : String(site.battery_kwh);
    for (const id of ['solar-kw', 'battery-kwh', 'solar-save']) $(id).disabled = !site.can_manage;
    $('solar-example').textContent = `POST ${new URL('api/solar-readings.php', window.location.href).href}\nAuthorization: Bearer esk_...\nContent-Type: application/json\n\n${JSON.stringify({ site: site.name, watts: 850 })}`;
    $('solar-reading').textContent = (site.last_reading_at ? `Latest inverter reading: ${Format.dateTime(site.last_reading_at)}.` : 'No inverter connected: EcoSync estimates the solar power from the sunlight.')
      + (site.can_manage ? '' : ' Only the owner of this place can change it.');
  }

  async function load(keep) {
    const data = await Api.get('api/solar.php');
    sites = data.sites;
    $('solar-site').replaceChildren(...sites.map((s) => {
      const option = document.createElement('option');
      option.value = String(s.site_id);
      option.textContent = s.name;
      return option;
    }));
    if (keep && sites.some((s) => String(s.site_id) === keep)) $('solar-site').value = keep;
    $('solar-settings').hidden = sites.length === 0;
    show();
  }

  document.addEventListener('DOMContentLoaded', () => {
    if (!$('solar-settings') || typeof Api === 'undefined') return;
    $('solar-site').addEventListener('change', () => {
      say('', false);
      show();
    });
    $('solar-form').addEventListener('submit', async (event) => {
      event.preventDefault();
      const site = current();
      if (!site) return;
      const value = (id) => ($(id).value.trim() === '' ? null : Number($(id).value));
      const before = words(site);
      const save = $('solar-save');
      save.disabled = true;
      save.textContent = 'Saving...';
      say('', false);
      try {
        await Api.patch(`api/sites.php?id=${site.site_id}`, { solar_kw: value('solar-kw'), battery_kwh: value('battery-kwh') });
        await load(String(site.site_id));
        // The time and the values make every press visible, also a second one with the same numbers.
        const after = words(current() ?? site);
        const at = new Date().toLocaleTimeString('en-GB');
        say(after === before ? `${site.name} already has ${after}. Nothing changed (${at}).` : `Saved at ${at}: ${site.name} has ${after}. The Dashboard shows it under Energy flow.`, false);
      } catch (error) {
        say(error.message, true); // what was typed stays, to be corrected
        save.disabled = false;
      } finally {
        save.textContent = 'Save solar';
        save.focus();
      }
    });
  });

  // Named before DOMContentLoaded: the page may open on this tab, and room-tabs.js reads the loaders then.
  RoomTabs.whenOpen('sensors', () => load($('solar-site').value || null)); // an older server without the solar API shows no panel
})();
