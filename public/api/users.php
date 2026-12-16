<?php
declare(strict_types=1);

// Super Admin only (FR-03).
// GET: all users with status.
// PATCH ?id= {action: approve | deactivate | reactivate}: change one account.
require __DIR__ . '/../../src/bootstrap.php';

use App\Database;
use App\Http\Guard;
use App\Http\Request;
use App\Http\Response;
use App\Models\User;
use App\Repositories\UserRepository;
use App\Services\AuthService;

Guard::method('GET', 'PATCH');
Guard::requireRole(Guard::requireLogin(), User::SUPER_ADMIN);

$auth = new AuthService(new UserRepository(Database::connection()));

if (Request::method() === 'PATCH') {
    Guard::requireCsrf();
    $user = $auth->changeStatus(Request::queryId(), Request::json()['action'] ?? null);
    Response::ok($user->toArray());
}

Response::ok(array_map(static fn (User $user): array => $user->toArray(), $auth->listUsers()));
