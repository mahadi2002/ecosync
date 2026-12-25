'use strict';

// QR check-in (FR-13). The room's QR code opens checkin.html?token=...; no login.
const $ = (id) => document.getElementById(id);
const token = new URLSearchParams(window.location.search).get('token') ?? '';

function showMessage(text, isError) {
  $('message').textContent = text; // never innerHTML
  $('message').classList.toggle('error', isError);
  $('message').hidden = text === '';
}

// leave: ANY for the place's owner, OWN for a phone with its own check-in, else null: only the first button is left (SEC-02).
// caretaker: YES for a phone (or owner) that updates this place's rooms, ASK for one without the code, null where everybody may.
function showRoom(zone, leave, caretaker) {
  $('room-name').textContent = zone.name;
  $('room-floor').textContent = zone.floor_name ?? `Floor ${zone.floor}`;
  $('room-state').textContent = zone.occupied ? 'In use' : 'Empty';
  $('room-state').className = `badge ${zone.occupied ? 'active' : ''}`;
  $('room-bulb').classList.toggle('lit', Boolean(zone.occupied)); // the light fades on or off with the state
  // The person in the room knows better than the last record: a button is never off because of the state.
  $('check-in').disabled = false;
  $('check-out').disabled = false;
  $('check-in').textContent = caretaker ? 'The room is in use' : 'I am using this room';
  $('check-out').textContent = caretaker ? 'Everyone has left' : leave === 'ANY' ? 'The room is empty now' : 'I am leaving this room';
  $('check-out').hidden = !leave;
  $('checkin-buttons').hidden = caretaker === 'ASK';
  $('code-form').hidden = caretaker !== 'ASK';
  $('checkin-hint').textContent = caretaker === 'YES'
    ? 'Tap "Everyone has left" when you close the room: its lights, fans and ACs go off.'
    : 'EcoSync keeps the lights and AC on while the room is in use, and saves energy when it is empty.';
  $('room').hidden = false;
}

async function send(occupied) {
  const buttons = [$('check-in'), $('check-out')];
  buttons.forEach((b) => { b.disabled = true; });
  showMessage('', false);
  try {
    const { zone, leave, caretaker, switched_off: off } = await Api.post('api/occupancy.php', { token, occupied });
    showRoom(zone, leave, caretaker);
    if (!occupied && !leave) $('check-in').focus(); // the pressed button is gone
    const went = caretaker && !zone.occupied ? ` ${off === 0 ? 'Its lights, fans and ACs were already off.' : `${off} ${off === 1 ? 'device' : 'devices'} switched off.`}` : '';
    const left = zone.occupied ? 'Thank you. You are checked out. The room stays in use: somebody else, or its sensor or timetable, says so.' : 'Thank you. The room is marked as empty.';
    showMessage(occupied ? 'Thank you. The room is marked as in use.' : left + went, false);
  } catch (error) {
    showMessage(error.message, true);
    if (error.status === 403) load(); // the caretaker code changed since this page was opened
    if (error.status === 404) {
      $('room').hidden = true;
    } else {
      buttons.forEach((b) => { b.disabled = false; });
    }
  }
}

async function load() {
  if (token === '') {
    // Opened without a room code (SCRUM-105): nothing to look up, so say how to get one instead of an error.
    showMessage('Scan the QR code on the room door to check in.', false);
    $('loading').hidden = true;
    return;
  }
  try {
    const { zone, leave, caretaker } = await Api.get(`api/occupancy.php?token=${encodeURIComponent(token)}`);
    showRoom(zone, leave, caretaker);
  } catch (error) {
    showMessage(error.message, true);
  } finally {
    $('loading').hidden = true;
  }
}

$('code-form').addEventListener('submit', async (event) => {
  event.preventDefault();
  $('code-send').disabled = true;
  showMessage('', false);
  try {
    const { zone, leave, caretaker } = await Api.post('api/occupancy.php', { token, code: $('code').value.trim() });
    $('code').value = '';
    showRoom(zone, leave, caretaker);
    showMessage('This phone may now update the rooms of this place.', false);
    $('check-in').focus();
  } catch (error) {
    showMessage(error.message, true);
    $('code').select();
  } finally {
    $('code-send').disabled = false;
  }
});

$('check-in').addEventListener('click', () => send(true));
$('check-out').addEventListener('click', () => send(false));
load();
