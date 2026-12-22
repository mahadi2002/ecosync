<?php
declare(strict_types=1);

require __DIR__ . '/../../src/bootstrap.php';

use App\Exceptions\ForbiddenException;
use App\Http\Guard;
use App\Http\Request;
use App\Http\Response;
use App\Services\DemoAccountService;
use App\Services\SiteService;

// SCRUM-110. The floors of a site; GET api/sites.php lists them.
// POST {site_id, label, sort_order?}. PUT ?id=N {label?, sort_order?}. DELETE ?id=N: only a floor without units.
// All of them: the site's creator or the Super Admin.
Guard::method('POST', 'PUT', 'DELETE');
$user = Guard::requireUserAccount(Guard::requireLogin());
Guard::requireCsrf();

if (DemoAccountService::isDemo($user)) {
    throw new ForbiddenException('The demo account cannot add or change floors');
}

$service = new SiteService();
$method = Request::method();

if ($method === 'POST') {
    Response::created($service->createFloor(Request::json(), $user));
}

$id = Request::queryId();

if ($method === 'PUT') {
    Response::ok($service->updateFloor($id, Request::json(), $user));
}

$service->deleteFloor($id, $user);
Response::ok(['deleted' => true, 'id' => $id]);
