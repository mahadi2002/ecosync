<?php
declare(strict_types=1);

// CR-006, "My account": the signed-in person's own account, any role. The demo account is refused.
// GET: the account with notify_email; for a manager also {work: how often they did each account action}. PATCH, one of:
//   {action: "name", full_name}
//   {action: "notify", on: bool}: managers only, an email about each new sign-up and problem report
//   {action: "username", username}
//   {action: "password", current_password, new_password}: signs every other device out
//   {action: "email", email, current_password}: sends a link to the new address; it changes when the link is opened
//   {action: "budget", monthly_budget_bdt: 1 to 10000000, or null for none}: Users only, for the monthly report
//   {action: "close", current_password}: stops the sign-in and keeps everything; the team can reopen it
//   {action: "delete", current_password, confirm: the email}: deletes the account and its places for good
//   {action: "code_start", current_password}: managers only (SEC-12), a new key for an authenticator app
//   {action: "code_on", code}: a code made with that key turns the sign-in code on; answers the recovery codes once
//   {action: "code_off", current_password, code}: turns it off; a recovery code works too
//   {action: "resend"}: sends the link that confirms the current address again
require __DIR__ . '/../../src/bootstrap.php';

use App\Database;
use App\Exceptions\ConflictException;
use App\Exceptions\ForbiddenException;
use App\Exceptions\ValidationException;
use App\Http\Guard;
use App\Http\Request;
use App\Http\Response;
use App\Http\Session;
use App\Repositories\AccountEventRepository;
use App\Repositories\LoginAttemptRepository;
use App\Repositories\UserRepository;
use App\Services\AccountService;
use App\Services\DemoAccountService;
use App\Services\LoginThrottle;
use App\Services\SignInCodeService;

Guard::method('GET', 'PATCH');
$user = Guard::requireLogin();
if (Request::method() === 'GET') {
    Response::ok($user->toArray() + ($user->isAccountManager() || $user->codeOn ? [
        'code_on' => $user->codeOn,
        'recovery_codes_left' => SignInCodeService::create()->recoveryCodesLeft($user),
    ] : []) + ['notify_email' => $user->notifyEmail] + ($user->isAccountManager() ? [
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
    $attempt = $throttle->attempt($user->email, $ip);
    try {
        $result = $work();
    } catch (ValidationException $e) { // a wrong password is a ForbiddenException
        $throttle->forget($attempt);
        throw $e;
    }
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
    case 'code_start':
        $new = $guarded(static fn () => SignInCodeService::create()->start($user, $input['current_password'] ?? null));
        Session::keepCodeKey($new['key']);
        Response::ok($new);
    case 'code_on':
        $key = Session::codeKey() ?? throw new ConflictException('That took too long. Start again for a new key');
        $recovery = SignInCodeService::create()->turnOn($user, $key, $input['code'] ?? null);
        Session::logIn((new UserRepository(Database::connection()))->findById($user->id) ?? $user); // this device stays signed in, every other one signs in again
        Response::ok(['recovery_codes' => $recovery, 'csrf_token' => Session::csrfToken()]);
    case 'code_off':
        $throttle->attemptCode($user->id, $ip);
        $guarded(static fn () => SignInCodeService::create()->turnOff($user, $input['current_password'] ?? null, $input['code'] ?? null));
        $throttle->clearCode($user->id, $ip);
        Response::ok(['code_on' => false]);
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
throw new ValidationException('Action must be name, notify, username, password, email, code_start, code_on, code_off, budget, resend, close or delete');
