<?php
declare(strict_types=1);

// After-hours alerts that can be answered (SCRUM-122). For Users, each for their own Spaces, like the alerts.
//   GET                 the unanswered after-hours alerts, newest first, for the banner
//   GET  ?site_id=N     the site's working hours (its own or the defaults) and its devices' auto-off marks
//   POST {alert_id, action: "TURN_OFF" | "KEEP_ON", until: "21:00" | "TOMORROW"}   answer an alert
//   POST {floor_id | zone_id, action, until, up_to}   the same answer for every waiting device of a floor or a room;
//                       up_to: the newest alert id on the screen. Answers {turned_off, kept_on, keep_until, left_on: [{device, room, reason}]}
//   PUT  ?site_id=N     {work_start, work_end, more: [{days, work_start, work_end}], work_days: ["MON", ...], grace_minutes}   the site's own hours
//   PUT  ?device_id=N   {auto_off: true | false}   may this device be switched off when nobody answers
// Answers and settings: the owner of the Space only. Writes need the CSRF token; never the demo account.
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
use App\Repositories\ClockRepository;
use App\Repositories\SiteRepository;
use App\Services\AfterHoursService;
use App\Services\AlertService;
use App\Services\DemoAccountService;
use App\Services\DeviceToggleService;
use App\Services\SpaceScope;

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
    new ClockRepository($pdo),
    new SiteRepository($pdo),
);
$method = Request::method();

if ($method === 'GET') {
    if (isset($_GET['site_id']) && $_GET['site_id'] !== '') {
        Response::ok($service->siteSettings(Request::queryId('site_id'), $user));
    }
    // Somebody else's place is on the screen: the questions about the User's own devices wait for their own pages.
    Response::ok(SpaceScope::of($user, $pdo)->shared() === null ? $service->pending($user) : []);
}

Guard::requireCsrf();
if (DemoAccountService::isDemo($user)) {
    throw new ForbiddenException('The demo account cannot answer alerts or change working hours');
}

if ($method === 'POST') {
    $body = Request::json();
    $id = static function (string $key) use ($body): ?int {
        $value = $body[$key] ?? null;
        if ($value !== null && (!is_int($value) || $value < 1)) {
            throw new ValidationException("$key must be a positive number");
        }
        return $value;
    };
    if (isset($body['floor_id']) || isset($body['zone_id'])) {
        $where = array_filter(['floor_id' => $id('floor_id'), 'zone_id' => $id('zone_id')], static fn (?int $v): bool => $v !== null);
        session_write_close(); // a whole floor takes seconds, and the person's other requests must not wait for it
        Response::ok($service->answerTogether($where, $body['action'] ?? null, $body['until'] ?? null, $id('up_to'), $user));
    }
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
