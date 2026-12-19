<?php
declare(strict_types=1);

// GET ?month=YYYY-MM (optional): the monthly energy report (SCRUM-111). SA, AO.
// No month means the month of the simulated day. A bad month is a 400.
require __DIR__ . '/../../../src/bootstrap.php';

use App\Http\Guard;
use App\Http\Response;
use App\Models\User;
use App\Services\MonthlyReportService;

Guard::method('GET');
$user = Guard::requireLogin();
Guard::requireRole($user, User::SUPER_ADMIN, User::ADMIN);

$month = $_GET['month'] ?? null;
Response::ok(MonthlyReportService::create()->report(is_string($month) || $month === null ? $month : '')); // ?month[]=x is refused as a bad month
