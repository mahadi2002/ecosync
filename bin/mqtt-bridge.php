<?php
declare(strict_types=1);

// MQTT bridge (CR-001, SCRUM-100): stores the readings real sensors publish to the broker.
// Topics: ecosync/place-<id>/<device>/watts and ecosync/place-<id>/<room>/occupied (src/Devices/MqttReading.php);
// without place-<id>, the UIU building.
// It runs mosquitto_sub (mosquitto-clients) with an argument array, no shell, and reads its lines.
// The broker authenticates each sensor and its ACL lets it publish only to its own topics.
// While the database is away the readings wait in memory with their own time (src/Services/MqttInbox.php).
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
use App\Devices\MosquittoPublisher;
use App\Devices\MqttReading;
use App\Env;
use App\Repositories\SensorRepository;
use App\Services\MqttInbox;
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

$null = MosquittoPublisher::nullDevice();
$process = proc_open($command, [0 => ['file', $null, 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
if (!is_resource($process)) {
    fwrite(STDERR, "Cannot start mosquitto_sub: install mosquitto-clients\n");
    exit(1);
}

$inbox = new MqttInbox(
    static fn (): SensorService => new SensorService(new SensorRepository(Database::reconnect())),
    static function (string $line): void {
        echo date('c'), " $line\n";
    },
    static function (string $line): void {
        fwrite(STDERR, date('c') . " $line\n");
    },
);
stream_set_blocking($pipes[1], false);
$lines = 0;
while (!feof($pipes[1]) && ($max === 0 || $lines < $max)) {
    $read = [$pipes[1]];
    $write = $except = null;
    stream_select($read, $write, $except, 1); // wakes at least every second, to try the database again
    $lines += $inbox->receive((string) fread($pipes[1], 8192), new DateTimeImmutable());
    $inbox->flush(new DateTimeImmutable());
}
proc_terminate($process);
for ($i = 0; $inbox->waiting() > 0 && $i < 60; $i++) { // the database is away: a minute more for what is left
    sleep(1);
    $inbox->flush(new DateTimeImmutable());
}
if ($inbox->waiting() > 0) {
    fwrite(STDERR, date('c') . " stopping with {$inbox->waiting()} readings not stored\n");
}
fwrite(STDERR, (string) stream_get_contents($pipes[2]));
proc_close($process);
exit($max > 0 && $lines >= $max ? 0 : 1); // mosquitto_sub stopped: let systemd restart the bridge
