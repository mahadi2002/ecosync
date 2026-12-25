<?php
declare(strict_types=1);

use App\Database;
use App\Devices\DeviceDrivers;
use App\Http\Guard;
use App\Http\Request;
use App\Http\Response;
use App\Repositories\DeviceStateRepository;
use App\Repositories\SettingsRepository;
use App\Services\DeviceToggleService;

// POST ?id=<device id>: end the manual override now, so the rules may act on the device again (UX-02). The Space's owner only.
require __DIR__ . '/../../../src/bootstrap.php';

Guard::method('POST');
$user = Guard::requireUserAccount(Guard::requireLogin());
Guard::requireCsrf();

$pdo = Database::connection();
$service = new DeviceToggleService(new DeviceStateRepository($pdo, DeviceDrivers::listener($pdo)), new SettingsRepository($pdo));
Response::ok($service->handBack($user, Request::queryId()));
