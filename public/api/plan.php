<?php
declare(strict_types=1);

require __DIR__ . '/../../src/bootstrap.php';

use App\Http\Guard;
use App\Http\Request;
use App\Http\Response;
use App\Services\PlacePlanService;

// CR-005, a place's plan (place.html). Only the owner's own places; the demo account and account managers get 403.
// GET: the places with their level (ROOM, HOME, FLOOR, BUILDING), floors, rooms and what is set aside.
// PUT {site_id, level, keep_room_id?, keep_floor_id?}: change the level; rooms outside it are set aside, not deleted.
// PATCH {site_id, auto_rules}: let the energy rules run in the place, or stop them there.
// PATCH {site_id, caretaker_code}: a 6-digit code, so only caretakers update the rooms by QR code; null: everybody again.
// POST {site_id | name, floors: [{label, rooms, first_number, kind}], shared?}: add floors of equipped rooms.
Guard::method('GET', 'POST', 'PUT', 'PATCH');
$user = Guard::requireUserAccount(Guard::requireLogin());
$service = new PlacePlanService();

if (Request::method() === 'GET') {
    Response::ok($service->overview($user));
}

Guard::requireCsrf();

if (Request::method() === 'PUT') {
    Response::ok($service->change(Request::json(), $user));
}

if (Request::method() === 'PATCH') {
    $body = Request::json();
    Response::ok(array_key_exists('caretaker_code', $body) ? $service->setCaretakerCode($body, $user) : $service->setAutoRules($body, $user));
}

Response::created($service->build(Request::json(), $user));
