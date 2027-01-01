<?php
declare(strict_types=1);

namespace Tests\Integration;

/** Signing up with the link in the email: the link and the password together open the account, and nothing else does. */
final class SignupLinkApiTest extends HttpApiTestCase
{
    private const PASSWORD = 'Link@Test2027';
    private const SUPER = ['superadmin@ecosync.local', 'EcoSync@2026'];
    private string $mail = '';

    protected function setUp(): void
    {
        $pdo = $this->pdo();
        $pdo->exec('DELETE FROM login_attempts');
        $pdo->exec("DELETE FROM users WHERE email LIKE '%@link.test'");
        $pdo->exec("UPDATE users SET email_verified_at = NOW() WHERE role = 'SUPER_ADMIN'");
        $this->mail = (string) tempnam(sys_get_temp_dir(), 'ecomail');
        $this->startServer();
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        unlink($this->mail);
        $this->pdo()->exec("DELETE FROM users WHERE email LIKE '%@link.test'");
    }

    protected function extraEnv(): string
    {
        return "MAIL_LOG={$this->mail}\nAPP_URL=http://127.0.0.1\n";
    }

    /** @return array{0: int, 1: array<string, mixed>} as a visitor without a session */
    private function post(string $path, array $body): array
    {
        $this->cookie = '';
        [$status, , $answer] = $this->call('POST', $path, $body, $this->csrf());
        return [$status, $answer];
    }

    private function signUp(string $email, string $password = self::PASSWORD): void
    {
        self::assertSame(201, $this->post('api/auth/signup.php', ['full_name' => 'Rafi Ahmed', 'email' => $email, 'password' => $password])[0]);
    }

    private function signIn(string $login, string $password = self::PASSWORD, ?string $token = null): int
    {
        return $this->post('api/auth/login.php', ['email' => $login, 'password' => $password] + ($token === null ? [] : ['confirm' => $token]))[0];
    }

    /** The newest link of this kind in the emails, which are forgotten after it. */
    private function token(string $page): string
    {
        self::assertGreaterThan(0, preg_match_all('~/' . preg_quote($page, '~') . '=([0-9a-f]{64})~', (string) file_get_contents($this->mail), $m), "no link to $page");
        file_put_contents($this->mail, '');
        return (string) end($m[1]);
    }

    private function account(string $email): string
    {
        $stmt = $this->pdo()->prepare("SELECT CONCAT(status, IF(email_verified_at IS NULL, '', ' confirmed')) FROM users WHERE email = ?");
        $stmt->execute([$email]);
        return (string) $stmt->fetchColumn();
    }

    public function testTheLinkAndThePasswordOpenTheAccount(): void
    {
        $this->signUp('rafi@link.test');
        self::assertSame(403, $this->signIn('rafi@link.test'), 'the password alone is not enough');
        self::assertSame(403, $this->signIn('rafi@link.test', self::PASSWORD, str_repeat('0', 64)), 'nor with a made-up link');
        $token = $this->token('login.html#confirm');
        self::assertSame(['email' => 'rafi@link.test', 'state' => 'open'], $this->post('api/auth/recover.php', ['action' => 'signup_link', 'token' => $token])[1]['data']);
        self::assertSame(401, $this->signIn('rafi@link.test', 'Wrong@Pass2027', $token), 'nor the link with a wrong password');
        self::assertSame('PENDING', $this->account('rafi@link.test'), 'which changed nothing');

        self::assertSame(200, $this->signIn('rafi@link.test', self::PASSWORD, $token));
        self::assertSame('ACTIVE confirmed', $this->account('rafi@link.test'));
        self::assertSame(200, $this->call('GET', 'api/setup.php')[0], 'in at once');
        self::assertStringContainsString('New EcoSync account: Rafi Ahmed', (string) file_get_contents($this->mail), 'the team hears of it');
        self::assertSame(200, $this->signIn('rafi@link.test', self::PASSWORD, $token), 'the link opened again does no harm');
        self::assertSame('done', $this->post('api/auth/recover.php', ['action' => 'signup_link', 'token' => $token])[1]['data']['state']);
    }

