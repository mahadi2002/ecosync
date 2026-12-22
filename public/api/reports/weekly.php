<?php
declare(strict_types=1);

// GET ?week=YYYY-Www (optional): the one-page weekly energy report (SCRUM-92). Users (CR-002).
// No week means the week of the simulated day. A bad week is a 400.
require __DIR__ . '/../../../src/bootstrap.php';

use App\Database;
use App\Http\Guard;
use App\Http\Response;
use App\Services\WeeklyReportService;
use App\Services\SpaceScope;

Guard::method('GET');
$user = Guard::requireLogin();
Guard::requireUserAccount($user); // CR-002: the report covers the user's own Spaces

$week = $_GET['week'] ?? null;
Response::ok(WeeklyReportService::create(SpaceScope::of($user, Database::connection()))->report(is_string($week) || $week === null ? $week : '')); // ?week[]=x is refused as a bad week
