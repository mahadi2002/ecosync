<?php
declare(strict_types=1);

require __DIR__ . '/../../src/bootstrap.php';

use App\Exceptions\ForbiddenException;
use App\Http\Guard;
use App\Http\Request;
use App\Http\Response;
use App\Services\DemoAccountService;
use App\Services\SiteService;
use App\Services\SolarService;

// SCRUM-110. GET: every site with its floors and units, for anyone logged in.
// POST {name, type}: any active user creates a site. PUT ?id=N {name, type?}: rename.
// DELETE ?id=N: only an empty site. PUT and DELETE: the site's creator or the Super Admin.
// PATCH ?id=N {solar_kw?, battery_kwh?}: rooftop solar size and battery (SCRUM-124); same people.
Guard::method('GET', 'POST', 'PUT', 'PATCH', 'DELETE');
$user = Guard::requireUserAccount(Guard::requireLogin());

$service = new SiteService();
$method = Request::method();

if ($method === 'GET') {
    Response::ok($service->tree($user));
}

Guard::requireCsrf();

if (DemoAccountService::isDemo($user)) {
    throw new ForbiddenException('The demo account cannot add or change sites');
}

if ($method === 'POST') {
    Response::created($service->createSite(Request::json(), $user));
}

$id = Request::queryId();

if ($method === 'PUT') {
    Response::ok($service->updateSite($id, Request::json(), $user));
}

if ($method === 'PATCH') {
    Response::ok(SolarService::create()->updateSettings($id, Request::json(), $user));
}

$service->deleteSite($id, $user);
Response::ok(['deleted' => true, 'id' => $id]);
