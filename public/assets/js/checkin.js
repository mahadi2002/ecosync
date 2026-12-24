'use strict';

// QR check-in (FR-13). The room's QR code opens checkin.html?token=...; no login.
const $ = (id) => document.getElementById(id);
const token = new URLSearchParams(window.location.search).get('token') ?? '';

function showMessage(text, isError) {
  $('message').textContent = text; // never innerHTML
  $('message').classList.toggle('error', isError);
  $('message').hidden = text === '';
}

function showRoom(zone) {
  $('room-name').textContent = zone.name;
  $('room-floor').textContent = zone.floor_name ?? `Floor ${zone.floor}`;
  $('room-state').textContent = zone.occupied ? 'In use' : 'Empty';
  $('room-state').className = `badge ${zone.occupied ? 'active' : ''}`;
  $('room-bulb').classList.toggle('lit', Boolean(zone.occupied)); // the light fades on or off with the state
  // Both buttons stay usable: the person in the room knows better than the last record.
  $('check-in').disabled = false;
  $('check-out').disabled = false;
  $('room').hidden = false;
}

async function send(occupied) {
  const buttons = [$('check-in'), $('check-out')];
  buttons.forEach((b) => { b.disabled = true; });
  showMessage('', false);
  try {
    const { zone } = await Api.post('api/occupancy.php', { token, occupied });
    showRoom(zone);
    showMessage(occupied ? 'Thank you. The room is marked as in use.' : 'Thank you. The room is marked as empty.', false);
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
    const { zone } = await Api.get(`api/occupancy.php?token=${encodeURIComponent(token)}`);
    showRoom(zone);
  } catch (error) {
    showMessage(error.message, true);
  } finally {
    $('loading').hidden = true;
  }
}

$('check-in').addEventListener('click', () => send(true));
$('check-out').addEventListener('click', () => send(false));
load();
