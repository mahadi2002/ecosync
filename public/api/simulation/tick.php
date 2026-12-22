<?php
declare(strict_types=1);

// POST: advance the simulated clock by (real seconds since the last tick) x speed,
// apply the scenario rows in that window and run the rules once (FR-12). Any User (CR-002).
// The dashboard calls this every second while the simulation is playing.
// Live mode (CR-001): moves the clock to the current real minute instead (bin/live-tick.php does the same from cron).
require __DIR__ . '/../../../src/bootstrap.php';

use App\Database;
use App\Http\Guard;
use App\Http\Response;
use App\Simulation\SimulationEngineFactory;

Guard::method('POST');
Guard::requireUserAccount(Guard::requireLogin());
Guard::requireCsrf();

Response::ok(SimulationEngineFactory::create(Database::connection())->tick());
