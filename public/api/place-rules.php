<?php
declare(strict_types=1);

// The rules of the user's own places (the UIU building's are in rules.php).
//   GET                                  each place with its rules, rooms and devices, and the Admins' suggestions
//   POST  {site_id, suggested_id}        add a suggestion
//   POST  {site_id, name, ...}           add a rule of their own
//   PATCH ?id=N {any field}              change it, or switch it on or off
//   DELETE ?id=N                         remove it
// Only the owner of the place (404 for anybody else), CSRF.
require __DIR__ . '/../../src/bootstrap.php';

use App\Database;
use App\Http\Guard;
use App\Http\Request;
use App\Http\Response;
use App\Services\PlaceRuleService;

Guard::method('GET', 'POST', 'PATCH', 'DELETE');
$user = Guard::requireUserAccount(Guard::requireLogin());
$service = PlaceRuleService::create(Database::connection());

if (Request::method() === 'GET') {
    Response::ok($service->overview($user));
}
Guard::requireCsrf();
if (Request::method() === 'POST') {
    Response::created($service->add(Request::json(), $user));
}
if (Request::method() === 'PATCH') {
    Response::ok($service->change(Request::queryId(), Request::json(), $user));
}
$service->remove(Request::queryId(), $user);
Response::ok(['removed' => true]);
