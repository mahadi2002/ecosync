<?php
declare(strict_types=1);

// GET: who is logged in, plus the CSRF token for the next write. Public.
require __DIR__ . '/../../../src/bootstrap.php';

use App\Database;
use App\Http\Guard;
use App\Http\Response;
use App\Http\Session;
use App\Models\User;
use App\Repositories\UserRepository;
use App\Services\DemoAccountService;
use App\Services\SpaceScope;

Guard::method('GET');

$user = Guard::currentUser();
Response::ok([
    // CR-002: operator is true for the owner of the UIU Space (the clock, rules, sensor keys, savings run).
    'user' => $user === null ? null : $user->toArray() + ['operator' => SpaceScope::of($user, Database::connection())->isOperator()]
        + ($user->role === User::USER ? ['monthly_budget_bdt' => $user->monthlyBudgetBdt] : []),
    'is_demo' => DemoAccountService::isDemo($user), // CR-001: pages show the demo banner
    'csrf_token' => Session::csrfToken(),
    'super_admin_exists' => (new UserRepository(Database::connection()))->superAdminExists(),
]);
