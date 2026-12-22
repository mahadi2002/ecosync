<?php
declare(strict_types=1);

namespace Tests\Integration;

/** CR-006 over HTTP: ask for a link, use it, old sessions end, and My account keeps this device signed in. */
final class AccountRecoveryApiTest extends HttpApiTestCase
{
    private const EMAIL = 'nadia@recovery.test';
    private const PASSWORD = 'Recover@2026';
    private string $mail = '';

    protected function setUp(): void
    {
        $this->pdo()->exec('DELETE FROM login_attempts');
        $this->pdo()->exec("DELETE FROM users WHERE email LIKE '%@recovery.test'");
        $this->addUser(self::EMAIL, self::PASSWORD);
        $this->pdo()->exec("UPDATE users SET username = 'nadia' WHERE email = '" . self::EMAIL . "'");
        $this->mail = (string) tempnam(sys_get_temp_dir(), 'ecomail');
        $this->startServer();
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        unlink($this->mail);
        $this->pdo()->exec("DELETE FROM users WHERE email LIKE '%@recovery.test'");
    }

    protected function extraEnv(): string
    {
        return "MAIL_LOG={$this->mail}\nAPP_URL=http://127.0.0.1\n";
    }

    public function testRecoversAnAccountAndEndsItsOldSession(): void
    {
        $this->logIn('nadia', self::PASSWORD);
        $oldSession = $this->cookie;
        $this->cookie = '';

        self::assertSame(403, $this->call('POST', 'api/auth/recover.php', ['action' => 'request', 'login' => 'nadia'])[0], 'CSRF');
        $csrf = $this->csrf();
        $answers = [];
        foreach (['nadia', 'nobody'] as $login) {
            $answers[] = $this->call('POST', 'api/auth/recover.php', ['action' => 'request', 'login' => $login], $csrf)[2];
        }
        self::assertSame($answers[0], $answers[1], 'the answer does not tell who has an account');

        self::assertSame(1, preg_match_all('/#reset=([0-9a-f]{64})/', (string) file_get_contents($this->mail), $m), 'one email');
        $reset = ['action' => 'reset', 'token' => $m[1][0], 'password' => 'Brand-new-2026'];
        self::assertSame(200, $this->call('POST', 'api/auth/recover.php', $reset, $csrf)[0]);
        self::assertSame(400, $this->call('POST', 'api/auth/recover.php', $reset, $csrf)[0], 'once only');

        $this->cookie = $oldSession;
        self::assertSame(401, $this->call('GET', 'api/account.php')[0], 'the old session ended');
        $this->cookie = '';
        $this->logIn(self::EMAIL, 'Brand-new-2026');
        self::assertSame('nadia', $this->call('GET', 'api/account.php')[2]['data']['username']);
    }

    public function testMyAccountChangesThePasswordAndLimitsGuesses(): void
    {
        $csrf = $this->logIn('nadia', self::PASSWORD);
        self::assertSame(403, $this->call('PATCH', 'api/account.php', ['action' => 'username', 'username' => 'nadia2'])[0], 'CSRF');
        $change = ['action' => 'password', 'current_password' => self::PASSWORD, 'new_password' => 'Another-2026'];
        [$status, , $body] = $this->call('PATCH', 'api/account.php', $change, $csrf);
        self::assertSame(200, $status);
        self::assertSame(200, $this->call('GET', 'api/account.php')[0], 'this device stays signed in');

        $guess = ['action' => 'email', 'email' => 'x@recovery.test', 'current_password' => 'guess'];
        $codes = [];
        for ($i = 0; $i < 6; $i++) {
            $codes[] = $this->call('PATCH', 'api/account.php', $guess, $body['data']['csrf_token'])[0];
        }
        self::assertSame([403, 403, 403, 403, 403, 429], $codes);
    }
}
