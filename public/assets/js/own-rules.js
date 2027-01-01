'use strict';

// Rules page for a user's own places (api/place-rules.php): add a suggested rule with one press, make one of your own,
// change, pause or remove it. The UIU building's own list is in rules.js, which starts this one.
const OwnRules = (() => {
  const $ = (id) => document.getElementById(id);
  const PLAIN_ACTIONS = ['TURN_OFF', 'TURN_ON', 'RAISE_AC_SETPOINT_2C', 'RESTORE_AC_SETPOINT', 'PAUSE_EV_CHARGERS', 'RESUME_EV_CHARGERS'];
  const KINDS = { HVAC: 'the ACs', LIGHTING: 'the lights', FAN: 'the fans', IT_LOAD: 'the computers', ENTERTAINMENT: 'the TVs and speakers', EV_CHARGER: 'the car chargers', WATER_PUMP: 'the water pumps', KITCHEN: 'the kitchen appliances', HEATER: 'the heaters', OTHER: 'the other devices' };
  const NEVER_ON = ['KITCHEN', 'HEATER', 'OTHER']; // the server refuses these too
  const NEVER_OFF = ['REFRIGERATION'];
  let data = { places: [], suggestions: [] };
  let place = null;
  let editing = null;

  function el(tag, className, text) {
    const node = document.createElement(tag);
    if (className) node.className = className;
    if (text !== undefined) node.textContent = text; // never innerHTML
    return node;
  }
  function button(text, className, label, onClick) {
    const b = el('button', className, text);
    b.type = 'button';
    b.setAttribute('aria-label', label);
    b.addEventListener('click', () => onClick(b));
    return b;
  }
  function say(text, isError = false) {
    $('message').textContent = text;
    $('message').classList.toggle('error', isError);
    $('message').hidden = text === '';
  }
  async function run(control, work, done) {
    control.disabled = true;
    try {
      await work();
      say(done);
      return true;
    } catch (error) {
      say(error.message, true);
      return false;
    } finally {
      control.disabled = false;
    }
  }

  const nameOf = (list, id) => list.find((x) => x.id === id)?.name;
  // [condition, how long, times, action], each in words
  function parts(rule) {
    const minutes = rule.grace_minutes > 0 ? `${rule.grace_minutes} ${rule.grace_minutes === 1 ? 'minute' : 'minutes'}` : '';
    const times = rule.from_time ? `between ${rule.from_time} and ${rule.to_time}` : '';
    let action = ruleWords(ACTIONS, rule.action_key);
    if (rule.action_key === 'TURN_OFF' || rule.action_key === 'TURN_ON') {
      const what = rule.target_device_id ? nameOf(place.devices, rule.target_device_id) ?? 'a removed device' : KINDS[rule.target_category] ?? 'devices';
      action = `${rule.action_key === 'TURN_OFF' ? 'switch off' : 'switch on'} ${what}`;
    }
    if (rule.zone_id) action += ` in ${nameOf(place.rooms, rule.zone_id) ?? 'a removed room'}`;
    return [rule.condition_key === 'ALWAYS' ? 'it is' : ruleWords(CONDITIONS, rule.condition_key), minutes, times, action];
  }
  function sentence(rule) {
    const [condition, minutes, times, action] = parts(rule);
    const p = el('p', 'rule-sentence');
    p.append(el('strong', '', 'When '));
    if (rule.condition_key === 'ALWAYS') {
      p.append('it is ', el('span', 'term', `${times},`));
    } else {
      p.append(el('span', 'term', condition));
      if (minutes) p.append(' for at least ', el('span', 'term', minutes));
      if (times) p.append(' ', el('span', 'term', times));
      p.append(',');
    }
    p.append(' ', el('strong', '', 'then '), el('span', 'term', `${action}.`));
    return p;
  }

  function card(rule) {
    const li = el('li', `rule-card${rule.enabled ? '' : ' off'}`);
    li.id = `own-rule-${rule.id}`;
    li.tabIndex = -1;
    const head = el('div', 'rule-head');
    const label = el('label', 'switch rule-wire');
    const input = el('input');
    input.type = 'checkbox';
    input.setAttribute('role', 'switch');
    input.checked = rule.enabled;
    input.setAttribute('aria-label', `${rule.name} on`);
    input.addEventListener('change', async () => {
      const enabled = input.checked;
      const ok = await run(input, () => Api.patch(`api/place-rules.php?id=${rule.id}`, { enabled }), `${rule.name} is now ${enabled ? 'on' : 'off'}.`);
      if (ok) rule.enabled = enabled;
      else input.checked = !enabled;
      li.classList.toggle('off', !rule.enabled);
    });
    label.append(input, el('span', 'slider'), DeviceArt.wire(78));
    head.append(el('h3', 'rule-name', rule.name), label);
    const actions = el('div', 'row-actions');
    actions.append(
      button('Edit', 'link-like', `Edit ${rule.name}`, () => openForm(rule)),
      button('Remove', 'link-like', `Remove ${rule.name}`, async (b) => {
        if (await run(b, () => Api.delete(`api/place-rules.php?id=${rule.id}`), `${rule.name} was removed. Devices it switched off stay off until you switch them on.`)) {
          await load();
          $('own-title').focus();
        }
      }),
    );
    li.append(head, sentence(rule), actions);
    return li;
  }

  const isAdded = (s) => place.rules.some((r) => r.suggested_id === s.id || r.name.toLowerCase() === s.name.toLowerCase());

  function suggestion(s) {
    const added = isAdded(s);
    const li = el('li', 'rule-card suggested');
    const head = el('div', 'rule-head');
    head.append(el('h3', 'rule-name', s.name));
    if (added) {
      head.append(el('span', 'badge active', 'Added'));
    } else {
      head.append(button('Add', 'secondary', `Add ${s.name}`, async (b) => {
        if (await run(b, () => Api.post('api/place-rules.php', { site_id: place.id, suggested_id: s.id }), `${s.name} was added to ${place.name}.`)) {
          await load();
          $($('suggested-panel').hidden ? 'own-title' : 'suggested-title').focus(); // the pressed button is gone
        }
      }));
    }
    li.append(head, sentence(s));
    return li;
  }

  function render() {
    $('own-none').hidden = place !== null;
    $('own-body').hidden = place === null;
    $('own-add').hidden = place === null; // nothing to make a rule for
    if (!place) return;
    $('own-place').replaceChildren(...data.places.map((p) => new Option(p.name, p.id, false, p === place)));
    $('own-place-row').hidden = data.places.length < 2;
    $('own-run').checked = place.rules_on;
    $('own-run-row').hidden = place.rules.length === 0;
    $('own-paused').hidden = place.rules_on || place.rules.length === 0;
    $('own-empty').hidden = place.rules.length > 0;
    $('own-list').replaceChildren(...place.rules.map(card));
    $('own-list').classList.toggle('paused', !place.rules_on);
    $('suggested-list').replaceChildren(...data.suggestions.map(suggestion));
    $('suggested-panel').hidden = data.suggestions.every(isAdded); // nothing left to suggest
  }

  async function load() {
    data = await Api.get('api/place-rules.php');
    let wanted = place?.id;
    try { wanted ??= Number(localStorage.getItem('ecosync-rules-place')); } catch { /* storage blocked: the first place */ }
    place = data.places.find((p) => p.id === wanted) ?? data.places[0] ?? null;
    render();
  }

  function fillTargets(rule) {
    const on = $('own-action').value === 'TURN_ON';
    const allowed = (kind) => !(on ? NEVER_ON : NEVER_OFF).includes(kind);
    const devices = place.devices.filter((d) => allowed(d.category) && (on || !d.safety_critical));
    const kinds = Object.keys(KINDS).filter((k) => allowed(k) && place.devices.some((d) => d.category === k));
    const wanted = $('own-target').value || (rule?.target_device_id ? `d${rule.target_device_id}` : rule?.target_category ?? '');
    const group = (label, options) => {
      const g = el('optgroup');
      g.label = label;
      g.append(...options);
      return g;
    };
    $('own-target').replaceChildren(
      ...(kinds.length ? [group('Every one of', kinds.map((k) => new Option(KINDS[k], k)))] : []),
      ...(devices.length ? [group('Only', devices.map((d) => new Option(`${d.name}, ${nameOf(place.rooms, d.zone_id)}`, `d${d.id}`)))] : []),
    );
    if ([...$('own-target').options].some((o) => o.value === wanted)) $('own-target').value = wanted;
  }

  // Shows only the fields this rule uses, and reads the rule back as a sentence.
  function refreshForm() {
    const condition = $('own-condition').value;
    const switches = ['TURN_OFF', 'TURN_ON'].includes($('own-action').value);
    $('own-grace-row').hidden = condition !== 'ZONE_EMPTY';
    if (condition === 'ALWAYS') $('own-timed').checked = true;
    $('own-timed').disabled = condition === 'ALWAYS';
    $('own-times').hidden = !$('own-timed').checked;
    $('own-target-row').hidden = !switches;
    $('own-room-row').hidden = switches && $('own-target').value.startsWith('d');
    const [when, minutes, times, action] = parts(read());
    $('own-preview').textContent = condition === 'ALWAYS' ? `When it is ${times}, then ${action}.` : `When ${when}${minutes ? ` for at least ${minutes}` : ''}${times ? ` ${times}` : ''}, then ${action}.`;
  }

  function read() {
    const switches = ['TURN_OFF', 'TURN_ON'].includes($('own-action').value);
    const target = $('own-target').value;
    const device = switches && target.startsWith('d') ? Number(target.slice(1)) : null;
    const timed = $('own-timed').checked;
    return {
      name: $('own-name').value.trim(),
      condition_key: $('own-condition').value,
      grace_minutes: $('own-condition').value === 'ZONE_EMPTY' ? Number($('own-grace').value) : 0,
      action_key: $('own-action').value,
      target_device_id: device,
      target_category: switches && device === null ? target || null : null,
      zone_id: device === null && $('own-room').value ? Number($('own-room').value) : null,
      from_time: timed ? $('own-from').value : null,
      to_time: timed ? $('own-to').value : null,
      priority: Number($('own-priority').value),
    };
  }

  function openForm(rule) {
    editing = rule;
    $('own-form-title').textContent = rule ? `Edit ${rule.name}` : 'Make your own rule';
    $('own-condition').replaceChildren(...Object.entries({ ALWAYS: 'it is a set time of day', ...CONDITIONS }).map(([key, words]) => new Option(words, key)));
    const actions = rule && !PLAIN_ACTIONS.includes(rule.action_key) ? [rule.action_key, ...PLAIN_ACTIONS] : PLAIN_ACTIONS;
    $('own-action').replaceChildren(...actions.map((key) => new Option(ACTIONS[key], key)));
    $('own-room').replaceChildren(new Option('Every room', ''), ...place.rooms.map((r) => new Option(r.name, r.id)));
    $('own-priority').replaceChildren(new Option('this rule goes first', 1), new Option('no matter', 50), new Option('this rule goes last', 100));
    if (rule && ![1, 50, 100].includes(rule.priority)) $('own-priority').prepend(new Option('keep the order it has', rule.priority));
    $('own-name').value = rule?.name ?? '';
    $('own-condition').value = rule?.condition_key ?? 'ZONE_EMPTY';
    $('own-action').value = rule?.action_key ?? 'TURN_OFF';
    $('own-grace').value = rule?.grace_minutes || 15;
    $('own-room').value = rule?.zone_id ?? '';
    $('own-priority').value = rule?.priority ?? 50;
    $('own-timed').checked = Boolean(rule?.from_time);
    $('own-from').value = rule?.from_time ?? '22:00';
    $('own-to').value = rule?.to_time ?? '06:00';
    $('own-target').replaceChildren();
    fillTargets(rule);
    $('own-form').hidden = false;
    refreshForm();
    $('own-condition').focus();
  }

  async function save(event) {
    event.preventDefault();
    const rule = read();
    if (rule.condition_key === 'ZONE_EMPTY' && !(Number.isInteger(rule.grace_minutes) && rule.grace_minutes >= 1 && rule.grace_minutes <= 1440)) {
      return Fields.fail($('own-grace'), 'Enter whole minutes, from 1 to 1440.');
    }
    if (rule.name === '') { // the sentence is a good enough name
      const action = parts(rule)[3];
      rule.name = (action[0].toUpperCase() + action.slice(1)).slice(0, 90);
    }
    let saved = null;
    const ok = await run($('own-save'), async () => {
      saved = editing ? await Api.patch(`api/place-rules.php?id=${editing.id}`, rule) : await Api.post('api/place-rules.php', { site_id: place.id, ...rule });
    }, `${rule.name} was saved.`);
    if (!ok) return undefined;
    $('own-form').hidden = true;
    await load();
    $(`own-rule-${saved.id}`)?.focus();
    return undefined;
  }

  function start() {
    $('own').hidden = false;
    $('own-add').addEventListener('click', () => openForm(null));
    $('own-cancel').addEventListener('click', () => {
      $('own-form').hidden = true;
      ((editing ? $(`own-rule-${editing.id}`) : null) ?? $('own-add')).focus();
    });
    $('own-form').addEventListener('submit', save);
    $('own-action').addEventListener('change', () => fillTargets(null));
    $('own-form').addEventListener('input', refreshForm);
    $('own-form').addEventListener('change', refreshForm);
    $('own-place').addEventListener('change', () => {
      place = data.places.find((p) => p.id === Number($('own-place').value));
      try { localStorage.setItem('ecosync-rules-place', place.id); } catch { /* storage blocked: asked again next time */ }
      $('own-form').hidden = true;
      render();
    });
    $('own-run').addEventListener('change', async () => {
      const on = $('own-run').checked;
      if (await run($('own-run'), () => Api.patch('api/plan.php', { site_id: place.id, auto_rules: on }), on ? `The rules run in ${place.name}.` : `No rule runs in ${place.name} now. They are kept.`)) place.rules_on = on;
      render();
    });
    return load();
  }

  return { start, load };
})();
