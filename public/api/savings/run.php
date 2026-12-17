<?php
declare(strict_types=1);

// POST: replay the scenario day with automation off and on, store and return the
// comparison in kWh, kg CO2 and BDT (FR-16, SCRUM-36). Super Admin only.
// 409 while the simulation plays or another run is going. Takes a few seconds.
require __DIR__ . '/../../../src/bootstrap.php';

use App\Database;
use App\Http\Guard;
use App\Http\Response;
use App\Models\User;
use App\Services\SavingsCalculatorFactory;

Guard::method('POST');
$user = Guard::requireLogin();
Guard::requireCsrf();
Guard::requireRole($user, User::SUPER_ADMIN);

set_time_limit(120);
Response::created(SavingsCalculatorFactory::create(Database::connection())->run());
