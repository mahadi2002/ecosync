<?php
declare(strict_types=1);

// POST {email, password, confirm?}: start the session (FR-02). Public. email may also be the user name (CR-006).
//   confirm: the token of the link that finishes a sign-up.
//   An account with a sign-in code (SEC-12) gets {code_needed: true} instead, and the same session then sends:
// POST {code}: a code of the authenticator app, or a recovery code.
require __DIR__ . '/../../../src/bootstrap.php';

use App\Database;
use App\Exceptions\ForbiddenException;
use App\Exceptions\UnauthorizedException;
use App\Http\Guard;
use App\Http\Request;
use App\Http\Response;
use App\Http\Session;
use App\Mail\PhpMailer;
use App\Repositories\LoginAddressRepository;
use App\Repositories\LoginAttemptRepository;
use App\Repositories\UserRepository;
use App\Services\AccountService;
use App\Services\AuthService;
use App\Services\LoginThrottle;
use App\Services\SignInCodeService;
use App\Services\SignupEcho;

Guard::method('POST');
Guard::requireCsrf();

$input = Request::json();
// REMOTE_ADDR only: a client can write anything into X-Forwarded-For.
$ip = $_SERVER['REMOTE_ADDR'];
$throttle = new LoginThrottle(new LoginAttemptRepository(Database::connection()));
$users = new UserRepository(Database::connection());
$places = new LoginAddressRepository(Database::connection());

if (isset($input['code'])) {
    $waiting = Session::codeFor();
    $user = $waiting === null ? null : $users->findById($waiting);
    if ($user === null || !$user->isActive() || !Session::matchesPassword($user->passwordHash) || !Session::matchesVersion($user)) {
        throw new ForbiddenException('That took too long. Sign in with your password again');
    }
    $throttle->attemptCode($user->id, $ip, $places->knows($user->id, $ip));
    if (!SignInCodeService::create()->accept($user, $input['code'])) {
        throw new UnauthorizedException('That code is not right, or it was used already. Wait for the next one');
    }
    $throttle->clearCode($user->id, $ip);
    $users->recordLogin($user->id);
    $places->remember($user->id, $ip);
    Session::logIn($user);
    Response::ok(['user' => $user->toArray(), 'csrf_token' => Session::csrfToken()]);
}

$email = is_string($input['email'] ?? null) ? $input['email'] : '';
$password = is_string($input['password'] ?? null) ? $input['password'] : '';

// CR-006: one allowance per account, whichever name is typed; an unknown name counts under itself.
$found = $users->findByLogin($email);
$account = $found->email ?? $email;
// X4: guessing from many addresses also counts for the account as a whole, but never where that would lock its owner out:
// in a place they signed in from, before any such place is known, or without a mailbox for the reset link. A name without an
// account is treated like most accounts, so the limit says little about who has one.
$ownerCanGetIn = PhpMailer::fromEnv()->canReach($account) && ($found === null || $places->knowsAny($found->id));
$throttle->attempt($account, $ip, $ownerCanGetIn && ($found === null || !$places->knows($found->id, $ip)));
if (is_string($input['confirm'] ?? null)) { // the link of the sign-up email: with the right password it opens the account
    AccountService::create()->confirmSignup($found, $input['confirm'], $password);
}
$user = (new AuthService($users, null, SignupEcho::create(Database::connection())))->login($email, $password);
$throttle->clear($account, $ip);
if ($user->codeOn) {
    Session::awaitCode($user);
    Response::ok(['code_needed' => true]);
}
$places->remember($user->id, $ip);
Session::logIn($user);

Response::ok(['user' => $user->toArray(), 'csrf_token' => Session::csrfToken()]);
