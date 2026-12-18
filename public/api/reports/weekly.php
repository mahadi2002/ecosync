<?php
declare(strict_types=1);

// GET ?week=YYYY-Www (optional): the one-page weekly energy report (SCRUM-92). SA, AO.
// No week means the week of the simulated day. A bad week is a 400.
require __DIR__ . '/../../../src/bootstrap.php';

use App\Http\Guard;
use App\Http\Response;
use App\Models\User;
use App\Services\WeeklyReportService;

Guard::method('GET');
$user = Guard::requireLogin();
Guard::requireRole($user, User::SUPER_ADMIN, User::ADMIN);

$week = $_GET['week'] ?? null;
Response::ok(WeeklyReportService::create()->report(is_string($week) || $week === null ? $week : '')); // ?week[]=x is refused as a bad week
