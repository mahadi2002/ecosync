<?php
declare(strict_types=1);

require __DIR__ . '/../../src/bootstrap.php';

use App\Exceptions\ValidationException;
use App\Http\Guard;
use App\Http\Request;
use App\Http\Response;
use App\Services\DeviceService;

Guard::method('GET', 'POST', 'PUT', 'DELETE');
$user = Guard::requireLogin();

$service = new DeviceService();
$method = Request::method();

if ($method === 'GET') {
    $zoneId = null;
    if (isset($_GET['zone_id']) && $_GET['zone_id'] !== '') {
        $rawZoneId = (string) $_GET['zone_id'];
        if (!ctype_digit($rawZoneId) || (int) $rawZoneId <= 0) {
            throw new ValidationException('A valid zone_id filter is required.');
        }
        $zoneId = (int) $rawZoneId;
    }

    Response::ok($service->list($zoneId));
}

Guard::requireCsrf();

if ($method === 'POST') {
    $input = Request::json();
    $device = $service->create($input, $user);
    Response::created($device);
}

$rawId = $_GET['id'] ?? '';
if (!ctype_digit((string) $rawId) || (int) $rawId <= 0) {
    throw new ValidationException('A valid device id is required.');
}
$id = (int) $rawId;

if ($method === 'PUT') {
    $input = Request::json();
    $device = $service->update($id, $input, $user);
    Response::ok($device);
}

if ($method === 'DELETE') {
    Guard::requireRole($user, 'SUPER_ADMIN');
    $service->delete($id);
    Response::ok(['deleted' => true, 'id' => $id]);
}
