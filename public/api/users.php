<?php
declare(strict_types=1);

// Account managers only (FR-03, CR-002): the Super Admin manages every account, an Admin the User accounts.
// GET: the accounts this manager manages, each with status, dates and how many Spaces and rooms it owns.
// GET ?view=counts: {pending, open_reports} for the header badge. GET ?view=events: recent account actions
//   (the Super Admin: everyone's last 20; an Admin: their own). With &user=ID: what was done to that one account.
// PATCH ?id= {action: approve | reject | deactivate | reactivate | make_admin | make_user}: change one account.
//   approve and reject also email the person, once. send_reset: email the person a link to choose a new password; the manager never sees it.
//   reset_code: the Super Admin turns off the sign-in code of an Admin who lost it.
//   make_admin and make_user: the Super Admin only. Nobody changes their own account here.
// POST {action: "make_admin", email}: "Add admin", the Super Admin makes an existing active User an Admin.
// DELETE ?id= {confirm: <the account's email>}: delete the account and its places for good. The Super Admin only.
// Every change is written to the audit trail (account_events). Writes need the CSRF token.
require __DIR__ . '/../../src/bootstrap.php';

use App\Database;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Http\Guard;
use App\Http\Request;
use App\Http\Response;
use App\Models\User;
use App\Repositories\AccountEventRepository;
use App\Repositories\ProblemReportRepository;
use App\Repositories\UserRepository;
use App\Services\AccountService;
use App\Services\AuthService;
use App\Services\ProblemReportService;
use App\Services\SignInCodeService;

Guard::method('GET', 'PATCH', 'POST', 'DELETE');
$actor = Guard::requireLogin();
Guard::requireRole($actor, User::SUPER_ADMIN, User::ADMIN);

$pdo = Database::connection();
$events = new AccountEventRepository($pdo);
$auth = new AuthService(new UserRepository($pdo), $events);

if (Request::method() === 'GET' && ($_GET['view'] ?? '') === 'counts') {
    $reports = new ProblemReportService(new ProblemReportRepository($pdo), $events);
    Response::ok(['pending' => $auth->pendingCount($actor), 'open_reports' => $reports->countOpen($actor)]);
}
if (Request::method() === 'GET' && ($_GET['view'] ?? '') === 'events') {
    if (isset($_GET['user'])) {
        $id = Request::queryId('user');
        if (!in_array($id, array_column($auth->listUsers($actor), 'id'), true)) {
            throw new NotFoundException('User not found');
        }
        Response::ok($events->recent(20, null, $id));
    }
    Response::ok($events->recent(20, $actor->isSuperAdmin() ? null : $actor->id));
}
if (Request::method() === 'POST') {
    Guard::requireCsrf();
    $body = Request::json();
    if (($body['action'] ?? null) !== 'make_admin') {
        throw new ValidationException('POST takes {"action": "make_admin", "email": ...}');
    }
    Response::ok($auth->promoteByEmail($body['email'] ?? null, $actor)->toArray());
}
if (Request::method() === 'DELETE') {
    Guard::requireCsrf();
    $auth->deleteAccount(Request::queryId(), Request::json()['confirm'] ?? null, $actor);
    Response::ok(['deleted' => true]);
}
if (Request::method() === 'PATCH') {
    Guard::requireCsrf();
    $action = Request::json()['action'] ?? null;
    if ($action === 'send_reset') {
        $user = $auth->manageable(Request::queryId(), $actor);
        AccountService::create()->sendResetFor($user);
        $events->record($actor->id, $user->id, 'RESET_LINK');
        Response::ok(['sent' => true]);
    }
    if ($action === 'reset_code') { // SEC-12: the Super Admin, for an Admin without phone and recovery codes
        SignInCodeService::create()->reset($auth->manageable(Request::queryId(), $actor), $actor);
        Response::ok(['reset' => true]);
    }
    $before = $auth->manageable(Request::queryId(), $actor)->status;
    $user = $auth->changeStatus(Request::queryId(), $action, $actor);
    if ($before === User::PENDING && $user->status !== $before) {
        AccountService::create()->tellDecision($user);
    }
    Response::ok($user->toArray());
}

Response::ok($auth->listUsers($actor));
