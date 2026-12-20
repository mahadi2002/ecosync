<?php
declare(strict_types=1);

// POST: one reading from a site's solar inverter (SCRUM-124). Authenticated like api/readings.php:
// no session, no CSRF, the sensor key of any device or room in that site, sent as
// "Authorization: Bearer esk_..." or "X-Sensor-Key: esk_...". Body {"site", "watts", "at"?}.
// 400 bad input, 401 wrong key or site, 413 body over 2 KB, 429 over 60 a minute per key.
require __DIR__ . '/../../src/bootstrap.php';

use App\Database;
use App\Exceptions\ValidationException;
use App\Http\Guard;
use App\Http\Response;
use App\Repositories\SensorRepository;
use App\Services\SensorService;
use App\Services\SolarService;

Guard::method('POST');

$raw = (string) stream_get_contents(fopen('php://input', 'rb'), 2049);
if (strlen($raw) > 2048) {
    Response::error(413, 'A reading is at most 2 KB');
}
$input = json_decode($raw, true);
if (!is_array($input)) {
    throw new ValidationException('Send the reading as a JSON object');
}
$authorization = (string) ($_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
if ($authorization === '' && isset($_SERVER['HTTP_X_SENSOR_KEY'])) {
    $authorization = 'Bearer ' . (string) $_SERVER['HTTP_X_SENSOR_KEY'];
}

$pdo = Database::connection();
Response::ok(SolarService::create($pdo)->recordReading(new SensorService(new SensorRepository($pdo)), $authorization, $input, new DateTimeImmutable()));
