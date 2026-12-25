<?php
declare(strict_types=1);

// GET: KPI cards, advisory banner, API status and zones with their devices (FR-07, FR-08). SA, AO.
// SCRUM-129: each zone and device says whether this user may switch it (can_manage).
require __DIR__ . '/../../src/bootstrap.php';

use App\Database;
use App\Http\Guard;
use App\Http\Response;
use App\Repositories\ClimateRepository;
use App\Repositories\DashboardRepository;
use App\Repositories\SettingsRepository;
use App\Services\DashboardService;
use App\Services\ExternalDataServiceFactory;
use App\Services\SpaceScope;
use App\Simulation\SimulationEngineFactory;

Guard::method('GET');
$user = Guard::requireUserAccount(Guard::requireLogin()); // CR-002: account managers have no dashboard

$pdo = Database::connection();
$now = new DateTimeImmutable();

// Weather, carbon and outdoor air, if the cache is older than 5 minutes (FR-09).
ExternalDataServiceFactory::refreshForPage($pdo, $now);

$dashboard = new DashboardRepository($pdo, SpaceScope::of($user, $pdo));
$service = new DashboardService(
    $dashboard, // CR-002: only the user's own Spaces
    new SettingsRepository($pdo),
    SimulationEngineFactory::levels($pdo, $dashboard->clock()), // the scenario's carbon and sun are UIU's day only (CR-007)
    new ClimateRepository($pdo), // SCRUM-123: room temperature, CO2 and PM2.5 on each zone
);
Response::ok($service->build($now, $user)); // SCRUM-129: can_manage per room and device
