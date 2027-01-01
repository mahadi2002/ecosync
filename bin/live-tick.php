<?php
declare(strict_types=1);

// Live mode (CR-001, SCRUM-98): moves the clock to the current real minute and runs the rules,
// with nobody watching. Run it from cron every minute on the server:
//   * * * * * php /srv/ecosync/bin/live-tick.php >> /var/log/ecosync/live-tick.log 2>&1
// Does nothing unless APP_MODE=live in .env, so it is harmless on the lab laptop.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/../src/bootstrap.php';

use App\AppMode;
use App\Database;
use App\Services\BudgetAlerts;
use App\Services\ReadingsCleanup;
use App\Services\SolarService;
use App\Simulation\SimulationEngineFactory;

if (!AppMode::isLive()) {
    fwrite(STDERR, "APP_MODE is not live: nothing to do.\n");
    exit(0);
}

try {
    $state = SimulationEngineFactory::create(Database::connection(), true)->liveTick();
} catch (Throwable $e) {
    fwrite(STDERR, date('c') . ' live tick failed: ' . $e->getMessage() . "\n");
    exit(1);
}
// SCRUM-124: the hour's solar radiation, for the solar estimate in the reports. Never fails the tick.
try {
    SolarService::create()->recordRadiation(new DateTimeImmutable());
} catch (Throwable $e) {
    fwrite(STDERR, date('c') . ' solar radiation not saved: ' . $e->getMessage() . "\n");
}
// J3-3: the oldest finished minutes, so that the readings do not grow without end. Never fails the tick.
try {
    (new ReadingsCleanup(Database::connection()))->afterTick(new DateTimeImmutable());
} catch (Throwable $e) {
    fwrite(STDERR, date('c') . ' old readings not removed: ' . $e->getMessage() . "\n");
}
// Every ten minutes: who has used 80% or all of their monthly budget. Never fails the tick.
try {
    BudgetAlerts::create(Database::connection())->afterTick(new DateTimeImmutable());
} catch (Throwable $e) {
    fwrite(STDERR, date('c') . ' budgets not checked: ' . $e->getMessage() . "\n");
}
printf(
    "%s clock %s, %d scenario events, %d rule decisions%s\n",
    date('c'),
    $state['sim_time'],
    count($state['events']),
    count($state['rule_decisions']),
    $state['moved'] ? '' : ' (already at this minute)'
);
