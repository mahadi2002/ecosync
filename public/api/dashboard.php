<?php
declare(strict_types=1);

// GET: KPI cards, advisory banner, API status and zones with their devices (FR-07, FR-08). SA, AO.
require __DIR__ . '/../../src/bootstrap.php';

use App\Database;
use App\Http\Guard;
use App\Http\Response;
use App\Repositories\DashboardRepository;
use App\Repositories\SettingsRepository;
use App\Services\DashboardService;

Guard::method('GET');
Guard::requireLogin();

$pdo = Database::connection();
$service = new DashboardService(new DashboardRepository($pdo), new SettingsRepository($pdo));
Response::ok($service->build(new DateTimeImmutable()));
