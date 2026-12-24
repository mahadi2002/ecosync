<?php
declare(strict_types=1);

// CR-006, "My account": the signed-in person's own account, any role. The demo account is refused.
// GET: the account; for a manager also {notify_email, work: how often they did each account action}. PATCH, one of:
//   {action: "name", full_name}
//   {action: "notify", on: bool}: managers only, an email about each new sign-up and problem report
//   {action: "username", username}
//   {action: "password", current_password, new_password}: signs every other device out
//   {action: "email", email, current_password}: sends a link to the new address; it changes when the link is opened
//   {action: "budget", monthly_budget_bdt: 1 to 10000000, or null for none}: Users only, for the monthly report
//   {action: "close", current_password}: stops the sign-in and keeps everything; the team can reopen it
//   {action: "delete", current_password, confirm: the email}: deletes the account and its places for good
//   {action: "resend"}: sends the link that confirms the current address again
require __DIR__ . '/../../src/bootstrap.php';

use App\Database;
use App\Exceptions\ForbiddenException;
use App\Exceptions\ValidationException;
use App\Http\Guard;
use App\Http\Request;
use App\Http\Response;
use App\Http\Session;
use App\Repositories\AccountEventRepository;
use App\Repositories\LoginAttemptRepository;
use App\Services\AccountService;
use App\Services\DemoAccountService;
use App\Services\LoginThrottle;

Guard::method('GET', 'PATCH');
$user = Guard::requireLogin();
if (Request::method() === 'GET') {
    Response::ok($user->toArray() + ($user->isAccountManager() ? [
        'notify_email' => $user->notifyEmail,
        'work' => (new AccountEventRepository(Database::connection()))->countsBy($user->id),
    ] : []));
}

Guard::requireCsrf();
$input = Request::json();
$service = AccountService::create();
$ip = $_SERVER['REMOTE_ADDR'];

// Guessing the current password here is limited like signing in.
$throttle = new LoginThrottle(new LoginAttemptRepository(Database::connection()));
$guarded = static function (callable $work) use ($throttle, $user, $ip): mixed {
    $throttle->attempt($user->email, $ip);
    $result = $work();
    $throttle->clear($user->email, $ip);
    return $result;
};

switch ($input['action'] ?? null) {
    case 'name':
        Response::ok($service->changeName($user, $input['full_name'] ?? null)->toArray());
    case 'notify':
        Response::ok(['notify_email' => $service->setNotifyEmail($user, $input['on'] ?? null)->notifyEmail]);
    case 'username':
        Response::ok($service->changeUsername($user, $input['username'] ?? null)->toArray());
    case 'password':
        $changed = $guarded(static fn () => $service->changePassword($user, $input['current_password'] ?? null, $input['new_password'] ?? null));
        Session::logIn($changed); // this device stays signed in
        Response::ok($changed->toArray() + ['csrf_token' => Session::csrfToken()]);
    case 'email':
        Response::ok(['sent' => $guarded(static fn () => $service->requestEmailChange($user, $input['email'] ?? null, $input['current_password'] ?? null))]);
    case 'budget':
        Response::ok(['monthly_budget_bdt' => $service->setBudget($user, $input['monthly_budget_bdt'] ?? null)]);
    case 'close':
    case 'delete':
        $guarded(static fn () => $service->leave($user, $input['action'] === 'delete', $input['current_password'] ?? null, $input['confirm'] ?? null));
        Session::logOut();
        Response::ok(['left' => $input['action']]);
    case 'resend':
        if (DemoAccountService::isDemo($user)) {
            throw new ForbiddenException('The demo account is shared, so it cannot be changed');
        }
        Response::ok(['sent' => $service->sendVerification($user)]);
}
throw new ValidationException('Action must be name, notify, username, password, email, budget, resend, close or delete');
