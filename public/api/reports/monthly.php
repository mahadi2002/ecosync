<?php
declare(strict_types=1);

// GET ?month=YYYY-MM (optional): the monthly energy report (SCRUM-111). Users (CR-002).
// No month means the month of the simulated day. A bad month is a 400.
require __DIR__ . '/../../../src/bootstrap.php';

use App\Database;
use App\Http\Guard;
use App\Http\Response;
use App\Services\MonthlyReportService;
use App\Services\SpaceScope;
use App\Repositories\ClockRepository;

Guard::method('GET');
$user = Guard::requireLogin();
Guard::requireUserAccount($user); // CR-002: the report covers the user's own Spaces

$month = $_GET['month'] ?? null;
$pdo = Database::connection();
$scope = SpaceScope::of($user, $pdo);
$report = MonthlyReportService::create($scope)->report(is_string($month) || $month === null ? $month : ''); // ?month[]=x is refused as a bad month
// CR-007: UIU's simulated day and the real days of another place are in one total; the page says so.
Response::ok($report + ['two_clocks' => (new ClockRepository($pdo))->hasBoth($scope)]);
