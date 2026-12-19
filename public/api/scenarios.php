<?php
declare(strict_types=1);

// GET: the registered scenario days, [{id, name, file}], for the Planner and the simulation
// panel's scenario picker (SCRUM-84). Super Admin and Admin/Operator.
require __DIR__ . '/../../src/bootstrap.php';

use App\Database;
use App\Http\Guard;
use App\Http\Response;
use App\Models\User;
use App\Repositories\SimulationRepository;

Guard::method('GET');
$user = Guard::requireLogin();
Guard::requireRole($user, User::SUPER_ADMIN, User::ADMIN);

Response::ok((new SimulationRepository(Database::connection()))->scenarios());
