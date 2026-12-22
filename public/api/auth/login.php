<?php
declare(strict_types=1);

// POST {email, password}: start the session (FR-02). Public. email may also be the user name (CR-006).
require __DIR__ . '/../../../src/bootstrap.php';

use App\Database;
use App\Http\Guard;
use App\Http\Request;
use App\Http\Response;
use App\Http\Session;
use App\Repositories\LoginAttemptRepository;
use App\Repositories\UserRepository;
use App\Services\AuthService;
use App\Services\LoginThrottle;

Guard::method('POST');
Guard::requireCsrf();

$input = Request::json();
$email = is_string($input['email'] ?? null) ? $input['email'] : '';
$password = is_string($input['password'] ?? null) ? $input['password'] : '';

// REMOTE_ADDR only: a client can write anything into X-Forwarded-For.
$ip = $_SERVER['REMOTE_ADDR'];
$throttle = new LoginThrottle(new LoginAttemptRepository(Database::connection()));

// CR-006: one allowance per account, whichever name is typed; an unknown name counts under itself.
$users = new UserRepository(Database::connection());
$account = $users->findByLogin($email)->email ?? $email;
$throttle->attempt($account, $ip);
$user = (new AuthService($users))->login($email, $password);
$throttle->clear($account, $ip);
Session::logIn($user->id, $user->passwordHash);

Response::ok(['user' => $user->toArray(), 'csrf_token' => Session::csrfToken()]);
