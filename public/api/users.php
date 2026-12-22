<?php
declare(strict_types=1);

// Account managers only (FR-03, CR-002): the Super Admin manages every account, an Admin the User accounts.
// GET: the accounts this manager manages, each with status, dates and how many Spaces and rooms it owns.
// PATCH ?id= {action: approve | deactivate | reactivate | make_admin | make_user}: change one account.
//   make_admin and make_user: the Super Admin only. Nobody changes their own account here.
require __DIR__ . '/../../src/bootstrap.php';

use App\Database;
use App\Http\Guard;
use App\Http\Request;
use App\Http\Response;
use App\Models\User;
use App\Repositories\UserRepository;
use App\Services\AuthService;

Guard::method('GET', 'PATCH');
$actor = Guard::requireLogin();
Guard::requireRole($actor, User::SUPER_ADMIN, User::ADMIN);

$auth = new AuthService(new UserRepository(Database::connection()));

if (Request::method() === 'PATCH') {
    Guard::requireCsrf();
    $user = $auth->changeStatus(Request::queryId(), Request::json()['action'] ?? null, $actor);
    Response::ok($user->toArray());
}

Response::ok($auth->listUsers($actor));
