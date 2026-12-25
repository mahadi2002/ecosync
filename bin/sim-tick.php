<?php
declare(strict_types=1);

// Simulation mode on shared hosting (SCRUM-138, docs/deploy-cpanel.md step 7): keeps the scenario
// day playing when no dashboard is open. Run it from cron every minute:
//   * * * * * php /home/<you>/ecosync-app/bin/sim-tick.php > /dev/null 2>> /home/<you>/ecosync-app/sim-tick-errors.log
// (only errors are kept; run it by hand to see the one-line summary it prints)
// While the Super Admin has pressed Play, it moves the clock by the real time since the last tick
// (at most two minutes) and runs the schedules, comfort and the rules once, as a dashboard tick does.
// Paused or day over: nothing changes. Open dashboards keep ticking too; time is counted once.
// Does nothing in live mode (that is bin/live-tick.php).
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/../src/bootstrap.php';

use App\AppMode;
use App\Database;
use App\Services\ReadingsCleanup;
use App\Services\ServerCheck;
use App\Simulation\SimulationEngine;
use App\Simulation\SimulationEngineFactory;

if (AppMode::isLive()) {
    fwrite(STDERR, "APP_MODE is live: use bin/live-tick.php instead.\n");
    exit(0);
}

// REPO-12: every ten minutes, look for problems and mail the managers. It must never stop the clock.
$check = static function (bool $ticked): void {
    try {
        ServerCheck::ofThisServer()->run(new DateTimeImmutable(), $ticked);
    } catch (Throwable $e) {
        fwrite(STDERR, date('c') . ' server check failed: ' . $e->getMessage() . "\n");
    }
};

// A slow tick may last longer than the minute until the next cron run: that run ends here instead of overlapping.
$self = fopen(__FILE__, 'r');
if ($self !== false && !flock($self, LOCK_EX | LOCK_NB)) {
    echo date('c'), " the tick before this one is still running\n";
    $check(false);
    exit(0);
}

try {
    $state = SimulationEngineFactory::create(Database::connection())
        ->tick(SimulationEngine::MAX_REAL_SECONDS_PER_CRON_TICK);
} catch (Throwable $e) {
    fwrite(STDERR, date('c') . ' simulation tick failed: ' . $e->getMessage() . "\n");
    $check(false);
    exit(1);
}
// J3-3: old readings of real meters; the simulated day stays. Never fails the tick.
try {
    (new ReadingsCleanup(Database::connection()))->afterTick(new DateTimeImmutable());
} catch (Throwable $e) {
    fwrite(STDERR, date('c') . ' old readings not removed: ' . $e->getMessage() . "\n");
}
$check(true);

printf(
    "%s clock %s, %s, %d scenario events, %d rule decisions\n",
    date('c'),
    $state['sim_time'],
    $state['running'] ? 'running' : ($state['day_over'] ? 'day over' : 'paused'),
    count($state['events']),
    count($state['rule_decisions'])
);
