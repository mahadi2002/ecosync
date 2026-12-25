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

  function current() {
    return sites.find((s) => String(s.site_id) === $('solar-site').value) || null;
  }

  function show() {
    const site = current();
    if (!site) return;
    $('solar-kw').value = site.solar_kw === null ? '' : String(site.solar_kw);
    $('battery-kwh').value = site.battery_kwh === null ? '' : String(site.battery_kwh);
    for (const id of ['solar-kw', 'battery-kwh', 'solar-save']) $(id).disabled = !site.can_manage;
    $('solar-reading').textContent = (site.last_reading_at ? `Latest inverter reading: ${site.last_reading_at}.` : 'No inverter readings yet.')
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
      $('solar-save').disabled = true;
      try {
        await Api.patch(`api/sites.php?id=${site.site_id}`, { solar_kw: value('solar-kw'), battery_kwh: value('battery-kwh') });
        await load(String(site.site_id));
        say(`Saved for ${site.name}.`, false);
      } catch (error) {
        say(error.message, true);
        show();
      }
    });
  });

  // Named before DOMContentLoaded: the page may open on this tab, and room-tabs.js reads the loaders then.
  RoomTabs.whenOpen('sensors', () => load($('solar-site').value || null)); // an older server without the solar API shows no panel
})();
