<?php
declare(strict_types=1);

// Comfort thresholds per zone (SCRUM-123).
//   GET               every zone with its hot and cold thresholds (its own or the defaults), whether
//                     comfort is on, its latest temperature, CO2 and PM2.5, and can_manage
//   PUT ?zone_id=N    {hot_c, cold_c, enabled}: the zone's own thresholds
// PUT: the Super Admin and the user who created the zone's site; CSRF; never the demo account.
require __DIR__ . '/../../src/bootstrap.php';

use App\Database;
use App\Exceptions\ForbiddenException;
use App\Http\Guard;
use App\Http\Request;
use App\Http\Response;
use App\Repositories\ClimateRepository;
use App\Repositories\ComfortRepository;
use App\Repositories\DashboardRepository;
use App\Repositories\SettingsRepository;
use App\Services\ComfortService;
use App\Services\DemoAccountService;
use App\Services\SpaceScope;

Guard::method('GET', 'PUT');
$user = Guard::requireUserAccount(Guard::requireLogin());
$pdo = Database::connection();
$service = new ComfortService(
    new ComfortRepository($pdo),
    new ClimateRepository($pdo),
    new SettingsRepository($pdo),
    new DashboardRepository($pdo),
);

if (Request::method() === 'GET') {
    Response::ok($service->list($user, SpaceScope::of($user, $pdo)));
}

Guard::requireCsrf();
if (DemoAccountService::isDemo($user)) {
    throw new ForbiddenException('The demo account cannot change comfort settings');
}
Response::ok($service->save(Request::queryId('zone_id'), Request::json(), $user));
