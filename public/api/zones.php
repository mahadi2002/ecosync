<?php
declare(strict_types=1);

require __DIR__ . '/../../src/bootstrap.php';

use App\Exceptions\ForbiddenException;
use App\Exceptions\ValidationException;
use App\Http\Guard;
use App\Http\Request;
use App\Http\Response;
use App\Services\DemoAccountService;
use App\Services\ZoneService;

// SCRUM-110: POST and PUT also take unit_id (then floor is optional). Only the owner of the place manages its
// rooms (CR-002, ZoneService).
// PATCH ?id=N {"action": "new_qr"} gives the room a new QR code; the old one stops working (SEC-02, owner only).
Guard::method('GET', 'POST', 'PUT', 'PATCH', 'DELETE');
$user = Guard::requireUserAccount(Guard::requireLogin());

$service = new ZoneService();
$method = Request::method();

if ($method === 'GET') {
    Response::ok($service->list($user)); // SCRUM-129: with can_manage for the device form
}

Guard::requireCsrf();

// CR-001: the public demo account watches and switches; it cannot add or change the floor.
if (DemoAccountService::isDemo($user)) {
    throw new ForbiddenException('The demo account cannot add or change zones and devices');
}

if ($method === 'POST') {
    $input = Request::json();
    $zone = $service->create($input, $user);
    Response::created($zone);
}

$id = Request::queryId();

if ($method === 'PUT') {
    $input = Request::json();
    $zone = $service->update($id, $input, $user);
    Response::ok($zone);
}

if ($method === 'PATCH') {
    if ((Request::json()['action'] ?? null) !== 'new_qr') {
        throw new ValidationException('Unknown action');
    }
    Response::ok($service->newQrCode($id, $user));
}

if ($method === 'DELETE') {
    $service->delete($id, $user);
    Response::ok(['deleted' => true, 'id' => $id]);
}
