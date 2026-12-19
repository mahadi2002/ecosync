<?php
declare(strict_types=1);

require __DIR__ . '/../../src/bootstrap.php';

use App\Exceptions\ForbiddenException;
use App\Http\Guard;
use App\Http\Request;
use App\Http\Response;
use App\Services\DemoAccountService;
use App\Services\SetupService;

// SCRUM-112, the set-up wizard (setup.html).
// GET: whether this user still needs a set-up, the tariff for the estimate, the types and limits.
// POST {type, name, rooms | floors}: saves the place, its floors, units, rooms and appliances in one
// transaction and answers with what was created and the estimate. Any active user except the demo account.
Guard::method('GET', 'POST');
$user = Guard::requireLogin();

$service = new SetupService();

if (Request::method() === 'GET') {
    Response::ok($service->options($user));
}

Guard::requireCsrf();

if (DemoAccountService::isDemo($user)) {
    throw new ForbiddenException('The demo account cannot save a place. Sign up to save your own.');
}

Response::created($service->save(Request::json(), $user));
