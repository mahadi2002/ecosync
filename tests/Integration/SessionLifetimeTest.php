<?php
declare(strict_types=1);

namespace Tests\Integration;

/** Sudden sign-outs reported on 23 December 2026: a short idle limit, and an old tab replacing a new sign-in. */
final class SessionLifetimeTest extends HttpApiTestCase
{
    private const EMAIL = 'session-life@test.local';

    protected function setUp(): void
    {
        $this->pdo()->exec('DELETE FROM login_attempts');
        $this->addUser(self::EMAIL, 'Long#Pass123');
        $this->startServer();
    }

    /** PHP's shared session folder is emptied after 24 idle minutes, whatever this app asks for. */
    public function testSessionsLiveInTheAppsOwnFolderAndSurviveALongBreak(): void
    {
        $this->logIn(self::EMAIL, 'Long#Pass123');
        $folder = dirname(__DIR__, 2) . '/var/sessions';
        $file = $folder . '/sess_' . substr($this->cookie, strlen('ecosync_session='));
        self::assertFileExists($file);
        self::assertStringNotContainsString('/public/', str_replace('\\', '/', $file));

        touch($file, time() - 6 * 86400);
        self::assertSame('604800', $this->idleLimitAfterCleanUp($folder));
        self::assertFileExists($file, 'a clean-up keeps a session that was idle for 6 days');
        [$status] = $this->call('GET', 'api/zones.php');
        self::assertSame(200, $status);

        touch($file, time() - 8 * 86400);
        $this->idleLimitAfterCleanUp($folder);
        self::assertFileDoesNotExist($file, 'a session idle for 8 days is removed');
    }

    /** The cookie outlives the browser window, and the server decides when the sign-in ends: later for a User than for a manager. */
    public function testASignInSurvivesClosingTheBrowserButNotForEver(): void
    {
        foreach (['USER' => [6 * 86400, 8 * 86400, 31 * 86400], 'ADMIN' => [23 * 3600, 25 * 3600, 8 * 86400]] as $role => [$short, $long, $total]) {
            $this->pdo()->exec("UPDATE users SET role = '$role' WHERE email = '" . self::EMAIL . "'");
            foreach ([['seen', $short, true], ['seen', $long, false], ['since', $total, false]] as [$key, $age, $in]) {
                $this->cookie = '';
                [, $headers] = $this->call('POST', 'api/auth/login.php', ['email' => self::EMAIL, 'password' => 'Long#Pass123'], $this->csrf());
                self::assertMatchesRegularExpression('/Set-Cookie: ecosync_session=[^;]+;[^\r\n]*Max-Age=2592000[^\r\n]*HttpOnly/i', $headers);
                $file = dirname(__DIR__, 2) . '/var/sessions/sess_' . substr($this->cookie, strlen('ecosync_session='));
                $data = (string) file_get_contents($file);
                $aged = preg_replace_callback("/(?<=$key\\|i:)\\d+/", static fn (array $m): string => (string) ((int) $m[0] - $age), $data);
                self::assertNotSame($data, $aged);
                file_put_contents($file, $aged);
                self::assertSame($in ? 200 : 401, $this->call('GET', 'api/account.php')[0], "$role, $key, $age seconds");
            }
        }
    }

    /** Runs PHP's session clean-up with the app's settings in a process of its own. */
    private function idleLimitAfterCleanUp(string $folder): string
    {
        $code = 'require ' . var_export(dirname(__DIR__, 2) . '/src/Http/Session.php', true) . ';'
            . 'App\Http\Session::start(); session_gc(); $id = session_id(); echo ini_get("session.gc_maxlifetime"); session_destroy();';
        $process = proc_open([PHP_BINARY, '-r', $code], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        self::assertIsResource($process);
        $out = (string) stream_get_contents($pipes[1]);
        proc_close($process);
        return trim($out);
    }

    /** Another tab still asking with the old cookie must not overwrite the cookie of the new sign-in. */
    public function testARefusedRequestNeverReplacesTheSessionCookie(): void
    {
        $this->cookie = 'ecosync_session=' . str_repeat('a', 32);
        [$status, $headers] = $this->call('GET', 'api/zones.php');
        self::assertSame(401, $status);
        self::assertStringNotContainsStringIgnoringCase('Set-Cookie', $headers);
    }

    /** Two windows share one sign-in: every answer says whose it is, so a page of another account never shows it. */
    public function testEveryAnswerNamesItsAccount(): void
    {
        [, $headers] = $this->call('GET', 'api/auth/me.php');
        self::assertStringNotContainsStringIgnoringCase('X-Account', $headers, 'nobody signed in');

        $this->logIn(self::EMAIL, 'Long#Pass123');
        $id = $this->pdo()->query("SELECT id FROM users WHERE email = '" . self::EMAIL . "'")->fetchColumn();
        foreach (['api/auth/me.php', 'api/activity.php', 'api/dashboard.php'] as $path) {
            [$status, $headers] = $this->call('GET', $path);
            self::assertSame(200, $status, $path);
            self::assertStringContainsString("X-Account: $id", $headers, $path);
        }
    }

    /** A User's sign-in has the longer limits, so a new Admin signs in again. */
    public function testAPromotedUserSignsInAgain(): void
    {
        $this->logIn(self::EMAIL, 'Long#Pass123');
        self::assertSame(200, $this->call('GET', 'api/account.php')[0]);
        $this->pdo()->exec("UPDATE users SET role = 'ADMIN' WHERE email = '" . self::EMAIL . "'");
        self::assertSame(401, $this->call('GET', 'api/account.php')[0]);
        $this->logIn(self::EMAIL, 'Long#Pass123');
        self::assertSame(200, $this->call('GET', 'api/account.php')[0]);
    }

    /** Every page view of a guest used to leave a session file behind for a week. */
    public function testTheStartPageOpensNoSessionForAGuest(): void
    {
        $this->cookie = '';
        [$status, $headers] = $this->call('GET', 'index.php');
        self::assertSame(200, $status);
        self::assertStringNotContainsStringIgnoringCase('Set-Cookie', $headers);
    }
}
