<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Services\AppKey;
use App\Services\Totp;
use PHPUnit\Framework\TestCase;

/** SEC-12: the codes are those of RFC 6238, so every authenticator app makes the same ones. */
final class TotpTest extends TestCase
{
    /** The key of RFC 6238, appendix B ("12345678901234567890"), in the letters an app takes. */
    private const RFC_KEY = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';

    public function testTheCodesOfTheStandard(): void
    {
        // The table there has eight digits; six-digit apps show the last six.
        foreach ([59 => '287082', 1111111109 => '081804', 1111111111 => '050471', 1234567890 => '005924', 2000000000 => '279037', 20000000000 => '353130'] as $time => $code) {
            self::assertSame($code, Totp::code(self::RFC_KEY, intdiv($time, 30)), "at $time");
        }
    }

    public function testACodeWorksOneStepAroundItsTimeAndNeverTwice(): void
    {
        $code = Totp::code(self::RFC_KEY, 1000);
        foreach ([998 => null, 999 => 1000, 1000 => 1000, 1001 => 1000, 1002 => null] as $step => $found) {
            self::assertSame($found, Totp::step(self::RFC_KEY, $code, $step * 30), "in step $step");
        }
        self::assertNull(Totp::step(self::RFC_KEY, $code, 1000 * 30, 1000), 'used');
        self::assertNull(Totp::step(self::RFC_KEY, '', 1000 * 30));
    }

    public function testANewKeyIs160RandomBits(): void
    {
        $key = Totp::randomText();
        self::assertMatchesRegularExpression('/^[A-Z2-7]{32}$/', $key);
        self::assertNotSame($key, Totp::randomText());
        self::assertSame("otpauth://totp/EcoSync:a%2Bb%40x.test?secret=$key&issuer=EcoSync", Totp::link($key, 'a+b@x.test'));
    }

    public function testASealedKeyOpensOnlyForItsAccountAndWithTheKeyFile(): void
    {
        $file = sys_get_temp_dir() . '/ecokey-' . bin2hex(random_bytes(6)) . '/app.key';
        $app = new AppKey($file);
        try {
            self::assertNull($app->open('anything', 'totp:1'), 'reading makes no key');
            self::assertFileDoesNotExist($file);
            $sealed = $app->seal(self::RFC_KEY, 'totp:1');
            self::assertSame(32, filesize($file));
            self::assertStringNotContainsString(self::RFC_KEY, $sealed . base64_decode($sealed));
            self::assertNotSame($sealed, $app->seal(self::RFC_KEY, 'totp:1'));
            self::assertSame(self::RFC_KEY, (new AppKey($file))->open($sealed, 'totp:1'));
            self::assertNull($app->open($sealed, 'totp:2'), 'copied to another account');
            file_put_contents($file, random_bytes(32));
            self::assertNull($app->open($sealed, 'totp:1'), 'another key');
        } finally {
            array_map(unlink(...), glob(dirname($file) . '/*') ?: []);
            @rmdir(dirname($file));
        }
    }

    /** Shared hosts switch some functions off, link() among them. Four requests at once still end with one key. */
    public function testRequestsAtOnceMakeOneKeyOnARestrictedHost(): void
    {
        $dir = sys_get_temp_dir() . '/ecokey-' . bin2hex(random_bytes(6));
        $code = 'require ' . var_export(dirname(__DIR__, 2) . '/src/Services/AppKey.php', true) . ';'
            . 'echo (new App\\Services\\AppKey(' . var_export("$dir/app.key", true) . '))->seal("text", "me");';
        $command = [PHP_BINARY, ...(php_ini_loaded_file() ? ['-c', php_ini_loaded_file()] : []), '-d', 'disable_functions=link', '-r', $code];
        try {
            $running = [];
            for ($i = 0; $i < 4; $i++) {
                $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
                self::assertIsResource($process);
                $running[] = [$process, $pipes];
            }
            foreach ($running as [$process, $pipes]) {
                $sealed = (string) stream_get_contents($pipes[1]);
                $error = (string) stream_get_contents($pipes[2]);
                array_map(fclose(...), $pipes);
                proc_close($process);
                self::assertSame('text', (new AppKey("$dir/app.key"))->open($sealed, 'me'), $sealed . $error);
            }
        } finally {
            array_map(unlink(...), glob("$dir/*") ?: []);
            @rmdir($dir);
        }
    }
}
