<?php
declare(strict_types=1);

// The power-cut drill (load-shedding).
//   GET                                     each of the user's places: what stays on, what goes off, how long the battery lasts
//   POST  {site_id, action: start | end}    the grid of the place goes down, or comes back
//   PATCH {device_id, in_power_cut}         KEEP, SHED or null (the default of its category)
// POST and PATCH: the owner of the place only (404 for anybody else), CSRF.
require __DIR__ . '/../../src/bootstrap.php';

use App\Database;
use App\Exceptions\ValidationException;
use App\Http\Guard;
use App\Http\Request;
use App\Http\Response;
use App\Services\PowerCutService;
use App\Services\SpaceScope;

Guard::method('GET', 'POST', 'PATCH');
$user = Guard::requireUserAccount(Guard::requireLogin());
$pdo = Database::connection();
$service = PowerCutService::create($pdo);

if (Request::method() === 'GET') {
    Response::ok(['places' => $service->plans(SpaceScope::of($user, $pdo), $user)]);
}
Guard::requireCsrf();
$body = Request::json();
if (Request::method() === 'PATCH') {
    Response::ok($service->choose($user, $body['device_id'] ?? null, $body['in_power_cut'] ?? null));
}
Response::ok(match ($body['action'] ?? null) {
    'start' => $service->start($user, $body['site_id'] ?? null),
    'end' => $service->end($user, $body['site_id'] ?? null),
    default => throw new ValidationException('action must be start or end'),
});
