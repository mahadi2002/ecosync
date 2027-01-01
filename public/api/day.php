<?php
declare(strict_types=1);

// GET: the day so far for the bar under the menu (day-bar.js): the power in use and the part from solar for every
// ten minutes, and both now. The UIU building for its own account, else all the user's places together. SA, AO.
require __DIR__ . '/../../src/bootstrap.php';

use App\Database;
use App\Http\Guard;
use App\Http\Response;
use App\Services\EnergyFlowService;
use App\Services\SpaceScope;

Guard::method('GET');
$user = Guard::requireUserAccount(Guard::requireLogin());
$pdo = Database::connection();

Response::ok(EnergyFlowService::create($pdo)->day(SpaceScope::of($user, $pdo)));
