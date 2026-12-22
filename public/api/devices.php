<?php
declare(strict_types=1);

require __DIR__ . '/../../src/bootstrap.php';

use App\Database;
use App\Exceptions\ValidationException;
use App\Exceptions\ForbiddenException;
use App\Http\Guard;
use App\Http\Request;
use App\Http\Response;
use App\Http\TextInput;
use App\Services\DemoAccountService;
use App\Services\DeviceService;
use App\Services\SpaceScope;

Guard::method('GET', 'POST', 'PUT', 'DELETE');
$user = Guard::requireUserAccount(Guard::requireLogin());

$service = new DeviceService();
$method = Request::method();

if ($method === 'GET') {
    $zoneId = null;
    if (isset($_GET['zone_id']) && $_GET['zone_id'] !== '') {
        $rawZoneId = TextInput::get($_GET, 'zone_id');
        if (!ctype_digit($rawZoneId) || (int) $rawZoneId <= 0) {
            throw new ValidationException('A valid zone_id filter is required.');
        }
        $zoneId = (int) $rawZoneId;
    }

    Response::ok($service->list($zoneId, SpaceScope::of($user, Database::connection()))); // CR-002
}

Guard::requireCsrf();

// CR-001: the public demo account watches and switches; it cannot add or change the floor.
if (DemoAccountService::isDemo($user)) {
    throw new ForbiddenException('The demo account cannot add or change zones and devices');
}

if ($method === 'POST') {
    $input = Request::json();
    $device = $service->create($input, $user);
    Response::created($device);
}

$id = Request::queryId();

if ($method === 'PUT') {
    $input = Request::json();
    $device = $service->update($id, $input, $user);
    Response::ok($device);
}

if ($method === 'DELETE') {
    // Default site: Super Admin only, as before. Another site: also its creator (SCRUM-112).
    $service->delete($id, $user);
    Response::ok(['deleted' => true, 'id' => $id]);
}
