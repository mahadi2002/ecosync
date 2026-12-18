<?php
declare(strict_types=1);

// GET: who is logged in, plus the CSRF token for the next write. Public.
require __DIR__ . '/../../../src/bootstrap.php';

use App\Database;
use App\Http\Guard;
use App\Http\Response;
use App\Http\Session;
use App\Repositories\UserRepository;
use App\Services\DemoAccountService;

Guard::method('GET');

$user = Guard::currentUser();
Response::ok([
    'user' => $user?->toArray(),
    'is_demo' => DemoAccountService::isDemo($user), // CR-001: pages show the demo banner
    'csrf_token' => Session::csrfToken(),
    'super_admin_exists' => (new UserRepository(Database::connection()))->superAdminExists(),
]);
