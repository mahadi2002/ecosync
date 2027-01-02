'use strict';

// Account panel, "Suggested rules": the list every user may add rules from (api/suggested-rules.php). No user's data here.
(() => {
  const byId = (id) => document.getElementById(id);
  let list = null;
  let editing = null;

  function make(tag, className, text) {
    const node = document.createElement(tag);
    if (className) node.className = className;
    if (text !== undefined) node.textContent = text; // never innerHTML
    return node;
  }
  async function run(control, work, done) {
    control.disabled = true;
    try {
      await work();
      showMessage(done, false);
      await load();
      return true;
    } catch (error) {
      showMessage(error.message, true);
      return false;
    } finally {
      control.disabled = false;
    }
  }
  function button(text, label, onClick) {
    const b = make('button', 'link-like', text);
    b.type = 'button';
    b.setAttribute('aria-label', label);
    b.addEventListener('click', () => onClick(b));
    return b;
  }

  function card(rule) {
    const li = make('li', `rule-card${rule.offered ? '' : ' off'}`);
    const head = make('div', 'rule-head');
    head.append(make('h3', 'rule-name', rule.name), make('span', `badge ${rule.offered ? 'active' : ''}`, rule.offered ? 'Offered' : 'Not offered'));
    const actions = make('div', 'row-actions');
    actions.append(
      button('Edit', `Edit ${rule.name}`, () => openForm(rule)),
      button(rule.offered ? 'Stop offering' : 'Offer it', `${rule.offered ? 'Stop offering' : 'Offer'} ${rule.name}`, (b) => run(b, () => Api.patch(`api/suggested-rules.php?id=${rule.id}`, { offered: !rule.offered }), `${rule.name} is ${rule.offered ? 'not offered any more. Users who added it keep it' : 'offered to users again'}.`)),
      button('Remove', `Remove ${rule.name}`, (b) => confirmThen(`Remove ${rule.name} from the suggestions for every user? Users who added it keep it.`, () => run(b, () => Api.delete(`api/suggested-rules.php?id=${rule.id}`), `${rule.name} was removed. Users who added it keep it.`))),
    );
    li.append(head, make('p', 'rule-sentence', ruleSentenceText(rule)), actions);
    return li;
  }

  async function load() {
    list = await Api.get('api/suggested-rules.php');
    byId('sug-empty').hidden = list.length > 0;
    byId('sug-list').replaceChildren(...list.map(card));
  }

  function preview() {
    byId('sug-grace-row').hidden = byId('sug-condition').value !== 'ZONE_EMPTY';
    byId('sug-preview').textContent = ruleSentenceText(read());
  }
  const read = () => ({
    name: byId('sug-name').value.trim(),
    condition_key: byId('sug-condition').value,
    action_key: byId('sug-action').value,
    grace_minutes: byId('sug-condition').value === 'ZONE_EMPTY' ? Number(byId('sug-grace').value) : 0,
    priority: Number(byId('sug-priority').value),
  });

  function openForm(rule) {
    editing = rule;
    byId('sug-form-title').textContent = rule ? `Edit ${rule.name}` : 'Add a suggestion';
    byId('sug-name').value = rule?.name ?? '';
    byId('sug-condition').value = rule?.condition_key ?? 'ZONE_EMPTY';
    byId('sug-action').value = rule?.action_key ?? 'LIGHTS_OFF';
    byId('sug-grace').value = rule?.grace_minutes ?? 15;
    byId('sug-priority').value = rule?.priority ?? 50;
    byId('sug-form').hidden = false;
    preview();
    byId('sug-condition').focus();
  }

  document.addEventListener('DOMContentLoaded', () => {
    const suggestable = Object.entries(ACTIONS).filter(([key]) => key !== 'TURN_OFF' && key !== 'TURN_ON'); // those name a user's device
    byId('sug-condition').replaceChildren(...Object.entries(CONDITIONS).map(([key, words]) => new Option(words, key)));
    byId('sug-action').replaceChildren(...suggestable.map(([key, words]) => new Option(words, key)));
    byId('sug-add').addEventListener('click', () => openForm(null));
    byId('sug-cancel').addEventListener('click', () => { byId('sug-form').hidden = true; byId('sug-add').focus(); });
    byId('sug-form').addEventListener('input', preview);
    byId('sug-form').addEventListener('submit', async (event) => {
      event.preventDefault();
      const rule = read();
      if (rule.name === '') return Fields.fail(byId('sug-name'), 'Enter a name for the rule.');
      const ok = await run(byId('sug-save'), () => (editing ? Api.patch(`api/suggested-rules.php?id=${editing.id}`, rule) : Api.post('api/suggested-rules.php', rule)), `${rule.name} was saved. Users who already added it keep theirs as it is.`);
      if (ok) {
        byId('sug-form').hidden = true;
        byId('suggested-title').focus();
      }
      return undefined;
    });
    // Loaded when the tab is first opened.
    new MutationObserver(() => {
      if (!byId('suggested').hidden && list === null) load().catch((error) => showMessage(error.message, true));
    }).observe(byId('suggested'), { attributes: true, attributeFilter: ['hidden'] });
    if (!byId('suggested').hidden) load().catch((error) => showMessage(error.message, true));
  });
})();
