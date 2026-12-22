<?php
declare(strict_types=1);

// GET: the registered scenario days, [{id, name, file}], for the Planner and the simulation
// panel's scenario picker (SCRUM-84). Users (CR-002); only the building operator picks one.
require __DIR__ . '/../../src/bootstrap.php';

use App\Database;
use App\Http\Guard;
use App\Http\Response;
use App\Repositories\SimulationRepository;

Guard::method('GET');
$user = Guard::requireLogin();
Guard::requireUserAccount($user);

Response::ok((new SimulationRepository(Database::connection()))->scenarios());
