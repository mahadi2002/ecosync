<?php
declare(strict_types=1);

// POST {email, password}: start the session (FR-02). Public.
require __DIR__ . '/../../../src/bootstrap.php';

use App\Database;
use App\Http\Guard;
use App\Http\Request;
use App\Http\Response;
use App\Http\Session;
use App\Repositories\UserRepository;
use App\Services\AuthService;

Guard::method('POST');
Guard::requireCsrf();

$input = Request::json();
$email = is_string($input['email'] ?? null) ? $input['email'] : '';
$password = is_string($input['password'] ?? null) ? $input['password'] : '';

$user = (new AuthService(new UserRepository(Database::connection())))->login($email, $password);
Session::logIn($user->id);

Response::ok(['user' => $user->toArray(), 'csrf_token' => Session::csrfToken()]);
