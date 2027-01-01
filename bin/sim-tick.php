<?php
declare(strict_types=1);

// Simulation mode on shared hosting (SCRUM-138, docs/deploy-cpanel.md step 7): keeps the scenario
// day playing when no dashboard is open. Run it from cron every minute:
//   * * * * * php /home/<you>/ecosync-app/bin/sim-tick.php > /dev/null 2>> /home/<you>/ecosync-app/sim-tick-errors.log
// (only errors are kept; run it by hand to see the one-line summary it prints)
// While the UIU account has pressed Play, it moves the clock by the real time since the last tick
// (at most two minutes) and runs the schedules, comfort and the rules once, as a dashboard tick does.
// Paused or day over: UIU's day waits. Every other place follows the real time, so its clock moves in any case.
// Open dashboards keep ticking too; time is counted once.
// Does nothing in live mode (that is bin/live-tick.php).
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/../src/bootstrap.php';

use App\AppMode;
use App\Database;
use App\Services\BudgetAlerts;
use App\Services\ReadingsCleanup;
use App\Services\ServerCheck;
use App\Services\SolarService;
use App\Simulation\PlaceClock;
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

// Two clocks (CR-007): UIU's simulated day, then the real time of every other place. If one fails the other still ticks.
try {
    $pdo = Database::connection();
} catch (Throwable $e) {
    fwrite(STDERR, date('c') . ' the database cannot be reached: ' . $e->getMessage() . "\n");
    $check(false); // this mail is the only fast sign that the whole site is down
    exit(1);
}
$states = [];
foreach (['simulation' => PlaceClock::uiu(false), 'real clock' => PlaceClock::real()] as $name => $clock) {
    try {
        $states[$name] = SimulationEngineFactory::create($pdo, false, $clock)->tick(SimulationEngine::MAX_REAL_SECONDS_PER_CRON_TICK);
    } catch (Throwable $e) {
        fwrite(STDERR, date('c') . " $name tick failed: " . $e->getMessage() . "\n");
    }
}
// J3-3: old minutes of the places on the real clock and of real meters; the simulated day stays. Never fails the tick.
try {
    (new ReadingsCleanup($pdo))->afterTick(new DateTimeImmutable());
} catch (Throwable $e) {
    fwrite(STDERR, date('c') . ' old readings not removed: ' . $e->getMessage() . "\n");
}
// SCRUM-124: this hour's sunlight, for the solar figures in the reports of the places on the real clock.
try {
    SolarService::recordRealRadiation($pdo, new DateTimeImmutable());
} catch (Throwable $e) {
    fwrite(STDERR, date('c') . ' solar radiation not saved: ' . $e->getMessage() . "\n");
}
// Every ten minutes: who has used 80% or all of their monthly budget. Never fails the tick.
try {
    BudgetAlerts::create($pdo)->afterTick(new DateTimeImmutable());
} catch (Throwable $e) {
    fwrite(STDERR, date('c') . ' budgets not checked: ' . $e->getMessage() . "\n");
}
$check(count($states) === 2);

foreach ($states as $name => $state) {
    printf(
        "%s %s %s, %s, %d scenario events, %d rule decisions\n",
        date('c'),
        $name === 'simulation' ? 'clock' : $name,
        $state['sim_time'],
        $state['running'] ? 'running' : ($state['day_over'] ? 'day over' : 'paused'),
        count($state['events']),
        count($state['rule_decisions'])
    );
}
exit(count($states) === 2 ? 0 : 1);
