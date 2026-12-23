<?php
declare(strict_types=1);

// Refreshes the weather, carbon and outdoor air cache now (FR-09). Run: php bin/refresh-external.php
// Windows Task Scheduler can run it every 5 minutes; the dashboard also refreshes on its own.
require __DIR__ . '/../src/bootstrap.php';

use App\Database;
use App\Services\ExternalDataService;
use App\Services\ExternalDataServiceFactory;

$result = ExternalDataServiceFactory::create(Database::connection())->refreshIfDue(new DateTimeImmutable(), ExternalDataService::PATIENT_SECONDS);
foreach ($result as $source => $status) {
    echo $source, ': ', $status, PHP_EOL;
}
