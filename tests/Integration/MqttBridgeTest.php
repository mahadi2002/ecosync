<?php
declare(strict_types=1);

namespace Tests\Integration;

/**
 * SCRUM-100: bin/mqtt-bridge.php against a real local Mosquitto broker. Skipped where mosquitto
 * is not installed (the CI runner); runs on a machine with mosquitto and mosquitto-clients.
 */
final class MqttBridgeTest extends DatabaseTestCase
{
    /** @var list<resource> */
    private array $processes = [];
    private string $prepend = '';
    private string $envFile = '';

    protected function tearDown(): void
    {
        foreach ($this->processes as $p) {
            proc_terminate($p);
            proc_close($p);
        }
        foreach ([$this->prepend, $this->envFile] as $f) {
            if ($f !== '' && is_file($f)) {
                unlink($f);
            }
        }
    }

    private static function which(string $binary): ?string
    {
        foreach (['/usr/sbin', '/usr/bin', '/usr/local/sbin', '/usr/local/bin'] as $dir) {
            if (is_executable("$dir/$binary")) {
                return "$dir/$binary";
            }
        }
        return null;
    }

    public function testStoresWhatSensorsPublishAndDropsTheRest(): void
    {
        $broker = self::which('mosquitto');
        $pub = self::which('mosquitto_pub');
        if ($broker === null || $pub === null || self::which('mosquitto_sub') === null) {
            self::markTestSkipped('mosquitto and mosquitto-clients are not installed');
        }
        $pdo = $this->pdo();
        $pdo->exec('DELETE FROM energy_readings');
        $pdo->exec("DELETE FROM occupancy_log WHERE source = 'SENSOR'");

        $socket = stream_socket_server('tcp://127.0.0.1:0');
        self::assertNotFalse($socket);
        $name = (string) stream_socket_get_name($socket, false);
        $port = (int) substr($name, (int) strrpos($name, ':') + 1);
        fclose($socket);
        $null = [0 => ['file', '/dev/null', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']];
        $this->processes[] = proc_open([$broker, '-p', (string) $port], $null, $pipes);
        usleep(400_000);

        $root = dirname(__DIR__, 2);
        $this->envFile = (string) tempnam(sys_get_temp_dir(), 'ecoenv');
        file_put_contents($this->envFile, sprintf(
            "DB_HOST=%s\nDB_PORT=%s\nDB_NAME=%s\nDB_USER=%s\nDB_PASS=%s\nMQTT_HOST=127.0.0.1\nMQTT_PORT=%d\n",
            getenv('TEST_DB_HOST'), getenv('TEST_DB_PORT'), getenv('TEST_DB_NAME'), getenv('TEST_DB_USER'), getenv('TEST_DB_PASS'), $port
        ));
        $this->prepend = (string) tempnam(sys_get_temp_dir(), 'ecopre');
        file_put_contents($this->prepend, "<?php\nrequire_once " . var_export($root . '/src/Env.php', true)
            . ";\n\\App\\Env::load(" . var_export($this->envFile, true) . ");\n");
        $bridge = proc_open(
            [PHP_BINARY, '-d', 'auto_prepend_file=' . $this->prepend, $root . '/bin/mqtt-bridge.php', '--max=5'],
            [0 => ['file', '/dev/null', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $bridgePipes
        );
        self::assertIsResource($bridge);
        $this->processes[] = $bridge;
        usleep(800_000); // let mosquitto_sub subscribe

        $pdo->exec("INSERT INTO sites (name, type) VALUES ('Bridge home', 'HOME')");
        $home = (int) $pdo->lastInsertId();
        $pdo->exec("INSERT INTO zones (site_id, name, floor, type, qr_token) VALUES ($home, 'Room 302', '1', 'HOME_ROOM', MD5(RAND()))");
        $pdo->exec("INSERT INTO devices (zone_id, name, category, rated_watt) VALUES ({$pdo->lastInsertId()}, 'AC-301', 'HVAC', 1000)");
        foreach ([["ecosync/place-$home/AC-301/watts", '700'], ["ecosync/place-$home/Room 302/occupied", 'OFF'], ['ecosync/AC-301/watts', '1480'], ['ecosync/AC-301/watts', 'garbage'], ['ecosync/Room 302/occupied', 'ON']] as [$topic, $message]) {
            $p = proc_open([$pub, '-h', '127.0.0.1', '-p', (string) $port, '-q', '1', '-t', $topic, '-m', $message], $null, $ignored);
            proc_close($p);
        }
        $deadline = microtime(true) + 10;
        while (proc_get_status($bridge)['running'] && microtime(true) < $deadline) {
            usleep(100_000);
        }
        $out = (string) stream_get_contents($bridgePipes[1]);
        $err = (string) stream_get_contents($bridgePipes[2]);

        self::assertStringContainsString('stored AC-301', $out, $err);
        self::assertStringContainsString('dropped: ecosync/AC-301/watts garbage', $err);
        self::assertEqualsWithDelta(1480.0, (float) $pdo->query(
            "SELECT r.watts FROM energy_readings r JOIN devices d ON d.id = r.device_id WHERE d.name = 'AC-301' AND d.zone_id IN (SELECT id FROM zones WHERE site_id <> $home)"
        )->fetchColumn(), 0.001);
        self::assertEqualsWithDelta(700.0, (float) $pdo->query(
            "SELECT r.watts FROM energy_readings r JOIN devices d ON d.id = r.device_id JOIN zones z ON z.id = d.zone_id WHERE z.site_id = $home"
        )->fetchColumn(), 0.001);
        self::assertSame(1, (int) $pdo->query(
            "SELECT o.occupied FROM occupancy_log o JOIN zones z ON z.id = o.zone_id WHERE z.name = 'Room 302' AND z.site_id <> $home AND o.source = 'SENSOR'"
        )->fetchColumn());
        self::assertNotNull($pdo->query("SELECT sensor_seen_at FROM devices WHERE name = 'AC-301'")->fetchColumn());
    }
}
