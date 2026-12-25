<?php
declare(strict_types=1);

// QR check-in (FR-13). Public: a phone that scanned the room's QR code needs no login.
// GET  ?token=...                        -> the room's name, floor and occupied state, and what "leave" this browser has
// POST {token, occupied: true|false}     -> marks the room in use or empty, writes occupancy_log. Empty (SEC-02): the
//      place's owner, or a browser that ends its own check-in; anybody else 403.
// POST {token, code}                     -> where only caretakers update the rooms: the right code lets this phone in (a cookie)
// A wrong or unknown token is 404. POST needs the X-CSRF-Token from api/auth/me.php.
require __DIR__ . '/../../src/bootstrap.php';

use App\Database;
use App\Http\Guard;
use App\Http\Request;
use App\Http\Response;
use App\Http\Session;
use App\Devices\DeviceDrivers;
use App\Repositories\DeviceStateRepository;
use App\Repositories\LoginAttemptRepository;
use App\Repositories\OccupancyRepository;
use App\Repositories\SettingsRepository;
use App\Services\AppKey;
use App\Services\CaretakerPass;
use App\Services\DeviceToggleService;
use App\Services\LoginThrottle;
use App\Services\OccupancyService;

Guard::method('GET', 'POST');

$pdo = Database::connection();
$service = new OccupancyService(
    new OccupancyRepository($pdo),
    null,
    new CaretakerPass(AppKey::create()),
    new DeviceToggleService(new DeviceStateRepository($pdo, DeviceDrivers::listener($pdo)), new SettingsRepository($pdo)),
);

if (Request::method() === 'GET') {
    Response::ok($service->lookup($_GET['token'] ?? null, Session::visitor(), Guard::currentUser(), $_COOKIE));
}

Guard::requireCsrf();
$body = Request::json();
if (array_key_exists('code', $body)) {
    // REMOTE_ADDR only: a client can write anything into X-Forwarded-For.
    $pass = $service->enterCode($body['token'] ?? null, $body['code'], new LoginThrottle(new LoginAttemptRepository($pdo)), $_SERVER['REMOTE_ADDR']);
    setcookie($pass['name'], $pass['value'], [
        'expires' => time() + CaretakerPass::SECONDS,
        'path' => '/',
        'secure' => ($_SERVER['HTTPS'] ?? 'off') !== 'off',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    Response::ok($service->lookup($body['token'], Session::visitor(), Guard::currentUser(), [$pass['name'] => $pass['value']]));
}
Response::ok($service->checkIn($body['token'] ?? null, $body['occupied'] ?? null, Session::visitor(), Guard::currentUser(), $_COOKIE));
