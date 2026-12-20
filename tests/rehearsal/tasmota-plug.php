<?php
declare(strict_types=1);

// A stand-in for a Tasmota smart plug (SCRUM-114), for rehearsing without hardware.
// It speaks the same MQTT as a real plug set up as in docs/real-devices.md:
//   listens on   cmnd/ecosync-<id>/POWER   (ON or OFF, as EcoSync's MqttDriver sends)
//   answers on   stat/ecosync-<id>/POWER   (the new state, as Tasmota does)
//   reports on   ecosync/<device>/watts    {"ENERGY":{"Power":W}} every --every seconds
//                                          (what a Tasmota rule on Energy#Power sends; 0 W when off)
// Usage: php tests/rehearsal/tasmota-plug.php --id=2 --device=Lights-301 --watts=240 [--port=1883] [--every=5]
// It prints one line per command it obeys, so a rehearsal can check what the "plug" did.

if (PHP_SAPI !== 'cli') {
    exit(1);
}
$opt = getopt('', ['id:', 'device:', 'watts:', 'port::', 'host::', 'every::', 'state::']);
$id = (int) ($opt['id'] ?? 0);
$device = (string) ($opt['device'] ?? '');
$watts = (float) ($opt['watts'] ?? 0);
$host = (string) ($opt['host'] ?? '127.0.0.1');
$port = (string) ($opt['port'] ?? '1883');
$every = max(1, (int) ($opt['every'] ?? 5));
$state = strtoupper((string) ($opt['state'] ?? 'ON')) === 'OFF' ? 'OFF' : 'ON';
if ($id < 1 || preg_match('/^[A-Za-z0-9 _.-]{1,100}$/', $device) !== 1 || $watts <= 0) {
    fwrite(STDERR, "Usage: --id=<device id> --device=<device name> --watts=<rated W>\n");
    exit(2);
}

$topic = "ecosync-$id";
$sub = proc_open(['mosquitto_sub', '-h', $host, '-p', $port, '-t', "cmnd/$topic/POWER", '-i', "plug-$topic-" . getmypid()],
    [0 => ['file', '/dev/null', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
if (!is_resource($sub)) {
    fwrite(STDERR, "Cannot start mosquitto_sub\n");
    exit(1);
}
stream_set_blocking($pipes[1], false);

$publish = static function (string $t, string $message) use ($host, $port): void {
    $p = proc_open(['mosquitto_pub', '-h', $host, '-p', $port, '-t', $t, '-m', $message],
        [0 => ['file', '/dev/null', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $unused);
    if (is_resource($p)) {
        proc_close($p);
    }
};

echo date('H:i:s') . " plug $topic ($device, $watts W) ready, $state\n";
$next = 0;
while (true) {
    $read = [$pipes[1]];
    $write = $except = null;
    if (stream_select($read, $write, $except, 1) > 0) {
        while (($line = fgets($pipes[1])) !== false) {
            $command = strtoupper(trim($line));
            if ($command === 'ON' || $command === 'OFF') {
                $state = $command;
                $publish("stat/$topic/POWER", $state);
                echo date('H:i:s') . " POWER $state\n";
                $next = 0; // report the new power at once, as a plug's power monitor would
            }
        }
        if (feof($pipes[1])) {
            fwrite(STDERR, "mosquitto_sub stopped\n");
            exit(1);
        }
    }
    if (time() >= $next) {
        $power = $state === 'ON' ? $watts : 0;
        $publish("ecosync/$device/watts", json_encode(['ENERGY' => ['Power' => $power]]));
        $next = time() + $every;
    }
}
