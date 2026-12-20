<?php
declare(strict_types=1);

// POST: one reading from a real sensor (CR-001, SCRUM-99). No session, no CSRF: the sensor's own
// key authenticates it, sent as "Authorization: Bearer esk_..." or, where a server strips that
// header, as "X-Sensor-Key: esk_...". Device key: {"device", "watts", "at"?}; zone key: {"zone",
// "occupied"?, "at"?, "temperature_c"?, "co2_ppm"?, "pm25"?} (SCRUM-123: at least one value). 400 bad input, 401 wrong key, 413 body over 2 KB, 429 over 60 a minute.
require __DIR__ . '/../../src/bootstrap.php';

use App\Database;
use App\Exceptions\ValidationException;
use App\Http\Guard;
use App\Http\Response;
use App\Repositories\ClimateRepository;
use App\Repositories\SensorRepository;
use App\Services\SensorService;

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
$service = new SensorService(new SensorRepository($pdo), new ClimateRepository($pdo));
Response::ok($service->record($authorization, $input, new DateTimeImmutable()));
