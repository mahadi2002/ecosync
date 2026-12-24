<?php
declare(strict_types=1);

require __DIR__ . '/../../src/bootstrap.php';

use App\Http\Guard;
use App\Http\Request;
use App\Http\Response;
use App\Services\RuleService;

// CR-002: the rules are the UIU building's (another Space only borrows them, when its owner switches them on), so only the building operator, the
// owner of the UIU Space, reads and changes them (writes checked again in RuleService). Everyone else: 403.
// PATCH ?id=N takes {enabled} and/or {priority}. No DELETE: rules the log points at stay.
Guard::method('GET', 'POST', 'PUT', 'PATCH');
$user = Guard::requireLogin();
Guard::requireOperator($user);

$service = new RuleService();
$method = Request::method();

if ($method === 'GET') {
    Response::ok($service->list());
}

Guard::requireCsrf();
$input = Request::json();

if ($method === 'POST') {
    Response::created($service->create($input, $user));
}

$id = Request::queryId();

if ($method === 'PUT') {
    Response::ok($service->update($id, $input, $user));
}

// PATCH
if (!array_key_exists('enabled', $input) && !array_key_exists('priority', $input)) {
    Response::error(400, 'Send enabled and/or priority.');
}
$rule = null;
if (array_key_exists('enabled', $input)) {
    $rule = $service->setEnabled($id, $input['enabled'], $user);
}
if (array_key_exists('priority', $input)) {
    $rule = $service->setPriority($id, $input['priority'], $user);
}
Response::ok($rule);
