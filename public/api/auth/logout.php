<?php
declare(strict_types=1);

// POST: end the session (FR-02).
require __DIR__ . '/../../../src/bootstrap.php';

use App\Http\Guard;
use App\Http\Response;
use App\Http\Session;

Guard::method('POST');
Guard::requireLogin();
Guard::requireCsrf();

Session::logOut();
Response::ok(['csrf_token' => Session::csrfToken()]);
