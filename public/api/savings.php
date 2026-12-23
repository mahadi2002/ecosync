<?php
declare(strict_types=1);

// GET: the latest savings run and the last 10 runs, newest first (FR-16). CR-002: the run replays the UIU
// scenario day, so it is the UIU Space's figure: the building operator gets it, any other User an empty list.
require __DIR__ . '/../../src/bootstrap.php';

use App\Database;
use App\Http\Guard;
use App\Http\Response;
use App\Services\SavingsCalculatorFactory;
use App\Services\SpaceScope;

Guard::method('GET');
$user = Guard::requireUserAccount(Guard::requireLogin());
$pdo = Database::connection();

$history = SavingsCalculatorFactory::create($pdo)->history();
if (!SpaceScope::of($user, $pdo)->isOperator()) {
    $history = ['automation_available' => $history['automation_available'], 'latest' => null, 'runs' => [], 'day' => null];
}
Response::ok($history);
