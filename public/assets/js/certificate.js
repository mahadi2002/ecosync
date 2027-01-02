'use strict';

// Public page: shows a certificate and lets anybody try a changed number. Uses api/public/certificate.php only.
(() => {
  const $ = (id) => document.getElementById(id);
  const FIGURES = [
    ['place', 'Place', ''], ['day', 'Day', ''], ['basis', 'Based on', ''],
    ['without_rules_kwh', 'Used without the rules', '\u00a0kWh'], ['with_rules_kwh', 'Used with the rules', '\u00a0kWh'],
    ['saved_kwh', 'Saved', '\u00a0kWh', 'without_rules_kwh'], ['held_back_kwh', 'Car charging held back, not counted', '\u00a0kWh'],
    ['co2_saved_kg', 'CO2 avoided', '\u00a0kg'], ['bdt_saved', 'Money saved', '\u00a0BDT'], ['price', 'Price', ''],
    ['saved_with_careful_people_kwh', 'Saved if people already switch off after the last use of a room', '\u00a0kWh', 'careful_people_without_rules_kwh'], ['run_at', 'Calculated', ''],
  ];
  let certificate = null;

  function stamp(genuine, text) {
    $('stamp').className = `stamp ${genuine ? 'genuine' : 'changed'}`;
    $('stamp').textContent = text;
  }

  // Shows the figures. A damaged text has none: then null, and the page still says that it is not genuine.
  function show(payload) {
    let data;
    try {
      data = JSON.parse(payload);
    } catch {
      $('figures').replaceChildren();
      return null;
    }
    $('figures').replaceChildren(...FIGURES.filter(([key]) => data[key] !== null && data[key] !== undefined).map(([key, label, unit, of]) => {
      const box = document.createElement('div');
      const dt = document.createElement('dt');
      dt.textContent = label;
      const dd = document.createElement('dd');
      const share = of && data[of] > 0 ? ` (${(100 * data[key] / data[of]).toFixed(1)}%)` : '';
      dd.textContent = `${data[key]}${unit}${share}`; // never innerHTML
      box.append(dt, dd);
      return box;
    }));
    return data;
  }

  async function ask(url, options) {
    const answer = await (await fetch(url, options)).json();
    if (!answer.ok) throw new Error(answer.error);
    return answer.data;
  }

  document.addEventListener('DOMContentLoaded', async () => {
    try {
      const code = new URLSearchParams(window.location.search).get('code') ?? '';
      certificate = await ask(`api/public/certificate.php?code=${encodeURIComponent(code)}`);
      const data = show(certificate.payload);
      stamp(certificate.genuine, certificate.genuine ? 'Genuine: no number was changed' : 'Not genuine: the signature does not fit these figures');
      if (!data) return;
      $('explain').hidden = false;
      $('cheat-kwh').value = String(data.saved_kwh);
      $('cheat').hidden = false;
    } catch (error) {
      stamp(false, error.message);
    }
  });

  $('cheat')?.addEventListener('submit', async (event) => {
    event.preventDefault();
    const typed = Number($('cheat-kwh').value);
    // Only the number in the signed text changes; every other letter stays.
    const payload = certificate.payload.replace(/"saved_kwh":[-\d.]+/, `"saved_kwh":${typed}`);
    try {
      const { genuine } = await ask('api/public/certificate.php', {
        method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ payload, signature: certificate.signature }),
      });
      show(payload);
      stamp(genuine, genuine ? 'Genuine: no number was changed' : 'Caught: the signature does not fit your number');
    } catch (error) {
      stamp(false, error.message);
    }
  });
})();
