<?php
declare(strict_types=1);

// GET: each place's energy flow for the simulated day so far (CR-003): solar first, then the battery,
// then the grid. Where the power comes from and goes to now, the day's totals, the money (grid bought
// at the normal and peak price, solar sold) and kWh per hour. For the dashboard's Energy flow card and
// the Reports page. SA, AO.
require __DIR__ . '/../../src/bootstrap.php';

use App\Database;
use App\Http\Guard;
use App\Http\Response;
use App\Services\EnergyFlowService;
use App\Services\SpaceScope;

Guard::method('GET');
$user = Guard::requireUserAccount(Guard::requireLogin());
$pdo = Database::connection();

Response::ok(EnergyFlowService::create($pdo)->today($user, SpaceScope::of($user, $pdo))); // CR-002: the user's own Spaces
