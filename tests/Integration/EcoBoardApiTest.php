<?php
declare(strict_types=1);

namespace Tests\Integration;

use PHPUnit\Framework\TestCase;

/**
 * SCRUM-39: the public endpoint refuses what it should. Both refusals happen before the
 * database is touched, so this runs PHP's built-in server and needs no database.
 */
final class EcoBoardApiTest extends TestCase
{
    /** @var resource|null */
    private $server = null;
    private int $port = 0;

    protected function setUp(): void
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
        if ($socket === false) {
            self::markTestSkipped('Cannot pick a free port: ' . $errstr);
        }
        $name = (string) stream_socket_get_name($socket, false);
        $this->port = (int) substr($name, (int) strrpos($name, ':') + 1);
        fclose($socket);

        $root = dirname(__DIR__, 2) . '/public';
        $null = PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';
        $process = proc_open(
            [PHP_BINARY, '-S', "127.0.0.1:{$this->port}", '-t', $root],
            [0 => ['file', $null, 'r'], 1 => ['file', $null, 'w'], 2 => ['file', $null, 'w']],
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
    }

    /** @return array{int, string, string} status, headers, body */
    private function call(string $method, string $query = ''): array
    {
        $context = stream_context_create(['http' => ['method' => $method, 'header' => 'Content-Type: application/json', 'ignore_errors' => true, 'timeout' => 10, 'content' => $method === 'GET' ? '' : '{}']]);
        $body = (string) file_get_contents("http://127.0.0.1:{$this->port}/api/public/ecoboard.php$query", false, $context);
        $headers = (function_exists('http_get_last_response_headers') ? http_get_last_response_headers() : ($http_response_header ?? null)) ?? [];
        preg_match('/\s(\d{3})\s/', $headers[0] ?? '', $m);
        return [(int) ($m[1] ?? 0), implode("\n", $headers), $body];
    }

    public function testNonGetIsRefusedWith405(): void
    {
        foreach (['POST', 'PUT', 'DELETE', 'PATCH'] as $method) {
            [$status, $headers, $body] = $this->call($method);
            self::assertSame(405, $status, $method);
            self::assertStringContainsString('Allow: GET', $headers);
            self::assertFalse(json_decode($body, true)['ok']);
        }
    }

    public function testQueryParametersAreRefusedWith400(): void
    {
        [$status, , $body] = $this->call('GET', '?zone=1');
        self::assertSame(400, $status);
        self::assertFalse(json_decode($body, true)['ok']);
    }
}
