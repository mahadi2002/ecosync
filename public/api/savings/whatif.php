<?php
declare(strict_types=1);

// POST {"rule_ids": [1, 3], "scenario": "uiu-weekday.csv"}: what these rules would save on that
// scenario day, against the same day with automation off (SCRUM-83). Nothing is stored, and the
// devices and the clock are put back afterwards. The building operator only (CR-002), for the Planner
// page (SCRUM-84): the two replays briefly use the shared simulation and the UIU scenario day. 400 for unknown rules or a scenario file that is not
// in the scenarios table; 409 while the simulation plays or another run is going.
require __DIR__ . '/../../../src/bootstrap.php';

use App\Database;
use App\Exceptions\ValidationException;
use App\Http\Guard;
use App\Http\Request;
use App\Http\Response;
use App\Services\SavingsCalculatorFactory;

Guard::method('POST');
$user = Guard::requireLogin();
Guard::requireCsrf();
Guard::requireOperator($user);

$body = Request::json();
$scenario = $body['scenario'] ?? null;
if (!is_string($scenario) || $scenario === '' || strlen($scenario) > 255) {
    throw new ValidationException('scenario must be a scenario file name, such as uiu-weekday.csv');
}

set_time_limit(120);
Response::ok(SavingsCalculatorFactory::whatIf(Database::connection(), $body['rule_ids'] ?? null)->whatIf($scenario));
