<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Services\Totp;

/** SEC-12 over HTTP: the optional sign-in code of the Super Admin and Admins, from set-up to reset. */
final class SignInCodeApiTest extends HttpApiTestCase
{
    private const PASSWORD = 'SignIn@Code2026';
    private const SUPER = 'superadmin@ecosync.local';
    private string $mail = '';

    protected function setUp(): void
    {
        $pdo = $this->pdo();
        $pdo->exec('DELETE FROM login_attempts');
        $pdo->exec('DELETE FROM account_events');
        $pdo->exec("DELETE FROM users WHERE email LIKE '%@code.test'");
        foreach (['user' => 'USER', 'admin' => 'ADMIN', 'other' => 'ADMIN'] as $name => $role) {
            $this->addUser("$name@code.test", self::PASSWORD);
            $pdo->prepare('UPDATE users SET role = ?, full_name = ? WHERE email = ?')->execute([$role, "Code $name", "$name@code.test"]);
        }
        $this->mail = (string) tempnam(sys_get_temp_dir(), 'ecomail');
        $this->startServer();
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        unlink($this->mail);
        $this->pdo()->exec("DELETE FROM users WHERE email LIKE '%@code.test'");
        $this->pdo()->exec('DELETE FROM recovery_codes');
        $this->pdo()->exec("UPDATE users SET totp_secret = NULL WHERE email = '" . self::SUPER . "'");
    }

    protected function extraEnv(): string
    {
        return "MAIL_LOG={$this->mail}\nAPP_URL=http://127.0.0.1\n";
    }

    private static function passwordOf(string $email): string
    {
        return $email === self::SUPER ? 'EcoSync@2026' : self::PASSWORD;
    }

    /** @return array{int, string, array<string, mixed>} */
    private function patch(array $body): array
    {
        return $this->call('PATCH', 'api/account.php', $body, $this->csrf());
    }

    /** @return array{int, string, array<string, mixed>} the answer to the right password */
    private function password(string $email): array
    {
        $this->cookie = '';
        return $this->call('POST', 'api/auth/login.php', ['email' => $email, 'password' => self::passwordOf($email)], $this->csrf());
    }

    /** @return array{int, string, array<string, mixed>} */
    private function code(string $code): array
    {
        return $this->call('POST', 'api/auth/login.php', ['code' => $code], $this->csrf());
    }

    private function fresh(string $key): string
    {
        $this->pdo()->exec('UPDATE users SET totp_last_step = 0'); // the test does not wait 30 seconds for the next code
        return Totp::code($key, intdiv(time(), 30));
    }

    /** @return array{string, list<string>} the key and the recovery codes */
    private function turnOn(string $email): array
    {
        $this->cookie = '';
        $this->logIn($email, self::passwordOf($email));
        [$status, , $body] = $this->patch(['action' => 'code_start', 'current_password' => self::passwordOf($email)]);
        self::assertSame(200, $status);
        $key = $body['data']['key'];
        [$status, , $body] = $this->patch(['action' => 'code_on', 'code' => $this->fresh($key)]);
        self::assertSame(200, $status);
        return [$key, $body['data']['recovery_codes']];
    }

    public function testTheCodeIsAskedAfterThePasswordAndWorksOnce(): void
    {
        foreach (['admin@code.test', self::SUPER] as $email) {
            $this->cookie = '';
            $this->logIn($email, self::passwordOf($email));
            $elsewhere = $this->cookie;
            [$key, $recovery] = $this->turnOn($email);
            self::assertCount(10, array_unique($recovery));
            $row = $this->pdo()->query("SELECT CONCAT(totp_secret, (SELECT GROUP_CONCAT(code_hash) FROM recovery_codes WHERE user_id = users.id)) FROM users WHERE email = '$email'")->fetchColumn();
            self::assertStringNotContainsString($key, (string) $row, 'encrypted');
            self::assertStringNotContainsString($recovery[0], (string) $row, 'hashed');
            self::assertSame([true, 10], array_values(array_intersect_key($this->call('GET', 'api/account.php')[2]['data'], ['code_on' => 1, 'recovery_codes_left' => 1])), 'this device stays signed in');
            $this->cookie = $elsewhere;
            self::assertSame(401, $this->call('GET', 'api/account.php')[0], 'the others do not');

            $this->pdo()->exec("UPDATE users SET last_login_at = NULL WHERE email = '$email'");
            [$status, , $body] = $this->password($email);
            self::assertSame([200, ['code_needed' => true]], [$status, $body['data']], $email);
            self::assertSame(401, $this->call('GET', 'api/users.php')[0], 'not signed in yet');
            self::assertNull($this->pdo()->query("SELECT last_login_at FROM users WHERE email = '$email'")->fetchColumn());
            self::assertSame(401, $this->code('000 00')[0]);
            $code = $this->fresh($key);
            self::assertSame(200, $this->code(substr($code, 0, 3) . ' ' . substr($code, 3))[0]);
            self::assertSame(200, $this->call('GET', 'api/users.php')[0]);
            $this->password($email);
            self::assertSame(401, $this->code($code)[0], 'the same code again');

            // Without the phone: a recovery code, typed in small letters and without the dashes, once.
            self::assertSame(200, $this->code(strtolower(str_replace('-', '', $recovery[3])))[0]);
            $this->password($email);
            self::assertSame(401, $this->code($recovery[3])[0]);
            self::assertSame(200, $this->code($recovery[4])[0]);
            self::assertSame(8, $this->call('GET', 'api/account.php')[2]['data']['recovery_codes_left']);
        }
    }

