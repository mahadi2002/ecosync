<?php
declare(strict_types=1);

// GET ?year=YYYY (optional): the yearly energy report, month by month, with rooftop solar (SCRUM-124).
// Users, like the monthly report (CR-002: their own Spaces). No year means the year of the simulated day. A bad year is a 400.
require __DIR__ . '/../../../src/bootstrap.php';

use App\Database;
use App\Http\Guard;
use App\Http\Response;
use App\Services\SpaceScope;
use App\Repositories\ClockRepository;
use App\Services\YearlyReportService;

Guard::method('GET');
$user = Guard::requireLogin();
Guard::requireUserAccount($user); // CR-002: the report covers the user's own Spaces

$year = $_GET['year'] ?? null;
$pdo = Database::connection();
$scope = SpaceScope::of($user, $pdo);
$report = YearlyReportService::create($scope)->report(is_string($year) || $year === null ? $year : ''); // ?year[]=x is refused as a bad year
// CR-007: UIU's simulated day and the real days of another place are in one total; the page says so.
Response::ok($report + ['two_clocks' => (new ClockRepository($pdo))->hasBoth($scope)]);