    public function testALinkOpensOnlyItsOwnAccount(): void
    {
        $this->signUp('one@link.test');
        $one = $this->token('login.html#confirm');
        $this->signUp('two@link.test');
        self::assertSame(403, $this->signIn('two@link.test', self::PASSWORD, $one));
        self::assertSame(['PENDING', 'PENDING'], [$this->account('one@link.test'), $this->account('two@link.test')]);
    }

    public function testAnExpiredLinkAndANewOne(): void
    {
        $this->signUp('late@link.test');
        $old = $this->token('login.html#confirm');
        $this->pdo()->exec('UPDATE account_tokens SET expires_at = NOW() - INTERVAL 1 MINUTE, created_at = NOW() - INTERVAL 2 HOUR');
        self::assertSame('expired', $this->post('api/auth/recover.php', ['action' => 'signup_link', 'token' => $old])[1]['data']['state']);
        self::assertSame(403, $this->signIn('late@link.test', self::PASSWORD, $old));
        // The same answer whether or not there is such an account, and no email to one that is open.
        foreach (['nobody@link.test', self::SUPER[0]] as $other) {
            self::assertSame([200, ['requested' => true]], [($a = $this->post('api/auth/recover.php', ['action' => 'resend', 'login' => $other]))[0], $a[1]['data']]);
        }
        self::assertSame('', (string) file_get_contents($this->mail));
        self::assertSame([200, ['requested' => true]], [($a = $this->post('api/auth/recover.php', ['action' => 'resend', 'login' => 'late@link.test']))[0], $a[1]['data']]);
        self::assertSame(200, $this->signIn('late@link.test', self::PASSWORD, $this->token('login.html#confirm')));
    }

    public function testNobodyGetsAnAccountWithSomebodyElsesAddress(): void
    {
        // A stranger signs up first with the address and a password of their own.
        $this->signUp('owner@link.test', 'Stranger@Pass27');
        $this->token('login.html#confirm');
        // Its owner signs up later: the page says the same as always, and the email leads to a password of their own.
        $this->signUp('owner@link.test');
        $mail = (string) file_get_contents($this->mail);
        self::assertStringContainsString('never confirmed', $mail);
        self::assertStringNotContainsString('Rafi Ahmed', $mail, 'no words of a stranger');
        $reset = $this->token('recover.html#reset');
        self::assertSame(200, $this->post('api/auth/recover.php', ['action' => 'reset', 'token' => $reset, 'password' => self::PASSWORD])[0]);
        self::assertSame('ACTIVE confirmed', $this->account('owner@link.test'));
        self::assertSame(200, $this->signIn('owner@link.test'));
        self::assertSame(401, $this->signIn('owner@link.test', 'Other@Pass2027'));
        self::assertNotSame(200, $this->signIn('owner@link.test', 'Stranger@Pass27'), 'the stranger stays out');
    }

    public function testARejectedAccountStaysClosed(): void
    {
        $this->signUp('closed@link.test');
        $token = $this->token('login.html#confirm');
        $this->pdo()->exec("UPDATE users SET status = 'INACTIVE' WHERE email = 'closed@link.test'");
        self::assertSame(403, $this->signIn('closed@link.test', self::PASSWORD, $token));
        $this->post('api/auth/recover.php', ['action' => 'resend', 'login' => 'closed@link.test']);
        self::assertSame('', (string) file_get_contents($this->mail));
        self::assertSame('INACTIVE', $this->account('closed@link.test'));
    }

    public function testTheTeamIsAskedOnlyWhereNoEmailArrives(): void
    {
        $this->signUp('mailed@link.test');
        $csrf = $this->logIn(...self::SUPER);
        self::assertSame(0, $this->call('GET', 'api/users.php?view=counts')[2]['data']['pending'], 'the link opens it');
        $row = array_values(array_filter($this->call('GET', 'api/users.php')[2]['data'], static fn (array $u): bool => $u['email'] === 'mailed@link.test'))[0];
        self::assertTrue($row['by_email']);
        self::assertSame(200, $this->call('PATCH', "api/users.php?id={$row['id']}", ['action' => 'approve'], $csrf)[0], 'by hand still works');
        self::assertSame(200, $this->signIn('mailed@link.test'));
    }
}
