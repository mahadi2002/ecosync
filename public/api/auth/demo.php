<?php
declare(strict_types=1);

// The demo account (CR-001, SCRUM-102). Public.
// GET: {available}. POST: signs in as the demo Admin/Operator, no password (it is public anyway).
// 404 when DEMO_EMAIL is not set or its account is missing or inactive.
require __DIR__ . '/../../../src/bootstrap.php';

use App\Database;
use App\Http\Guard;
use App\Http\Request;
use App\Http\Response;
use App\Http\Session;
use App\Repositories\UserRepository;
use App\Services\DemoAccountService;

Guard::method('GET', 'POST');
$pdo = Database::connection();
$demo = new DemoAccountService(new UserRepository($pdo), $pdo);

if (Request::method() === 'GET') {
    Response::ok(['available' => $demo->user() !== null]);
}

Guard::requireCsrf();
$user = $demo->signInUser();
Session::logIn($user->id, $user->passwordHash);
Response::ok(['user' => $user->toArray(), 'csrf_token' => Session::csrfToken()]);
