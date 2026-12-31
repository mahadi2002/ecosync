<?php
declare(strict_types=1);

// "Ready by" requests for EV chargers.
//   GET                                  the user's chargers, each with its latest request and how far it is
//   POST   {device_id, kwh, ready_by}    so many kWh in the car by "HH:MM"; replaces an active request
//   DELETE ?id=<charger id>              ends the request; the rules go on alone
// POST and DELETE: the owner of the place only (404 for anybody else), CSRF. All three answer with the list.
require __DIR__ . '/../../src/bootstrap.php';

use App\Database;
use App\Http\Guard;
use App\Http\Request;
use App\Http\Response;
use App\Services\ChargeJobService;
use App\Services\SpaceScope;

Guard::method('GET', 'POST', 'DELETE');
$user = Guard::requireUserAccount(Guard::requireLogin());
$pdo = Database::connection();
$service = ChargeJobService::create($pdo);

if (Request::method() === 'POST') {
    Guard::requireCsrf();
    $body = Request::json();
    $service->set($user, $body['device_id'] ?? null, $body['kwh'] ?? null, $body['ready_by'] ?? null);
} elseif (Request::method() === 'DELETE') {
    Guard::requireCsrf();
    $service->cancel($user, Request::queryId());
}
Response::ok(['chargers' => $service->list($user, SpaceScope::of($user, $pdo))]);
