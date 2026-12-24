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
function showRoom(zone, leave) {
  $('room-name').textContent = zone.name;
  $('room-floor').textContent = zone.floor_name ?? `Floor ${zone.floor}`;
  $('room-state').textContent = zone.occupied ? 'In use' : 'Empty';
  $('room-state').className = `badge ${zone.occupied ? 'active' : ''}`;
  $('room-bulb').classList.toggle('lit', Boolean(zone.occupied)); // the light fades on or off with the state
  // The person in the room knows better than the last record: a button is never off because of the state.
  $('check-in').disabled = false;
  $('check-out').disabled = false;
  $('check-out').textContent = leave === 'ANY' ? 'The room is empty now' : 'I am leaving this room';
  $('check-out').hidden = !leave;
  $('room').hidden = false;
}

async function send(occupied) {
  const buttons = [$('check-in'), $('check-out')];
  buttons.forEach((b) => { b.disabled = true; });
  showMessage('', false);
  try {
    const { zone, leave } = await Api.post('api/occupancy.php', { token, occupied });
    showRoom(zone, leave);
    if (!occupied && !leave) $('check-in').focus(); // the pressed button is gone
    const left = zone.occupied ? 'Thank you. You are checked out. The room stays in use: somebody else, or its sensor or timetable, says so.' : 'Thank you. The room is marked as empty.';
    showMessage(occupied ? 'Thank you. The room is marked as in use.' : left, false);
  } catch (error) {
    showMessage(error.message, true);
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
    const { zone, leave } = await Api.get(`api/occupancy.php?token=${encodeURIComponent(token)}`);
    showRoom(zone, leave);
  } catch (error) {
    showMessage(error.message, true);
  } finally {
    $('loading').hidden = true;
  }
}

$('check-in').addEventListener('click', () => send(true));
$('check-out').addEventListener('click', () => send(false));
load();
