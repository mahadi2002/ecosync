<?php
declare(strict_types=1);

// QR check-in (FR-13). Public: a phone that scanned the room's QR code needs no login.
// GET  ?token=...                        -> the room's name, floor and occupied state, and what "leave" this browser has
// POST {token, occupied: true|false}     -> marks the room in use or empty, writes occupancy_log. Empty (SEC-02): the
//      place's owner, or a browser that ends its own check-in; anybody else 403.
// A wrong or unknown token is 404. POST needs the X-CSRF-Token from api/auth/me.php.
require __DIR__ . '/../../src/bootstrap.php';

use App\Database;
use App\Http\Guard;
use App\Http\Request;
use App\Http\Response;
use App\Http\Session;
use App\Repositories\OccupancyRepository;
use App\Services\OccupancyService;

Guard::method('GET', 'POST');

$service = new OccupancyService(new OccupancyRepository(Database::connection()));

if (Request::method() === 'GET') {
    Response::ok($service->lookup($_GET['token'] ?? null, Session::visitor(), Guard::currentUser()));
}

Guard::requireCsrf();
$body = Request::json();
Response::ok($service->checkIn($body['token'] ?? null, $body['occupied'] ?? null, Session::visitor(), Guard::currentUser()));
