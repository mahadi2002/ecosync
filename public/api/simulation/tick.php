<?php
declare(strict_types=1);

// POST: advance the simulated clock by (real seconds since the last tick) x speed,
// apply the scenario rows in that window and run the rules once (FR-12). Any User (CR-002).
// The dashboard calls this every second while the simulation is playing.
// That is UIU's day. For the places on the real clock (every other one, CR-007) it moves that clock to the current
// minute, and nothing of UIU's.
// Live mode (CR-001): moves the clock to the current real minute instead (bin/live-tick.php does the same from cron).
require __DIR__ . '/../../../src/bootstrap.php';

use App\Database;
use App\Http\Guard;
use App\Http\Response;
use App\Services\SpaceScope;
use App\Simulation\Clocks;

Guard::method('POST');
$user = Guard::requireUserAccount(Guard::requireLogin());
Guard::requireCsrf();

$pdo = Database::connection();
Response::ok(Clocks::tick($pdo, SpaceScope::of($user, $pdo)));
