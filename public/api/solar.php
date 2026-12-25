<?php
declare(strict_types=1);

// GET: rooftop solar now (SCRUM-124), for the dashboard's Solar panel and the Zones page settings.
// Every site with its solar size and battery, and where it has a size or inverter readings, the solar
// power now, how much of the load it covers and what is taken from the grid, each marked measured or
// estimated. Also saves the radiation of the simulated hours passed so far, for the reports. SA, AO.
require __DIR__ . '/../../src/bootstrap.php';

use App\Database;
use App\Http\Guard;
use App\Http\Response;
use App\Repositories\ClockRepository;
use App\Services\SolarService;
use App\Services\SpaceScope;

Guard::method('GET');
$user = Guard::requireUserAccount(Guard::requireLogin());

$now = new DateTimeImmutable();
$pdo = Database::connection();
$service = SolarService::create($pdo, (new ClockRepository($pdo))->forScope(SpaceScope::of($user, $pdo)));
try {
    SolarService::create($pdo)->recordRadiation($now);
    SolarService::recordRealRadiation($pdo, $now);
} catch (Throwable $e) {
    error_log('EcoSync: solar radiation not saved: ' . $e->getMessage()); // never blanks the panel
}
Response::ok($service->now($user, $now));
