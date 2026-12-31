<?php
declare(strict_types=1);

// GET ?month=YYYY-MM (optional): what EcoSync's switch-offs saved in each of the user's places, estimated.
require __DIR__ . '/../../src/bootstrap.php';

use App\Database;
use App\Http\Guard;
use App\Http\Response;
use App\Services\EstimatedSavingsService;
use App\Services\SpaceScope;

Guard::method('GET');
$user = Guard::requireUserAccount(Guard::requireLogin());
$month = $_GET['month'] ?? null;
$pdo = Database::connection();
Response::ok(EstimatedSavingsService::create($pdo, SpaceScope::of($user, $pdo))->month(is_string($month) || $month === null ? $month : ''));
