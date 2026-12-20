<?php
declare(strict_types=1);

// After-hours alerts that can be answered (SCRUM-122). Super Admin and Admin only, like the alerts.
//   GET                 the unanswered after-hours alerts, newest first, for the banner
//   GET  ?site_id=N     the site's working hours (its own or the defaults) and its devices' auto-off marks
//   POST {alert_id, action: "TURN_OFF" | "KEEP_ON", until: "21:00" | "TOMORROW"}   answer an alert
//   PUT  ?site_id=N     {work_start, work_end, work_days: ["MON", ...], grace_minutes}   the site's own hours
//   PUT  ?device_id=N   {auto_off: true | false}   may this device be switched off when nobody answers
// Settings: the site's creator and the Super Admin. Writes need the CSRF token; never the demo account.
require __DIR__ . '/../../src/bootstrap.php';

use App\Database;
use App\Devices\DeviceDrivers;
use App\Exceptions\ForbiddenException;
use App\Exceptions\ValidationException;
use App\Http\Guard;
use App\Http\Request;
use App\Http\Response;
use App\Repositories\AfterHoursRepository;
use App\Repositories\DeviceStateRepository;
use App\Repositories\SettingsRepository;
use App\Repositories\SimulationRepository;
use App\Repositories\SiteRepository;
use App\Services\AfterHoursService;
use App\Services\AlertService;
use App\Services\DemoAccountService;
use App\Services\DeviceToggleService;

Guard::method('GET', 'POST', 'PUT');
$user = Guard::requireLogin();
AlertService::assertMayAccess($user);

$pdo = Database::connection();
$states = new DeviceStateRepository($pdo, DeviceDrivers::listener($pdo));
$settings = new SettingsRepository($pdo);
$service = new AfterHoursService(
    new AfterHoursRepository($pdo),
    $settings,
    $states,
    new DeviceToggleService($states, $settings),
    new SimulationRepository($pdo),
    new SiteRepository($pdo),
);
$method = Request::method();

if ($method === 'GET') {
    if (isset($_GET['site_id']) && $_GET['site_id'] !== '') {
        Response::ok($service->siteSettings(Request::queryId('site_id'), $user));
    }
    Response::ok($service->pending($user));
}

Guard::requireCsrf();
if (DemoAccountService::isDemo($user)) {
    throw new ForbiddenException('The demo account cannot answer alerts or change working hours');
}

if ($method === 'POST') {
    $body = Request::json();
    $alertId = filter_var($body['alert_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($alertId === false) {
        throw new ValidationException('alert_id must be a positive number');
    }
    Response::ok($service->answer($alertId, $body['action'] ?? null, $body['until'] ?? null, $user));
}

if (isset($_GET['site_id'])) {
    Response::ok($service->saveSiteHours(Request::queryId('site_id'), Request::json(), $user));
}
$deviceId = Request::queryId('device_id');
$autoOff = Request::json()['auto_off'] ?? null;
$service->setAutoOff($deviceId, $autoOff, $user);
Response::ok(['device_id' => $deviceId, 'auto_off' => $autoOff]);
