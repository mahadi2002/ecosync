'use strict';

// Sensor keys on the zones page (CR-001, SCRUM-99). Shown to the Super Admin only: the keys are asked for
// only when the Super Admin is logged in (the server refuses anyone else with 403). A new key is shown once.
(() => {
  const $ = (id) => document.getElementById(id);

  function cell(text) {
    const td = document.createElement('td');
    td.textContent = text; // never innerHTML
    return td;
  }

  function say(text, isError) {
    $('key-message').textContent = text;
    $('key-message').className = `message ${isError ? 'error' : 'success'}`;
    $('key-message').hidden = text === '';
  }

  async function load() {
    const keys = await Api.get('api/sensor-keys.php');
    $('key-rows').replaceChildren(...keys.map((k) => {
      const row = document.createElement('tr');
      row.append(
        cell(k.target),
        cell(k.kind === 'zone' ? 'Occupancy' : 'Watts'),
        cell(k.last_used_at ?? 'Never'),
        cell(k.revoked_at ? `Revoked ${k.revoked_at}` : 'Active'),
      );
      const actions = document.createElement('td');
      if (!k.revoked_at) {
        const revoke = document.createElement('button');
        revoke.type = 'button';
        revoke.className = 'secondary';
        revoke.textContent = 'Revoke';
        revoke.setAttribute('aria-label', `Revoke the key for ${k.target}`);
        revoke.addEventListener('click', async () => {
          if (!window.confirm(`Revoke the key for ${k.target}? Its sensor stops being accepted at once.`)) return;
          try {
            await Api.delete(`api/sensor-keys.php?id=${k.id}`);
            say(`The key for ${k.target} was revoked.`, false);
            await load();
          } catch (error) {
            say(error.message, true);
          }
        });
        actions.append(revoke);
      }
      row.append(actions);
      return row;
    }));
    $('key-empty').hidden = keys.length > 0;
  }

  async function create(event) {
    event.preventDefault();
    const kind = $('key-kind').value;
    const name = $('key-target').value.trim();
    const submit = event.submitter ?? event.target.querySelector('button');
    submit.disabled = true; // a double click would make a second key that is never shown
    $('key-new').hidden = true;
    try {
      const made = await Api.post('api/sensor-keys.php', { [kind]: name });
      $('key-value').textContent = made.key;
      $('key-new-target').textContent = made.target;
      $('key-new').hidden = false;
      say('', false);
      await load();
    } catch (error) {
      say(error.message, true);
    } finally {
      submit.disabled = false;
    }
  }

  document.addEventListener('DOMContentLoaded', async () => {
    try {
      // Ask only as the building operator (CR-002): anyone else would get a 403 in the console for nothing.
      const { user } = await Api.session();
      if (!user || user.operator !== true) return;
      await load();
    } catch {
      return; // not the building operator, or no sensor support here: nothing to show
    }
    $('sensor-keys').hidden = false;
    $('key-form').addEventListener('submit', create);
  });
})();
