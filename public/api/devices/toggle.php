<?php
declare(strict_types=1);

// POST ?id= {state: "ON" | "OFF"}: manual switch with a 1-hour override (FR-06). SA, AO.
// 403 when an Admin/Operator tries to switch off a safety-critical device.
require __DIR__ . '/../../../src/bootstrap.php';

use App\Database;
use App\Devices\DeviceDrivers;
use App\Http\Guard;
use App\Http\Request;
use App\Http\Response;
use App\Repositories\DeviceStateRepository;
use App\Repositories\SettingsRepository;
use App\Services\DeviceToggleService;

Guard::method('POST');
$user = Guard::requireUserAccount(Guard::requireLogin());
Guard::requireCsrf();

$pdo = Database::connection();
$service = new DeviceToggleService(new DeviceStateRepository($pdo, DeviceDrivers::listener($pdo)), new SettingsRepository($pdo));
Response::ok($service->toggle($user, Request::queryId(), Request::json()['state'] ?? null));
