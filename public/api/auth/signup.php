<?php
declare(strict_types=1);

// POST {full_name, email, password, role?}: create a PENDING account (FR-01). Public.
require __DIR__ . '/../../../src/bootstrap.php';

use App\Database;
use App\Http\Guard;
use App\Http\Request;
use App\Http\Response;
use App\Repositories\UserRepository;
use App\Services\AuthService;

Guard::method('POST');
Guard::requireCsrf();

$user = (new AuthService(new UserRepository(Database::connection())))->signup(Request::json());
Response::created($user->toArray());
