<?php
declare(strict_types=1);

// The rules the Admins suggest to every user. GET, POST {name, condition_key, action_key, priority, grace_minutes, offered},
// PATCH ?id=N {any of them}, DELETE ?id=N. Super Admin and Admins only, CSRF. It holds no user's data, and a change here
// touches no rule that a user already added.
require __DIR__ . '/../../src/bootstrap.php';

use App\Database;
use App\Http\Guard;
use App\Http\Request;
use App\Http\Response;
use App\Models\User;
use App\Services\PlaceRuleService;

Guard::method('GET', 'POST', 'PATCH', 'DELETE');
Guard::requireRole(Guard::requireLogin(), User::SUPER_ADMIN, User::ADMIN);
$service = PlaceRuleService::create(Database::connection());

if (Request::method() === 'GET') {
    Response::ok($service->suggestions());
}
Guard::requireCsrf();
if (Request::method() === 'POST') {
    Response::created($service->saveSuggestion(null, Request::json()));
}
if (Request::method() === 'PATCH') {
    Response::ok($service->saveSuggestion(Request::queryId(), Request::json()));
}
$service->removeSuggestion(Request::queryId());
Response::ok(['removed' => true]);
