<?php
declare(strict_types=1);

// POST {full_name, email, password, role?}: create a PENDING account (FR-01). Public.
require __DIR__ . '/../../../src/bootstrap.php';

use App\Database;
use App\Http\Guard;
use App\Http\Request;
use App\Http\Response;
use App\Mail\PhpMailer;
use App\Repositories\LoginAttemptRepository;
use App\Repositories\UserRepository;
use App\Services\AccountService;
use App\Services\AuthService;
use App\Services\ManagerMail;
use App\Services\SignupThrottle;

Guard::method('POST');
Guard::requireCsrf();
// Audit M4: REMOTE_ADDR only, as for login (a client can write anything into X-Forwarded-For).
(new SignupThrottle(new LoginAttemptRepository(Database::connection())))->attempt($_SERVER['REMOTE_ADDR']);

$user = (new AuthService(new UserRepository(Database::connection())))->signup(Request::json());
// CR-006: a link to confirm the address. The account works without it; the server's mail may be off.
(new ManagerMail(Database::connection(), PhpMailer::fromEnv()))->newSignup($user);
Response::created($user->toArray() + ['verification_sent' => AccountService::create()->sendVerification($user)]);
