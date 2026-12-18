<?php
declare(strict_types=1);

require __DIR__ . '/../../src/bootstrap.php';

use App\Exceptions\ForbiddenException;
use App\Http\Guard;
use App\Http\Request;
use App\Http\Response;
use App\Services\DemoAccountService;
use App\Services\ZoneService;

Guard::method('GET', 'POST', 'PUT', 'DELETE');
$user = Guard::requireLogin();

$service = new ZoneService();
$method = Request::method();

if ($method === 'GET') {
    Response::ok($service->list());
}

Guard::requireCsrf();

// CR-001: the public demo account watches and switches; it cannot add or change the floor.
if (DemoAccountService::isDemo($user)) {
    throw new ForbiddenException('The demo account cannot add or change zones and devices');
}

if ($method === 'POST') {
    $input = Request::json();
    $zone = $service->create($input);
    Response::created($zone);
}

$id = Request::queryId();

if ($method === 'PUT') {
    $input = Request::json();
    $zone = $service->update($id, $input);
    Response::ok($zone);
}

if ($method === 'DELETE') {
    Guard::requireRole($user, 'SUPER_ADMIN');
    $service->delete($id);
    Response::ok(['deleted' => true, 'id' => $id]);
}
