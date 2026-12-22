<?php
declare(strict_types=1);

// GET: building-wide totals and the outside conditions for the lobby Eco Board (SCRUM-39). Public: no
// login, no session, no CSRF (read only), no query parameters. Cached for 15 s, the board's refresh time.
define('ECOSYNC_NO_SESSION', true);
require __DIR__ . '/../../../src/bootstrap.php';

use App\Database;
use App\Http\Guard;
use App\Http\Response;
use App\Repositories\ClimateRepository;
use App\Repositories\DashboardRepository;
use App\Services\EcoBoardService;
use App\Services\ExternalDataServiceFactory;

Guard::method('GET');
if ($_GET !== []) {
    Response::error(400, 'This endpoint takes no parameters');
}

$pdo = Database::connection();
$now = new DateTimeImmutable();
// Air, weather and carbon refresh at most every 5 minutes and retry a dead API once a minute, whoever
// asks first (this board, the dashboard or the cron job); a failed fetch never fails the board. Under
// PHP-FPM the board gets its answer first and the refresh runs after it (the next refresh shows it), so a
// slow API never delays the lobby screen.
$refresh = static fn () => ExternalDataServiceFactory::create($pdo)->refreshIfDue($now);
if (function_exists('fastcgi_finish_request')) {
    register_shutdown_function(static function () use ($refresh): void {
        fastcgi_finish_request();
        $refresh();
    });
} else {
    $refresh();
}
$service = new EcoBoardService(new DashboardRepository($pdo), new ClimateRepository($pdo));
Response::ok($service->build($now), 'public, max-age=15');
