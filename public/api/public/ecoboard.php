<?php
declare(strict_types=1);

// GET: building-wide totals for the lobby Eco Board (SCRUM-39). Public: no login, no session,
// no CSRF (read only), no query parameters. Cached for 15 s, the board's refresh time.
define('ECOSYNC_NO_SESSION', true);
require __DIR__ . '/../../../src/bootstrap.php';

use App\Database;
use App\Http\Guard;
use App\Http\Response;
use App\Repositories\DashboardRepository;
use App\Services\EcoBoardService;

Guard::method('GET');
if ($_GET !== []) {
    Response::error(400, 'This endpoint takes no parameters');
}

$service = new EcoBoardService(new DashboardRepository(Database::connection()));
Response::ok($service->build(new DateTimeImmutable()), 'public, max-age=15');
