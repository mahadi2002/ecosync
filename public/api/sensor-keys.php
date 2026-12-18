<?php
declare(strict_types=1);

// Sensor keys (CR-001, SCRUM-99). Super Admin only.
// GET: every key, without its secret. POST {"device": name} or {"zone": name}: a new key, shown once.
// DELETE ?id=N: revoke a key; the sensor gets 401 from then on.
require __DIR__ . '/../../src/bootstrap.php';

use App\Database;
use App\Http\Guard;
use App\Http\Request;
use App\Http\Response;
use App\Models\User;
use App\Repositories\SensorRepository;
use App\Services\SensorService;

Guard::method('GET', 'POST', 'DELETE');
$user = Guard::requireLogin();
Guard::requireRole($user, User::SUPER_ADMIN);

$service = new SensorService(new SensorRepository(Database::connection()));
$method = Request::method();

if ($method === 'GET') {
    Response::ok($service->listKeys());
}

Guard::requireCsrf();

if ($method === 'POST') {
    Response::created($service->createKey(Request::json()));
}

$id = Request::queryId();
$service->revokeKey($id, new DateTimeImmutable());
Response::ok(['revoked' => true, 'id' => $id]);
