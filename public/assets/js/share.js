'use strict';

// share.html (CR-002): invite people to a place, see and change who is in, and accept an invitation.
const $ = (id) => document.getElementById(id);
const el = (tag, className, text) => {
  const node = document.createElement(tag);
  if (className) node.className = className;
  if (text !== undefined) node.textContent = text;
  return node;
};
const MAY = { false: 'Look only', true: 'Look and switch devices' };
let link = '';
let waiting = null; // the code of the invitation on the screen

function say(text, isError = false) {
  const box = $('message');
  box.textContent = text;
  box.classList.toggle('error', isError);
  box.hidden = text === '';
}

// One request at a time for a button; a refusal shows the server's sentence.
async function run(button, work) {
  button.disabled = true;
  try {
    await work();
  } catch (error) {
    say(error.message, true);
    $('message').scrollIntoView({ block: 'nearest' });
  } finally {
    button.disabled = false;
  }
}

function button(text, label, work, className = 'secondary') {
  const node = el('button', className, text);
  node.type = 'button';
  node.setAttribute('aria-label', label);
  node.addEventListener('click', () => run(node, work));
  return node;
}

function select(id, options, value) {
  const node = el('select');
  if (id) node.id = id;
  options.forEach(([v, text]) => node.append(new Option(text, v, false, v === value)));
  return node;
}

const day = (text) => new Date(text.replace(' ', 'T')).toLocaleDateString('en-GB', { day: 'numeric', month: 'long' });

function memberRow(place, member) {
  const row = el('li');
  const who = el('span', 'share-who', member.name);
  who.append(el('span', 'muted', `Joined ${day(member.joined_at)}`));
  const may = select('', Object.entries(MAY), String(member.can_switch));
  may.setAttribute('aria-label', `What ${member.name} may do`);
  may.addEventListener('change', () => run(may, async () => {
    try {
      await Api.put(`api/sharing.php?site_id=${place.id}&user_id=${member.user_id}`, { can_switch: may.value === 'true' });
      member.can_switch = may.value === 'true';
      const closes = may.value === 'false' && place.invites.some((i) => i.can_switch);
      if (closes) await load();
      say(`${member.name}: ${MAY[may.value].toLowerCase()}.${closes ? ' Open invitations to switch devices no longer work.' : ''}`);
    } catch (error) {
      may.value = String(member.can_switch);
      throw error;
    }
  }));
  row.append(who, may, button('Remove', `Remove ${member.name} from ${place.name}`, async () => {
    if (!window.confirm(`Remove ${member.name} from ${place.name}? They stop seeing it at once.${place.invites.length ? ' The open invitations to this place stop working too.' : ''}`)) return;
    await Api.delete(`api/sharing.php?site_id=${place.id}&user_id=${member.user_id}`);
    await load();
    say(`${member.name} no longer sees ${place.name}.`);
  }));
  return row;
}

function inviteRow(place, invite) {
  const row = el('li');
  const who = el('span', 'share-who', `Open invitation: ${MAY[invite.can_switch].toLowerCase()}`);
  who.append(el('span', 'muted', `For ${invite.uses_left} more ${invite.uses_left === 1 ? 'person' : 'people'}, until ${day(invite.expires_at)}`));
  row.append(who, button('Withdraw', `Withdraw an open invitation to ${place.name}`, async () => {
    await Api.delete(`api/sharing.php?site_id=${place.id}&invite_id=${invite.id}`);
    await load();
    say('The invitation no longer works. People who already joined stay.');
  }));
  return row;
}

function placePanel(place) {
  const panel = el('section', 'panel share-card');
  const title = el('h2', '', place.name);
  title.id = `place-${place.id}`;
  panel.setAttribute('aria-labelledby', title.id);
  panel.append(title);
  const list = el('ul', 'share-list');
  list.append(...place.members.map((m) => memberRow(place, m)), ...place.invites.map((i) => inviteRow(place, i)));
  panel.append(list.childElementCount ? list : el('p', 'muted', 'Only you see this place.'));

  const form = el('form', 'invite-form');
  const field = (name, label, options, value) => {
    const box = el('div');
    const input = select(`${name}-${place.id}`, options, value);
    const text = el('label', '', label);
    text.htmlFor = input.id;
    box.append(text, input);
    form.append(box);
    return input;
  };
  const may = field('may', 'They may', Object.entries(MAY), 'false');
  const uses = field('uses', 'For', [['1', '1 person'], ['5', 'up to 5 people'], ['50', 'up to 50 people']], '1');
  const send = el('button', '', 'Make an invitation');
  form.append(send);
  form.addEventListener('submit', (event) => {
    event.preventDefault();
    run(send, async () => {
      const made = await Api.post('api/sharing.php', { action: 'invite', site_id: place.id, can_switch: may.value === 'true', uses: Number(uses.value) });
      say('');
      link = `${new URL('share.html', window.location.href).href}#code=${made.code}`;
      $('made-line').textContent = `${place.name}: ${MAY[may.value].toLowerCase()}, for ${uses.selectedOptions[0].text}. It works for ${made.days} days.`;
      $('made-code').textContent = made.code;
      $('made-qr').replaceChildren(drawQr(link, `QR code of the invitation to ${place.name}`));
      $('made').hidden = false;
      await load();
      $('made').focus({ preventScroll: true });
      $('made').scrollIntoView({ block: 'center' });
    });
  });
  panel.append(form);
  return panel;
}

