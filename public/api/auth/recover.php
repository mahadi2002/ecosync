<?php
declare(strict_types=1);

// CR-006, getting back into an account. Public, limited per network address.
// POST {action: "request", login}: email a reset link to the account with this email or user name. The answer
//   is the same whether or not there is one.
// POST {action: "reset", token, password}: set a new password with the link's token.
// POST {action: "resend", login}: email the link that finishes a sign-up again, if the account is not confirmed yet. The same answer.
// POST {action: "signup_link", token}: {email, state: open, expired or done} for whoever holds such a link.
// POST {action: "verify", token}: confirm an email address with the link's token.
require __DIR__ . '/../../../src/bootstrap.php';

use App\Database;
use App\Exceptions\ValidationException;
use App\Http\EvenTime;
use App\Http\Guard;
use App\Http\Request;
use App\Http\Response;
use App\Http\TextInput;
use App\Repositories\LoginAddressRepository;
use App\Repositories\LoginAttemptRepository;
use App\Services\AccountService;
use App\Services\SignupThrottle;

Guard::method('POST');
Guard::requireCsrf();
(new SignupThrottle(new LoginAttemptRepository(Database::connection())))->attempt($_SERVER['REMOTE_ADDR'], SignupThrottle::RECOVERY);

$input = Request::json();
$service = AccountService::create();
switch ($input['action'] ?? null) {
    case 'request':
        $service->requestReset(TextInput::get($input, 'login'));
        EvenTime::hold(); // sending an email takes longer than sending none
        Response::ok(['requested' => true]);
    case 'reset':
        $user = $service->resetPassword(TextInput::get($input, 'token'), $input['password'] ?? null);
        // X4: the owner of the mailbox is here, so guessing from other places does not keep them out of this one.
        (new LoginAddressRepository(Database::connection()))->remember($user->id, $_SERVER['REMOTE_ADDR']);
        Response::ok(['reset' => true]);
    case 'resend':
        $service->resendSignupLink(TextInput::get($input, 'login'));
        EvenTime::hold();
        Response::ok(['requested' => true]);
    case 'signup_link':
        Response::ok($service->signupLink(TextInput::get($input, 'token')));
    case 'verify':
        $service->verifyEmail(TextInput::get($input, 'token'));
        Response::ok(['verified' => true]);
}
throw new ValidationException('Action must be request, reset, resend, signup_link or verify');
