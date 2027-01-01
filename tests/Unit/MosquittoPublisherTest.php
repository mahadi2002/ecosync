<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Devices\MosquittoPublisher;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** SCRUM-93: mosquitto_pub is run with an argument array, validated host and port, and a timeout. */
final class MosquittoPublisherTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/ecosync-mqtt-' . bin2hex(random_bytes(4));
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir . '/*') ?: [] as $f) {
            unlink($f);
        }
        rmdir($this->dir);
    }

    private function fakeBinary(string $body, int $mode = 0755): string
    {
        $path = $this->dir . '/mosquitto_pub';
        file_put_contents($path, "#!/bin/sh\n" . $body);
        chmod($path, $mode);
        return $path;
    }

    public function testTheNullDeviceDependsOnTheOs(): void
    {
        self::assertSame('NUL', MosquittoPublisher::nullDevice('Windows'));
        self::assertSame('/dev/null', MosquittoPublisher::nullDevice('Linux'));
        self::assertSame(PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null', MosquittoPublisher::nullDevice());
    }

    public function testTheDefaultTimeoutIsOneSecond(): void
    {
        $started = microtime(true);
        self::assertFalse((new MosquittoPublisher($this->fakeBinary("sleep 5\n"), '127.0.0.1', 1883))->publish('cmnd/ecosync-3/POWER', 'ON'));
        self::assertLessThan(2.5, microtime(true) - $started);
    }

    public function testBuildsTheExactArgumentArray(): void
    {
        $p = new MosquittoPublisher('mosquitto_pub', 'broker.local', 1883);
        self::assertSame(
            ['mosquitto_pub', '-h', 'broker.local', '-p', '1883', '-q', '1', '-t', 'cmnd/ecosync-3/POWER', '-m', 'OFF'],
            $p->argv('cmnd/ecosync-3/POWER', 'OFF')
        );
    }

    public function testRunsTheBinaryWithThoseArguments(): void
    {
        $out = $this->dir . '/argv.txt';
        if (PHP_OS_FAMILY === 'Windows') { // no #!/bin/sh there; a batch file gets the same argument array
            $bin = $this->dir . '/mosquitto_pub.bat';
            file_put_contents($bin, "@echo off\r\nfor %%a in (%*) do >>\"$out\" echo %%~a\r\n");
        } else {
            $bin = $this->fakeBinary('printf "%s\n" "$@" > ' . escapeshellarg($out) . "\n");
        }
        self::assertTrue((new MosquittoPublisher($bin, '127.0.0.1', 18830, 10.0))->publish('cmnd/ecosync-3/POWER', 'ON'));
        self::assertSame(
            ['-h', '127.0.0.1', '-p', '18830', '-q', '1', '-t', 'cmnd/ecosync-3/POWER', '-m', 'ON'],
            explode("\n", trim(str_replace("\r", '', (string) file_get_contents($out))))
        );
    }

    public function testANonZeroExitIsAFailure(): void
    {
        self::assertFalse((new MosquittoPublisher($this->fakeBinary("exit 3\n"), '127.0.0.1', 1883))->publish('cmnd/ecosync-3/POWER', 'ON'));
    }

    public function testAMissingBinaryIsAFailure(): void
    {
        self::assertFalse((new MosquittoPublisher($this->dir . '/nope', '127.0.0.1', 1883))->publish('cmnd/ecosync-3/POWER', 'ON'));
    }

    public function testASlowBinaryIsStoppedAtTheTimeout(): void
    {
        $started = microtime(true);
        $p = new MosquittoPublisher($this->fakeBinary("sleep 5\n"), '127.0.0.1', 1883, 0.5);
        self::assertFalse($p->publish('cmnd/ecosync-3/POWER', 'ON'));
        self::assertLessThan(3.0, microtime(true) - $started);
    }

    /** @return array<string, array{string, int}> */
    public static function badTargets(): array
    {
        return [
            'shell characters' => ['host;rm -rf /', 1883],
            'space' => ['my host', 1883],
            'empty host' => ['', 1883],
            'option-like host with slash' => ['-h/x', 1883],
            'too long host' => [str_repeat('a', 254), 1883],
            'port zero' => ['127.0.0.1', 0],
            'port too high' => ['127.0.0.1', 65536],
        ];
    }

    #[DataProvider('badTargets')]
    public function testABadHostOrPortRunsNothing(string $host, int $port): void
    {
        $marker = $this->dir . '/ran';
        $bin = $this->fakeBinary('touch ' . escapeshellarg($marker) . "\n");
        $p = new MosquittoPublisher($bin, $host, $port);
        self::assertFalse($p->publish('cmnd/ecosync-3/POWER', 'ON'));
        self::assertFileDoesNotExist($marker);
        $this->expectException(InvalidArgumentException::class);
        $p->argv('cmnd/ecosync-3/POWER', 'ON');
    }

    public function testAPayloadOutsideTheAllowlistRunsNothing(): void
    {
        $marker = $this->dir . '/ran';
        $bin = $this->fakeBinary('touch ' . escapeshellarg($marker) . "\n");
        self::assertFalse((new MosquittoPublisher($bin, '127.0.0.1', 1883))->publish('cmnd/ecosync-3/POWER', 'TOGGLE; id'));
        self::assertFileDoesNotExist($marker);
    }
}