// The pages show one place at a time: one's own, or a shared one.
async function open(siteId) {
  await Api.post('api/sharing.php', { action: 'view', site_id: siteId });
  window.location.assign('dashboard.html');
}

function sharedRow(place, shownId, userId) {
  const row = el('li');
  const who = el('span', 'share-who', place.name);
  who.append(el('span', 'muted', `From ${place.owner}. ${MAY[place.can_switch]}.`));
  row.append(who);
  if (place.site_id === shownId) row.append(el('span', 'badge active', 'Shown now'));
  else row.append(button('Open', `Open ${place.name}`, () => open(place.site_id), ''));
  row.append(button('Leave', `Leave ${place.name}`, async () => {
    if (!window.confirm(`Leave ${place.name}? You need a new invitation to come back.`)) return;
    await Api.delete(`api/sharing.php?site_id=${place.site_id}&user_id=${userId}`);
    window.location.reload();
  }));
  return row;
}

let user = null;
async function load() {
  const [{ places, shared }, { shared_place: shown }] = await Promise.all([Api.get('api/sharing.php'), Api.session()]);
  $('places').replaceChildren(...(places.length ? places.map(placePanel) : []));
  $('shared').hidden = shared.length === 0;
  $('shared-list').replaceChildren(...shared.map((p) => sharedRow(p, shown?.site_id, user.id)));
  if (shown && places.length) {
    const row = el('li');
    const who = el('span', 'share-who', 'My own places');
    who.append(el('span', 'muted', places.map((p) => p.name).join(', ')));
    row.append(who, button('Open', 'Open my own places', () => open(null), ''));
    $('shared-list').prepend(row);
  }
}

async function look(code) {
  const invite = await Api.post('api/sharing.php', { action: 'look', code });
  if (invite.own) {
    say(`This is your own invitation to ${invite.place}. Give it to somebody else.`);
    return;
  }
  say('');
  waiting = code;
  $('joining-title').textContent = `${invite.owner} invites you to ${invite.place}`;
  $('joining-line').textContent = invite.can_switch ? 'You will see its rooms, devices, energy and costs, and you can switch its devices.' : 'You will see its rooms, devices, energy and costs. You cannot switch anything.';
  $('joining-line').textContent += ` ${invite.owner} sees your name, not your own places.`;
  $('joining').hidden = false;
  $('join-yes').focus();
}

$('code-form').addEventListener('submit', (event) => {
  event.preventDefault();
  run(event.submitter ?? $('code'), () => look($('code').value));
});
$('join-yes').addEventListener('click', () => run($('join-yes'), async () => {
  await Api.post('api/sharing.php', { action: 'join', code: waiting });
  window.location.assign('dashboard.html');
}));
$('join-no').addEventListener('click', () => { $('joining').hidden = true; waiting = null; });
$('made-copy').addEventListener('click', () => run($('made-copy'), async () => {
  try {
    await navigator.clipboard.writeText(link);
  } catch {
    throw new Error(`Copy it by hand: ${link}`);
  }
  $('made-copy').textContent = 'Copied';
  setTimeout(() => { $('made-copy').textContent = 'Copy the link'; }, 2000);
}));
$('made-send').hidden = typeof navigator.share !== 'function';
$('made-send').addEventListener('click', () => {
  navigator.share({ title: 'EcoSync', text: 'You are invited to my place on EcoSync:', url: link }).catch(() => { /* closed without choosing */ });
});
$('logout').addEventListener('click', async () => {
  try {
    await Api.post('api/auth/logout.php');
    window.location.assign('login.html');
  } catch (error) {
    say(error.message, true);
  }
});
$('refresh').addEventListener('click', () => load().catch((error) => say(error.message, true)));

async function start() {
  user = await Api.me();
  $('who').textContent = user.full_name;
  $('role').textContent = 'User';
  await load();
  const code = /^#code=([\w-]+)$/.exec(window.location.hash);
  try { localStorage.removeItem('ecosync-invite'); } catch { /* storage blocked */ }
  if (code) {
    window.history.replaceState(null, '', window.location.pathname); // the code does not stay in the address
    await look(code[1]);
  }
}
start().catch((error) => say(error.message, true));
