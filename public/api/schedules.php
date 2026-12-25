<?php
declare(strict_types=1);

// Device schedules (SCRUM-121).
//   GET                       every schedule, with dawn and dusk on the simulated day
//   GET    ?site_id=N         one site's schedules
//   GET    ?device_id=N       one device's schedule (an empty list if it has none)
//   PUT    ?device_id=N       create or replace that device's schedule:
//                             {"days": ["MON", ...], "on_at": "18:00" | "DUSK" | "DAWN", "off_at": ..., "enabled": true,
//                              "more": [{"days": ["FRI"], "on_at": ..., "off_at": ...}]}   up to 4 further times, optional
//   DELETE ?id=N              delete a schedule
// Writes: the Super Admin and the user who created the device's site; never the demo account.
require __DIR__ . '/../../src/bootstrap.php';

use App\Exceptions\ForbiddenException;
use App\Http\Guard;
use App\Http\Request;
use App\Http\Response;
use App\Services\DemoAccountService;
use App\Services\ScheduleService;

Guard::method('GET', 'PUT', 'DELETE');
$user = Guard::requireUserAccount(Guard::requireLogin());
$service = new ScheduleService();
$method = Request::method();

if ($method === 'GET') {
    $siteId = isset($_GET['site_id']) && $_GET['site_id'] !== '' ? Request::queryId('site_id') : null;
    $deviceId = isset($_GET['device_id']) && $_GET['device_id'] !== '' ? Request::queryId('device_id') : null;
    Response::ok($service->list($user, $siteId, $deviceId));
}

Guard::requireCsrf();
if (DemoAccountService::isDemo($user)) {
    throw new ForbiddenException('The demo account cannot change schedules');
}

if ($method === 'PUT') {
    Response::ok($service->save(Request::queryId('device_id'), Request::json(), $user));
}

$id = Request::queryId();
$service->delete($id, $user);
Response::ok(['deleted' => true, 'id' => $id]);
