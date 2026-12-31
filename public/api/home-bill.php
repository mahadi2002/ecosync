<?php
declare(strict_types=1);

// GET ?month=YYYY-MM (optional): the bill of each of the user's homes by BERC's price steps, shared between its rooms, and
// for the running month a forecast with the day it reaches the next step.
require __DIR__ . '/../../src/bootstrap.php';

use App\Database;
use App\Http\Guard;
use App\Http\Response;
use App\Services\HomeBillService;
use App\Services\SpaceScope;

Guard::method('GET');
$user = Guard::requireUserAccount(Guard::requireLogin());
$month = $_GET['month'] ?? null;
$pdo = Database::connection();
Response::ok(['homes' => HomeBillService::create($pdo)->month(SpaceScope::of($user, $pdo), is_string($month) || $month === null ? $month : '')]);
