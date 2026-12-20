<?php
declare(strict_types=1);

// GET ?year=YYYY (optional): the yearly energy report, month by month, with rooftop solar (SCRUM-124).
// SA, AO, like the monthly report. No year means the year of the simulated day. A bad year is a 400.
require __DIR__ . '/../../../src/bootstrap.php';

use App\Http\Guard;
use App\Http\Response;
use App\Models\User;
use App\Services\YearlyReportService;

Guard::method('GET');
$user = Guard::requireLogin();
Guard::requireRole($user, User::SUPER_ADMIN, User::ADMIN);

$year = $_GET['year'] ?? null;
Response::ok(YearlyReportService::create()->report(is_string($year) || $year === null ? $year : '')); // ?year[]=x is refused as a bad year
