<?php
declare(strict_types=1);

namespace Tests\Integration;

/**
 * SCRUM-92: GET api/reports/weekly.php over HTTP. PHP's built-in server runs the real endpoint
 * against the test database (the DB settings reach it through an auto-prepended Env load).
 */
final class WeeklyReportApiTest extends DatabaseTestCase
{
    /** @var resource|null */
    private $server = null;
    private int $port = 0;
    private string $envFile = '';
    private string $prepend = '';
    private string $cookie = '';

    protected function setUp(): void
    {
        $pdo = $this->pdo();
        foreach (['energy_readings', 'alerts', 'savings_runs', 'login_attempts'] as $table) {
            $pdo->exec("DELETE FROM $table");
        }
        $device = (int) $pdo->query('SELECT id FROM devices ORDER BY id LIMIT 1')->fetchColumn();
        $pdo->prepare('INSERT INTO energy_readings (device_id, watts, sim_time) VALUES (?, 6000, ?)')->execute([$device, '2026-12-22 10:00:00']);
        $this->rollUpReadings();
        $pdo->exec("UPDATE users SET status = 'INACTIVE' WHERE role = 'USER' AND email <> 'uiu@ecosync.local'");
        $pdo->exec('DELETE FROM users WHERE email = "weekly-admin@test.local"');
        $pdo->prepare("INSERT INTO users (full_name, email, password_hash, role, status) VALUES ('Weekly Admin', 'weekly-admin@test.local', ?, 'USER', 'ACTIVE')")
            ->execute([password_hash('Weekly#Pass1', PASSWORD_DEFAULT)]);

        $socket = stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
        if ($socket === false) {
            self::markTestSkipped('Cannot pick a free port: ' . $errstr);
        }
        $name = (string) stream_socket_get_name($socket, false);
        $this->port = (int) substr($name, (int) strrpos($name, ':') + 1);
        fclose($socket);

        $root = dirname(__DIR__, 2);
        $this->envFile = (string) tempnam(sys_get_temp_dir(), 'ecoenv');
        file_put_contents($this->envFile, sprintf(
            "DB_HOST=%s\nDB_PORT=%s\nDB_NAME=%s\nDB_USER=%s\nDB_PASS=%s\n",
            getenv('TEST_DB_HOST'), getenv('TEST_DB_PORT'), getenv('TEST_DB_NAME'), getenv('TEST_DB_USER'), getenv('TEST_DB_PASS')
        ));
        $this->prepend = (string) tempnam(sys_get_temp_dir(), 'ecopre');
        file_put_contents($this->prepend, "<?php\nrequire_once " . var_export($root . '/src/Env.php', true)
            . ";\n\\App\\Env::load(" . var_export($this->envFile, true) . ");\n");

        $process = proc_open(
            [PHP_BINARY, '-d', 'auto_prepend_file=' . $this->prepend, '-S', "127.0.0.1:{$this->port}", '-t', $root . '/public'],
            array_fill(0, 3, ['file', PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null', 'w']),
            $pipes
        );
        if (!is_resource($process)) {
            self::markTestSkipped('Cannot start the PHP built-in server');
        }
        $this->server = $process;
        for ($i = 0; $i < 50; $i++) {
            $c = @fsockopen('127.0.0.1', $this->port);
            if ($c !== false) {
                fclose($c);
                $this->cookie = '';
                return;
            }
            usleep(100_000);
        }
        self::markTestSkipped('PHP built-in server did not start');
    }

    protected function tearDown(): void
    {
        if ($this->server !== null) {
            proc_terminate($this->server);
            proc_close($this->server);
        }
        foreach ([$this->envFile, $this->prepend] as $file) {
            if ($file !== '' && is_file($file)) {
                unlink($file);
            }
        }
    }

    /** @return array{int, string, array<string, mixed>} status, headers, decoded body */
    private function call(string $method, string $path, ?array $json = null, string $csrf = ''): array
    {
        $header = "Content-Type: application/json\r\n";
        if ($this->cookie !== '') {
            $header .= "Cookie: {$this->cookie}\r\n";
        }
        if ($csrf !== '') {
            $header .= "X-CSRF-Token: $csrf\r\n";
        }
        $context = stream_context_create(['http' => [
            'method' => $method, 'header' => $header, 'ignore_errors' => true, 'timeout' => 15,
            'content' => $json === null ? '' : json_encode($json),
        ]]);
        $body = (string) file_get_contents("http://127.0.0.1:{$this->port}/$path", false, $context);
        $headers = (function_exists('http_get_last_response_headers') ? http_get_last_response_headers() : ($http_response_header ?? null)) ?? [];
        foreach ($headers as $h) {
            if (preg_match('/^Set-Cookie:\s*(ecosync_session=[^;]+)/i', $h, $m)) {
                $this->cookie = $m[1];
            }
        }
        preg_match('/\s(\d{3})\s/', $headers[0] ?? '', $m);
        return [(int) ($m[1] ?? 0), implode("\n", $headers), json_decode($body, true) ?? []];
    }

    private function logIn(string $email, string $password): void
    {
        [, , $me] = $this->call('GET', 'api/auth/me.php');
        [$status] = $this->call('POST', 'api/auth/login.php', ['email' => $email, 'password' => $password], $me['data']['csrf_token']);
        self::assertSame(200, $status, 'login');
    }

    public function testLoggedOutIs401(): void
    {
        [$status, , $body] = $this->call('GET', 'api/reports/weekly.php?week=2026-W52');
        self::assertSame(401, $status);
        self::assertFalse($body['ok']);
    }

    public function testOtherMethodsAre405(): void
    {
        $this->logIn('weekly-admin@test.local', 'Weekly#Pass1');
        foreach (['POST', 'PUT', 'DELETE', 'PATCH'] as $method) {
            [$status, $headers] = $this->call($method, 'api/reports/weekly.php?week=2026-W52', []);
            self::assertSame(405, $status, $method);
            self::assertStringContainsString('Allow: GET', $headers);
        }
    }

    public function testBadWeekIs400(): void
    {
        $this->logIn('weekly-admin@test.local', 'Weekly#Pass1');
        foreach (['2026-W54', 'x', '2026-12', rawurlencode("2026-W05' OR '1'='1")] as $week) {
            [$status, , $body] = $this->call('GET', "api/reports/weekly.php?week=$week");
            self::assertSame(400, $status, $week);
            self::assertFalse($body['ok']);
        }
    }

    /** CR-002: a report covers the viewer's own Spaces; the reading is of a UIU device. */
    public function testAUserGetsTheReportOfTheirOwnSpacesOnly(): void
    {
        $this->logIn('weekly-admin@test.local', 'Weekly#Pass1');
        [$status, , $body] = $this->call('GET', 'api/reports/weekly.php?week=2026-W52');
        self::assertSame(200, $status);
        self::assertSame(0.0, (float) $body['data']['totals']['kwh'], 'a User who owns no Space sees no UIU energy');
        self::assertSame([], $body['data']['by_device']);
    }

    public function testTheUiuAccountGetsItsReport(): void
    {
        $this->logIn('uiu@ecosync.local', 'EcoSync@2026');
        [$status, , $body] = $this->call('GET', 'api/reports/weekly.php?week=2026-W52');
        self::assertSame(200, $status);
        self::assertTrue($body['ok']);
        self::assertSame('2026-W52', $body['data']['week']);
        self::assertEqualsWithDelta(0.1, $body['data']['totals']['kwh'], 0.0005);
        self::assertCount(7, $body['data']['days']);
    }

    public function testAnAccountManagerIsRefused(): void
    {
        $this->logIn('superadmin@ecosync.local', 'EcoSync@2026');
        [$status] = $this->call('GET', 'api/reports/weekly.php?week=2026-W52');
        self::assertSame(403, $status, 'CR-002: the Super Admin manages accounts, not Spaces');
    }

    public function testTheUiuAccountGetsTheDefaultWeek(): void
    {
        $this->logIn('uiu@ecosync.local', 'EcoSync@2026');
        [$status, , $body] = $this->call('GET', 'api/reports/weekly.php');
        self::assertSame(200, $status);
        self::assertSame('2026-W52', $body['data']['week']); // seeded sim_time is 21 Dec 2026
    }
}
