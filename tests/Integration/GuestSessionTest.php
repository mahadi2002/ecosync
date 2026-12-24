<?php
declare(strict_types=1);

namespace Tests\Integration;

use FilesystemIterator;

/** AUS-05: a request without our cookie leaves no session file, unless it asks for the form token. */
final class GuestSessionTest extends HttpApiTestCase
{
    protected function setUp(): void
    {
        $this->pdo()->exec('DELETE FROM login_attempts');
        $this->addUser('guest@session.test', 'Session@Api2026');
        $this->startServer();
    }

    private static function files(): int
    {
        $folder = dirname(__DIR__, 2) . '/var/sessions';
        return is_dir($folder) ? iterator_count(new FilesystemIterator($folder)) : 0;
    }

    public function testARefusedRequestLeavesNoSession(): void
    {
        $this->call('GET', 'api/auth/me.php'); // makes the folder
        $before = self::files();
        foreach ([
            ['GET', 'api/zones.php', 401], ['GET', 'api/users.php', 401], ['GET', 'api/account.php', 401], ['POST', 'api/devices/toggle.php', 401],
            ['POST', 'api/auth/logout.php', 401], ['POST', 'api/auth/login.php', 403], ['POST', 'api/auth/signup.php', 403],
            ['POST', 'api/auth/recover.php', 403], ['GET', 'api/auth/demo.php', 200], ['GET', 'index.php', 200], ['GET', 'api/public/ecoboard.php', 200],
        ] as [$method, $path, $status]) {
            $this->cookie = '';
            [$got, $headers] = $this->call($method, $path, $method === 'POST' ? [] : null);
            self::assertSame($status, $got, $path);
            self::assertStringNotContainsStringIgnoringCase('Set-Cookie', $headers, $path);
        }
        self::assertLessThanOrEqual($before, self::files()); // the clean-up may remove old ones
    }

    public function testTheTokenAndTheSignInStillGetOne(): void
    {
        $this->cookie = '';
        $csrf = $this->csrf();
        self::assertNotSame('', $this->cookie);
        self::assertSame($csrf, $this->csrf(), 'the same session keeps its token');
        $this->logIn('guest@session.test', 'Session@Api2026');
        self::assertSame(200, $this->call('GET', 'api/account.php')[0]);
    }
}
