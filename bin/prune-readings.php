<?php
declare(strict_types=1);

// Live mode (CALC-10): removes the minute readings older than READINGS_KEEP_DAYS days (.env, default 8), so the
// biggest table stops growing. Each hour is added up in device_energy_hours before its minutes go, so the weekly,
// monthly and yearly reports keep the same figures. bin/live-tick.php does this by itself, a little every minute;
// this does all of it at once, for example before a backup:
//   php /srv/ecosync/bin/prune-readings.php
// Does nothing unless APP_MODE=live in .env: a simulated day is on its own date and must not be cleaned by the real one.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/../src/bootstrap.php';

use App\Database;
use App\Services\ReadingsCleanup;

try {
    echo date('c'), ' ', (new ReadingsCleanup(Database::connection()))->run(new DateTimeImmutable()), "\n";
} catch (Throwable $e) {
    fwrite(STDERR, date('c') . ' clean-up failed: ' . $e->getMessage() . "\n");
    exit(1);
}
