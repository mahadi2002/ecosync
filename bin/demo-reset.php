<?php
declare(strict_types=1);

// Nightly reset of the demo floor (CR-001, SCRUM-102). From cron at 03:00:
//   0 3 * * * php /srv/ecosync/bin/demo-reset.php >> /var/log/ecosync/demo-reset.log 2>&1
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/../src/bootstrap.php';

use App\Database;
use App\Repositories\UserRepository;
use App\Services\DemoAccountService;

$pdo = Database::connection();
try {
    $done = (new DemoAccountService(new UserRepository($pdo), $pdo))->reset();
} catch (Throwable $e) {
    fwrite(STDERR, date('c') . ' demo reset failed: ' . $e->getMessage() . "\n");
    exit(1);
}
printf("%s demo reset: %d devices put back\n", date('c'), $done['devices']);
