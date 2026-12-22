<?php
declare(strict_types=1);

require __DIR__ . '/../../src/bootstrap.php';

use App\Exceptions\ForbiddenException;
use App\Http\Guard;
use App\Http\Request;
use App\Http\Response;
use App\Services\DemoAccountService;
use App\Services\SiteService;

// SCRUM-110. The units of a floor (an office, a flat, a shop); GET api/sites.php lists them.
// POST {floor_id, name, type?}. PUT ?id=N {name?, type?}. DELETE ?id=N: only a unit without rooms.
// All of them: the site's creator or the Super Admin.
Guard::method('POST', 'PUT', 'DELETE');
$user = Guard::requireUserAccount(Guard::requireLogin());
Guard::requireCsrf();

if (DemoAccountService::isDemo($user)) {
    throw new ForbiddenException('The demo account cannot add or change units');
}

$service = new SiteService();
$method = Request::method();

if ($method === 'POST') {
    Response::created($service->createUnit(Request::json(), $user));
}

$id = Request::queryId();

if ($method === 'PUT') {
    Response::ok($service->updateUnit($id, Request::json(), $user));
}

$service->deleteUnit($id, $user);
Response::ok(['deleted' => true, 'id' => $id]);
