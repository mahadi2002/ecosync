<?php
declare(strict_types=1);

// MQTT bridge (CR-001, SCRUM-100): stores the readings real sensors publish to the broker.
// Topics: ecosync/place-<id>/<device>/watts and ecosync/place-<id>/<room>/occupied (src/Devices/MqttReading.php);
// without place-<id>, the UIU building.
// It runs mosquitto_sub (mosquitto-clients) with an argument array, no shell, and reads its lines.
// The broker authenticates each sensor and its ACL lets it publish only to its own topics.
// On the server it runs under systemd (deploy/systemd/ecosync-mqtt-bridge.service), which restarts it.
//   php bin/mqtt-bridge.php            run until mosquitto_sub stops
//   php bin/mqtt-bridge.php --max=5    stop after 5 lines (tests)
// .env: MQTT_HOST, MQTT_PORT, and for a broker with logins MQTT_BRIDGE_USER, MQTT_BRIDGE_PASS,
// and for TLS MQTT_CAFILE.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/../src/bootstrap.php';

use App\Database;
use App\Devices\MqttReading;
use App\Env;
use App\Repositories\SensorRepository;
use App\Services\SensorService;

$max = 0;
foreach (array_slice($argv, 1) as $arg) {
    if (preg_match('/^--max=(\d+)$/', $arg, $m) === 1) {
        $max = (int) $m[1];
    }
}

$host = Env::get('MQTT_HOST', '127.0.0.1');
$port = (int) Env::get('MQTT_PORT', '1883');
if (preg_match('/^[A-Za-z0-9.-]{1,253}$/', $host) !== 1 || $host[0] === '-' || $port < 1 || $port > 65535) {
    fwrite(STDERR, "Invalid MQTT_HOST or MQTT_PORT\n");
    exit(2);
}
$command = ['mosquitto_sub', '-h', $host, '-p', (string) $port, '-v', '-q', '1', '-i', 'ecosync-bridge'];
if (Env::get('MQTT_BRIDGE_USER') !== '') {
    array_push($command, '-u', Env::get('MQTT_BRIDGE_USER'), '-P', Env::get('MQTT_BRIDGE_PASS'));
}
if (Env::get('MQTT_CAFILE') !== '') {
    array_push($command, '--cafile', Env::get('MQTT_CAFILE'));
}
foreach (MqttReading::TOPIC_FILTERS as $filter) {
    array_push($command, '-t', $filter);
}

$process = proc_open($command, [0 => ['file', '/dev/null', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
if (!is_resource($process)) {
    fwrite(STDERR, "Cannot start mosquitto_sub: install mosquitto-clients\n");
    exit(1);
}

$service = new SensorService(new SensorRepository(Database::connection()));
$lines = 0;
while (($line = fgets($pipes[1])) !== false) {
    $lines++;
    $reading = MqttReading::parse($line);
    if ($reading === null) {
        fwrite(STDERR, date('c') . ' dropped: ' . substr(trim($line), 0, 120) . "\n");
    } else {
        try {
            $stored = $service->recordFromBroker($reading['kind'], $reading['name'], $reading['value'], new DateTimeImmutable(), $reading['site_id']);
            echo date('c'), " stored {$stored['target']} at {$stored['stored_at']}\n";
        } catch (Throwable $e) {
            fwrite(STDERR, date('c') . ' refused ' . $reading['name'] . ': ' . $e->getMessage() . "\n");
        }
    }
    if ($max > 0 && $lines >= $max) {
        break;
    }
}
proc_terminate($process);
fwrite(STDERR, (string) stream_get_contents($pipes[2]));
proc_close($process);
exit($max > 0 && $lines >= $max ? 0 : 1); // mosquitto_sub stopped: let systemd restart the bridge