    public function testACodeWithoutThePasswordIsNothing(): void
    {
        [$key] = $this->turnOn('admin@code.test');
        $this->cookie = '';
        self::assertSame(403, $this->code($this->fresh($key))[0], 'no password first');
        // The account was switched off, or got a new password, between the two steps.
        $this->password('admin@code.test');
        $this->pdo()->exec("UPDATE users SET session_version = session_version + 1 WHERE email = 'admin@code.test'");
        self::assertSame(403, $this->code($this->fresh($key))[0]);
        self::assertSame(200, $this->password('other@code.test')[0], 'it is off for everybody else');
        self::assertSame(200, $this->call('GET', 'api/users.php')[0]);
    }

    public function testGuessingIsLimitedForTheWholeAccount(): void
    {
        [$key] = $this->turnOn('admin@code.test');
        $this->pdo()->exec('DELETE FROM login_attempts');
        $this->pdo()->exec('DELETE FROM login_addresses'); // a stranger's place, not the owner's
        $answers = [];
        for ($i = 0; $i < 11; $i++) {
            if ($i % 4 === 0) {
                $this->password('admin@code.test');
            }
            $answers[] = $this->code('abcdef')[0];
            $this->pdo()->exec("UPDATE login_attempts SET ip = '198.51.100.$i' WHERE ip = '127.0.0.1'"); // each from another address
        }
        self::assertSame([...array_fill(0, 10, 401), 429], $answers);
        self::assertSame(429, $this->code($this->fresh($key))[0], 'the right one too, for 15 minutes');
    }

    public function testTurningItOffNeedsThePasswordAndACode(): void
    {
        [$key, $recovery] = $this->turnOn('admin@code.test');
        self::assertSame(403, $this->patch(['action' => 'code_off', 'current_password' => 'wrong', 'code' => $this->fresh($key)])[0]);
        self::assertSame(400, $this->patch(['action' => 'code_off', 'current_password' => self::PASSWORD, 'code' => 'AAAA-AAAA-AAAA-AAAA'])[0]);
        self::assertSame(400, $this->patch(['action' => 'code_off', 'current_password' => self::PASSWORD])[0]);
        self::assertSame(409, $this->patch(['action' => 'code_start', 'current_password' => self::PASSWORD])[0], 'a new key cannot replace it either');
        self::assertSame(200, $this->patch(['action' => 'code_off', 'current_password' => self::PASSWORD, 'code' => $recovery[0]])[0]);
        self::assertSame(0, (int) $this->pdo()->query('SELECT COUNT(*) FROM recovery_codes')->fetchColumn());
        self::assertStringContainsString("To: admin@code.test\nSubject: Your EcoSync sign-in code was turned off", (string) file_get_contents($this->mail));
        self::assertArrayHasKey('user', $this->password('admin@code.test')[2]['data'], 'the password alone again');
        self::assertSame(['CODE_OFF', 'CODE_ON'], array_slice($this->pdo()->query('SELECT action FROM account_events ORDER BY id DESC')->fetchAll(\PDO::FETCH_COLUMN), 0, 2));
    }

    public function testSettingItUpNeedsThePasswordAndTheApp(): void
    {
        $this->logIn('admin@code.test', self::PASSWORD);
        self::assertSame(403, $this->patch(['action' => 'code_start', 'current_password' => 'wrong'])[0]);
        self::assertSame(409, $this->patch(['action' => 'code_on', 'code' => '123456'])[0], 'no key yet');
        $this->patch(['action' => 'code_start', 'current_password' => self::PASSWORD]);
        self::assertSame(400, $this->patch(['action' => 'code_on', 'code' => 'nothing'])[0]);
        self::assertFalse($this->call('GET', 'api/account.php')[2]['data']['code_on'], 'so a set-up left half way locks nobody out');

        $this->cookie = '';
        $this->logIn('user@code.test', self::PASSWORD);
        self::assertSame(403, $this->patch(['action' => 'code_start', 'current_password' => self::PASSWORD])[0], 'a User');
        self::assertArrayNotHasKey('code_on', $this->call('GET', 'api/account.php')[2]['data']);
    }

    public function testOnlyTheSuperAdminResetsAnAdmin(): void
    {
        $this->turnOn('admin@code.test');
        $id = (int) $this->pdo()->query("SELECT id FROM users WHERE email = 'admin@code.test'")->fetchColumn();
        $reset = fn (): int => $this->call('PATCH', "api/users.php?id=$id", ['action' => 'reset_code'], $this->csrf())[0];
        foreach (['user@code.test', 'other@code.test'] as $email) {
            $this->cookie = '';
            $this->logIn($email, self::PASSWORD);
            self::assertSame(403, $reset(), $email);
        }
        $this->cookie = '';
        $this->logIn(self::SUPER, 'EcoSync@2026');
        $row = array_column($this->call('GET', 'api/users.php')[2]['data'], null, 'id')[$id];
        self::assertTrue($row['code_on']);
        unlink($this->mail);
        mkdir($this->mail); // the mail program cannot write
        try {
            self::assertSame(200, $reset(), 'a failed email does not make it look refused');
        } finally {
            rmdir($this->mail);
            touch($this->mail);
        }
        self::assertSame(409, $reset(), 'off already');
        $event = $this->call('GET', 'api/users.php?view=events')[2]['data'][0];
        self::assertSame(['CODE_RESET', 'Code admin'], [$event['action'], $event['target']]);
        self::assertArrayHasKey('user', $this->password('admin@code.test')[2]['data']);

        $this->turnOn('admin@code.test');
        $this->cookie = '';
        $this->logIn(self::SUPER, 'EcoSync@2026');
        self::assertSame(200, $reset());
        self::assertStringContainsString('The Super Admin turned it off.', (string) file_get_contents($this->mail));
    }
}
