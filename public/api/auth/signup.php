<?php
declare(strict_types=1);

// POST {full_name, email, password, role?}: create a PENDING account (FR-01) and email the link that opens it. Public. The answer for an address that
// already has an account is the same; its owner gets an email instead.
require __DIR__ . '/../../../src/bootstrap.php';

use App\Database;
use App\Exceptions\EmailTakenException;
use App\Http\EvenTime;
use App\Http\Guard;
use App\Http\Request;
use App\Http\Response;
use App\Mail\PhpMailer;
use App\Models\User;
use App\Repositories\LoginAttemptRepository;
use App\Repositories\UserRepository;
use App\Services\AccountService;
use App\Services\AuthService;
use App\Services\ManagerMail;
use App\Services\SignupEcho;
use App\Services\SignupThrottle;

Guard::method('POST');
Guard::requireCsrf();
// Audit M4: REMOTE_ADDR only, as for login (a client can write anything into X-Forwarded-For).
(new SignupThrottle(new LoginAttemptRepository(Database::connection())))->attempt($_SERVER['REMOTE_ADDR']);

$input = Request::json();
$email = is_string($input['email'] ?? null) ? strtolower(trim($input['email'])) : '';
$accounts = AccountService::create();
try {
    $user = (new AuthService(new UserRepository(Database::connection())))->signup($input);
    $status = $user->status;
    // The link in the email opens the account. Where no email can arrive, a manager does it.
    if (PhpMailer::fromEnv()->canReach($email)) {
        $accounts->sendSignupLink($user);
    } else {
        (new ManagerMail(Database::connection(), PhpMailer::fromEnv()))->newSignup($user);
    }
} catch (EmailTakenException) {
    $status = User::PENDING;
    SignupEcho::create(Database::connection())->remember($email, (string) $input['password']); // a taken address passed every check before
    $accounts->tellSignupAgain($email);
}
// SEC-11: a known address and a new one get the same answer after the same time.
EvenTime::hold();
Response::created(['email' => $email, 'status' => $status, 'verification_sent' => PhpMailer::fromEnv()->canReach($email)]);
