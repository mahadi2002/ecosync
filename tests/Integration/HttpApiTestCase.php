<?php
declare(strict_types=1);

namespace Tests\Integration;

/**
 * Base for tests that call the real API files over HTTP (CR-001). PHP's built-in server runs
 * public/ against the test database: the DB settings, plus any extra .env lines a test gives
 * in extraEnv(), reach it through an auto-prepended Env load, loaded before the app's own .env.
 */
abstract class HttpApiTestCase extends DatabaseTestCase
{
    /** Where the server's output goes: nowhere (NUL on Windows, so the tests run there too). */
    private const NULL_DEVICE = PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';

    /** @var resource|null */
    private $server = null;
    protected int $port = 0;
    private string $envFile = '';
    private string $prepend = '';
    protected string $cookie = '';

    /** Extra KEY=value lines for the server's environment, for example APP_MODE=live. */
    protected function extraEnv(): string
    {
        return '';
    }

    protected function startServer(): void
    {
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
            "DB_HOST=%s\nDB_PORT=%s\nDB_NAME=%s\nDB_USER=%s\nDB_PASS=%s\n%s",
            getenv('TEST_DB_HOST'), getenv('TEST_DB_PORT'), getenv('TEST_DB_NAME'), getenv('TEST_DB_USER'), getenv('TEST_DB_PASS'),
            $this->extraEnv()
        ));
        $this->prepend = (string) tempnam(sys_get_temp_dir(), 'ecopre');
        file_put_contents($this->prepend, "<?php\nrequire_once " . var_export($root . '/src/Env.php', true)
            . ";\n\\App\\Env::load(" . var_export($this->envFile, true) . ");\n");

        $process = proc_open(
            [PHP_BINARY, '-d', 'auto_prepend_file=' . $this->prepend, '-S', "127.0.0.1:{$this->port}", '-t', $root . '/public'],
            [0 => ['file', self::NULL_DEVICE, 'r'], 1 => ['file', self::NULL_DEVICE, 'w'], 2 => ['file', self::NULL_DEVICE, 'w']],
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
            $this->server = null;
        }
        foreach ([$this->envFile, $this->prepend] as $file) {
            if ($file !== '' && is_file($file)) {
                unlink($file);
            }
        }
    }

    /**
     * @param array<string, string> $headers extra request headers
     * @return array{int, string, array<string, mixed>} status, headers, decoded body
     */
    protected function call(string $method, string $path, mixed $json = null, string $csrf = '', array $headers = []): array
    {
        $header = "Content-Type: application/json\r\n";
        if ($this->cookie !== '') {
            $header .= "Cookie: {$this->cookie}\r\n";
        }
        if ($csrf !== '') {
            $header .= "X-CSRF-Token: $csrf\r\n";
        }
        foreach ($headers as $name => $value) {
            $header .= "$name: $value\r\n";
        }
        $context = stream_context_create(['http' => [
            'method' => $method, 'header' => $header, 'ignore_errors' => true, 'timeout' => 15,
            'content' => $json === null ? '' : (is_string($json) ? $json : json_encode($json)),
        ]]);
        $body = (string) file_get_contents("http://127.0.0.1:{$this->port}/$path", false, $context);
        $responseHeaders = (function_exists('http_get_last_response_headers') ? http_get_last_response_headers() : ($http_response_header ?? null)) ?? [];
        foreach ($responseHeaders as $h) {
            if (preg_match('/^Set-Cookie:\s*(ecosync_session=[^;]+)/i', $h, $m)) {
                $this->cookie = $m[1];
            }
        }
        preg_match('/\s(\d{3})\s/', $responseHeaders[0] ?? '', $m);
        return [(int) ($m[1] ?? 0), implode("\n", $responseHeaders), json_decode($body, true) ?? []];
    }

    protected function csrf(): string
    {
        [, , $me] = $this->call('GET', 'api/auth/me.php');
        return (string) $me['data']['csrf_token'];
    }

    protected function logIn(string $email, string $password): string
    {
        [$status] = $this->call('POST', 'api/auth/login.php', ['email' => $email, 'password' => $password], $this->csrf());
        self::assertSame(200, $status, 'login');
        return $this->csrf();
    }

    /** An active ordinary User account (CR-002) that owns no Space. */
    protected function addUser(string $email, string $password): void
    {
        $pdo = $this->pdo();
        $pdo->prepare('DELETE FROM users WHERE email = ?')->execute([$email]);
        $pdo->prepare("INSERT INTO users (full_name, email, password_hash, role, status) VALUES ('Test Operator', ?, ?, 'USER', 'ACTIVE')")
            ->execute([$email, password_hash($password, PASSWORD_DEFAULT)]);
    }
}
