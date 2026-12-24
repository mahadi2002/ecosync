<?php
declare(strict_types=1);

// GET: the registered scenario days, [{id, name, file}], for the Planner and the simulation
// panel's scenario picker (SCRUM-84). Users (CR-002); only the building operator picks one, and also
// gets how many of the building's devices each day has readings for: coverage {devices, total}.
require __DIR__ . '/../../src/bootstrap.php';

use App\Database;
use App\Http\Guard;
use App\Http\Response;
use App\Repositories\SimulationRepository;
use App\Services\SavingsCalculatorFactory;
use App\Services\SpaceScope;

Guard::method('GET');
$user = Guard::requireLogin();
Guard::requireUserAccount($user);

$pdo = Database::connection();
Response::ok(SpaceScope::of($user, $pdo)->isOperator()
    ? SavingsCalculatorFactory::create($pdo)->scenarioDays()
    : (new SimulationRepository($pdo))->scenarios());
