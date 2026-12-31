'use strict';

// Savings report: "Compared with what?" (the run against people who switch off themselves) and the signed certificate.
(() => {
  const $ = (id) => document.getElementById(id);
  const kwh = (n) => `${Number(n).toFixed(2)} kWh`;

  function row(title, saved, of) {
    const box = document.createElement('div');
    box.className = 'honest-row';
    const text = document.createElement('p');
    text.textContent = title;
    const value = document.createElement('strong');
    value.textContent = `${kwh(saved)} (${of > 0 ? (100 * saved / of).toFixed(1) : '0.0'}%)`;
    const bar = document.createElement('div');
    bar.className = 'budget-bar';
    const fill = document.createElement('span');
    fill.style.transform = `scaleX(${of > 0 ? Math.max(0, saved / of) : 0})`;
    bar.append(fill);
    box.append(text, value, bar);
    return box;
  }

  async function load() {
    let latest;
    try {
      latest = (await Api.get('api/savings.php')).latest;
    } catch {
      return; // reports.js says what is wrong
    }
    $('honest').hidden = !latest?.careful;
    $('certificate').hidden = !latest;
    if (latest?.careful) {
      $('honest-rows').replaceChildren(
        row('If nobody ever switched anything off by hand', latest.saved_kwh, latest.baseline_kwh),
        row('If people switched lights, ACs and projector off after each room\'s last use', latest.careful.saved_kwh, latest.careful.without_rules_kwh),
      );
    }
  }

  async function issue() {
    $('certificate-message').hidden = true;
    $('certificate-issue').disabled = true;
    try {
      const { code } = await Api.post('api/savings/certificate.php');
      const link = new URL(`certificate.html?code=${code}`, window.location.href).href;
      $('certificate-qr').replaceChildren(drawQr(link, 'QR code of the certificate'));
      $('certificate-link').href = link;
      $('certificate-link').textContent = code;
      $('certificate-shown').hidden = false;
      $('certificate-issue').hidden = true;
    } catch (error) {
      $('certificate-message').textContent = error.message;
      $('certificate-message').hidden = false;
    } finally {
      $('certificate-issue').disabled = false;
    }
  }

  document.addEventListener('DOMContentLoaded', () => {
    if (!$('certificate') || typeof Api === 'undefined') return;
    $('certificate-issue').addEventListener('click', issue);
    // reports.js writes the time into #updated when the page has loaded, and again after each new run.
    new MutationObserver(() => {
      $('certificate-shown').hidden = true;
      $('certificate-issue').hidden = false;
      load();
    }).observe($('updated'), { childList: true, characterData: true, subtree: true });
  });
})();
