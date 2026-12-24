<?php
declare(strict_types=1);

// Sensor keys (CR-001, SCRUM-99): the owner of a place makes them for that place's devices and rooms.
// GET: the user's keys, without their secret. POST {"device_id": id} or {"zone_id": id} (or {"device": name},
// {"zone": name}): a new key, shown once. DELETE ?id=N: revoke a key; the sensor gets 401 from then on.
// Ownership is part of every query (SpaceScope): another User's device or key is "not found" here.
require __DIR__ . '/../../src/bootstrap.php';

use App\Database;
use App\Exceptions\ForbiddenException;
use App\Http\Guard;
use App\Http\Request;
use App\Http\Response;
use App\Repositories\SensorRepository;
use App\Repositories\ZoneRepository;
use App\Services\DemoAccountService;
use App\Services\SensorService;
use App\Services\SpaceScope;

Guard::method('GET', 'POST', 'DELETE');
$user = Guard::requireUserAccount(Guard::requireLogin());
if (DemoAccountService::isDemo($user)) { // it watches the UIU building without owning it
    throw new ForbiddenException('The demo account cannot connect sensors');
}
$pdo = Database::connection();
$zones = new ZoneRepository($pdo);
// With the rooms set aside: their keys still work, so the owner sees and revokes them here. No new key is made for them.
$service = new SensorService(new SensorRepository($pdo, SpaceScope::sites([...$zones->ownedSiteIds($user->id), ...$zones->setAsideSiteIds($user->id)])));
$method = Request::method();

if ($method === 'GET') {
    Response::ok($service->listKeys());
}

Guard::requireCsrf();

if ($method === 'POST') {
    Response::created($service->createKey(Request::json()));
}

$id = Request::queryId();
$service->revokeKey($id, new DateTimeImmutable());
Response::ok(['revoked' => true, 'id' => $id]);
