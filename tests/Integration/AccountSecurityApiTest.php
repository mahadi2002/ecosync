<?php
declare(strict_types=1);

namespace Tests\Integration;

/**
 * Migration 035 over HTTP: the building's account cannot be switched off, names and removed messages stay in the trail,
 * a session of a switched-off account stays dead, and people hear by email what the team decided.
 */
final class AccountSecurityApiTest extends HttpApiTestCase
{

    private const PASSWORD = 'Secure@Api2026';
    private const SUPER = 'superadmin@ecosync.local';
    private string $mail = '';

    protected function setUp(): void
    {
        $pdo = $this->pdo();
        foreach (['login_attempts', 'account_events', 'problem_reports', 'announcements', 'signup_echoes'] as $table) {
            $pdo->exec("DELETE FROM $table");
        }
        $pdo->exec("DELETE FROM users WHERE email LIKE '%@secure.test'");
        foreach (['user' => 'Rafi User', 'helper' => 'Helper Admin', 'second' => 'Second Admin'] as $key => $name) {
            $this->addUser("$key@secure.test", self::PASSWORD);
            $pdo->prepare('UPDATE users SET full_name = ? WHERE email = ?')->execute([$name, "$key@secure.test"]);
        }
        $pdo->exec("UPDATE users SET role = 'ADMIN' WHERE email IN ('helper@secure.test', 'second@secure.test')");
        $this->mail = (string) tempnam(sys_get_temp_dir(), 'ecomail');
        $this->startServer();
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        unlink($this->mail);
        $this->pdo()->exec("DELETE FROM users WHERE email LIKE '%@secure.test'");
    }

    protected function extraEnv(): string
    {
        return "MAIL_LOG={$this->mail}\nAPP_URL=http://127.0.0.1\n";
    }

    private function as(string $email): string
    {
        $this->cookie = '';
        return $this->logIn($email, str_ends_with($email, '@ecosync.local') ? 'EcoSync@2026' : self::PASSWORD);
    }

    private function id(string $email): int
    {
        $stmt = $this->pdo()->prepare('SELECT id FROM users WHERE email = ?');
        $stmt->execute([$email]);
        return (int) $stmt->fetchColumn();
    }

    /** @return array{int, string, array<string, mixed>} */
    private function change(string $email, string $action, string $csrf): array
    {
        return $this->call('PATCH', 'api/users.php?id=' . $this->id($email), ['action' => $action], $csrf);
    }

    /** @return array<string, mixed> the newest line of the trail, as the Super Admin reads it */
    private function newestEvent(): array
    {
        $this->as(self::SUPER);
        return $this->call('GET', 'api/users.php?view=events')[2]['data'][0];
    }

    /** S-1: this account runs the clock of the whole building. */
    public function testNobodyDeactivatesOrDeletesTheBuildingAccount(): void
    {
        foreach ([self::SUPER, 'helper@secure.test'] as $manager) {
            $csrf = $this->as($manager);
            [$status, , $body] = $this->change('uiu@ecosync.local', 'deactivate', $csrf);
            self::assertSame(409, $status, $manager);
            self::assertStringContainsString('runs the UIU building', (string) $body['error']);
        }
        $csrf = $this->as(self::SUPER);
        self::assertSame(409, $this->call('DELETE', 'api/users.php?id=' . $this->id('uiu@ecosync.local'), ['confirm' => 'uiu@ecosync.local'], $csrf)[0]);
        self::assertSame('ACTIVE', $this->pdo()->query("SELECT status FROM users WHERE email = 'uiu@ecosync.local'")->fetchColumn());
        self::assertSame(200, $this->change('user@secure.test', 'deactivate', $csrf)[0], 'any other account');
        $csrf = $this->as('uiu@ecosync.local');
        self::assertSame(403, $this->change('user@secure.test', 'reactivate', $csrf)[0], 'a User manages nobody');
    }

    /** AUS-01: every role's name change is in the trail, with both names. */
    public function testANameChangeIsInTheTrail(): void
    {
        foreach (['user@secure.test' => 'Rafi User', 'helper@secure.test' => 'Helper Admin', self::SUPER => null] as $email => $old) {
            $csrf = $this->as($email);
            $old ??= (string) $this->call('GET', 'api/account.php')[2]['data']['full_name'];
            $rename = fn (string $name): int => $this->call('PATCH', 'api/account.php', ['action' => 'name', 'full_name' => $name], $csrf)[0];
            self::assertSame(200, $rename("New $old"));
            self::assertSame(200, $rename("New $old"), 'the same name again');
            $event = $this->newestEvent();
            self::assertSame(['RENAME', $email, "\"$old\" to \"New $old\""], [$event['action'], $event['actor_email'], $event['detail']]);
            self::assertSame(1, (int) $this->pdo()->query("SELECT COUNT(*) FROM account_events WHERE action = 'RENAME' AND actor_user_id = {$this->id($email)}")->fetchColumn(), 'once');
        }
        $this->pdo()->exec("UPDATE users SET full_name = 'Super Admin' WHERE role = 'SUPER_ADMIN'");
    }

    /** AUS-01: two managers never carry one name. */
    public function testAManagerCannotTakeAnotherActiveManagersName(): void
    {
        $csrf = $this->as('second@secure.test');
        $rename = fn (string $name): array => $this->call('PATCH', 'api/account.php', ['action' => 'name', 'full_name' => $name], $csrf);
        foreach (['Helper Admin', ' helper  ADMIN ', 'HelperAdmin', "Helper\u{00A0}Admin", "Helper\u{200B} Admin"] as $name) {
            [$status, , $body] = $rename($name);
            self::assertSame(409, $status, $name);
            self::assertStringContainsString('Another manager', (string) $body['error']);
        }
        self::assertSame(200, $rename('second admin')[0], 'their own name in other letters');
        self::assertSame(200, $rename('Rafi User')[0], 'a User\'s name is no manager\'s');

        // Nor by becoming a manager with that name, or coming back with it.
        $this->pdo()->exec("UPDATE users SET full_name = 'Helper admin' WHERE email = 'user@secure.test'");
        $csrf = $this->as(self::SUPER);
        self::assertSame(409, $this->change('user@secure.test', 'make_admin', $csrf)[0]);
        self::assertSame(200, $this->change('second@secure.test', 'deactivate', $csrf)[0]);
        $this->pdo()->exec("UPDATE users SET full_name = 'Helper Admin' WHERE email = 'second@secure.test'");
        self::assertSame(409, $this->change('second@secure.test', 'reactivate', $csrf)[0]);

        // An inactive manager's name is free, and a User may have any name.
        self::assertSame(200, $this->change('helper@secure.test', 'deactivate', $csrf)[0]);
        self::assertSame(200, $this->change('second@secure.test', 'reactivate', $csrf)[0]);
        $csrf = $this->as('user@secure.test');
        self::assertSame(200, $this->call('PATCH', 'api/account.php', ['action' => 'name', 'full_name' => 'Helper Admin'], $csrf)[0]);
    }

    /** AUS-02: an old session does not come back with the account. */
    public function testASessionFromBeforeADeactivationStaysDead(): void
    {
        $this->as('user@secure.test');
        $old = $this->cookie;
        $csrf = $this->as(self::SUPER);
        self::assertSame(200, $this->change('user@secure.test', 'deactivate', $csrf)[0]);
        self::assertSame(200, $this->change('user@secure.test', 'reactivate', $csrf)[0]);
        $this->cookie = $old;
        self::assertSame(401, $this->call('GET', 'api/account.php')[0]);
        $this->as('user@secure.test');
        self::assertSame(200, $this->call('GET', 'api/account.php')[0], 'a new sign-in works');

        // The same when the person closed the account and the team opened it again.
        $other = $this->cookie;
        $csrf = $this->as('user@secure.test');
        self::assertSame(200, $this->call('PATCH', 'api/account.php', ['action' => 'close', 'current_password' => self::PASSWORD], $csrf)[0]);
        $csrf = $this->as(self::SUPER);
        self::assertSame(200, $this->change('user@secure.test', 'reactivate', $csrf)[0]);
        $this->cookie = $other;
        self::assertSame(401, $this->call('GET', 'api/account.php')[0]);
    }

    /** S-3 */
    public function testTheTrailKeepsARemovedMessageAndItsAudience(): void
    {
        $csrf = $this->as('helper@secure.test');
        $text = str_repeat('Meeting at nine. ', 17) . 'Come!';
        [, , $made] = $this->call('POST', 'api/announcements.php', ['message' => $text, 'days' => 1, 'audience' => 'ADMINS'], $csrf);
        self::assertSame(200, $this->call('DELETE', "api/announcements.php?id={$made['data']['id']}", null, $csrf)[0]);
        $event = $this->newestEvent();
        self::assertSame(['ANNOUNCE_REMOVE', "to admins: $text"], [$event['action'], $event['detail']]);
    }

    /** S-4: enough to recognise the case, not the address itself. */
    public function testADeletedAccountLeavesAMaskedEmail(): void
    {
        $id = $this->id('user@secure.test');
        $csrf = $this->as('user@secure.test');
        self::assertSame(200, $this->call('PATCH', 'api/account.php', ['action' => 'name', 'full_name' => 'Earlier Name'], $csrf)[0]);
        $csrf = $this->as(self::SUPER);
        self::assertSame(200, $this->call('DELETE', "api/users.php?id=$id", ['confirm' => 'user@secure.test'], $csrf)[0]);
        $event = $this->newestEvent();
        self::assertSame(['DELETE', "u***@secure.test, account $id"], [$event['action'], $event['detail']]);
        $trail = (string) json_encode($this->pdo()->query('SELECT * FROM account_events')->fetchAll());
        self::assertStringNotContainsString('user@secure.test', $trail);
        self::assertStringNotContainsString('Rafi User', $trail, 'a User\'s earlier name goes with the account');

        $id = $this->id('second@secure.test');
        $csrf = $this->as('second@secure.test');
        self::assertSame(200, $this->call('PATCH', 'api/account.php', ['action' => 'delete', 'current_password' => self::PASSWORD, 'confirm' => 'second@secure.test'], $csrf)[0]);
        $event = $this->newestEvent();
        self::assertSame(['SELF_DELETE', "s***@secure.test, account $id"], [$event['action'], $event['detail']]);
    }

    private function pending(string $name): void
    {
        $this->addUser("$name@secure.test", self::PASSWORD);
        $this->pdo()->exec("UPDATE users SET status = 'PENDING', full_name = 'Win a prize' WHERE email = '$name@secure.test'");
    }

    /** S-8 */
    public function testAnApprovedAndARejectedPersonGetOneEmail(): void
    {
        $this->pending('yes');
        $this->pending('no');
        $csrf = $this->as('helper@secure.test');
        foreach ([1, 2] as $click) {
            self::assertSame(200, $this->change('yes@secure.test', 'approve', $csrf)[0]);
            self::assertSame(200, $this->change('no@secure.test', 'reject', $csrf)[0]);
        }
        $mail = (string) file_get_contents($this->mail);
        self::assertSame(1, substr_count($mail, "To: yes@secure.test\nSubject: Your EcoSync account was approved"));
        self::assertSame(1, substr_count($mail, "To: no@secure.test\nSubject: Your EcoSync account was not approved"));
        self::assertStringContainsString('http://127.0.0.1/login.html', $mail);
        self::assertStringNotContainsString('Win a prize', $mail, 'the address is not confirmed, so the name a stranger typed stays out');
        self::assertStringNotContainsString('Helper', $mail, 'nor who decided');
        self::assertStringNotContainsString('/recover.html#', $mail);
        // Switching an account off and on is not an approval.
        self::assertSame(200, $this->change('yes@secure.test', 'deactivate', $csrf)[0]);
        self::assertSame(200, $this->change('yes@secure.test', 'reactivate', $csrf)[0]);
        self::assertSame(2, substr_count((string) file_get_contents($this->mail), 'To: '));
    }

    public function testAFailedMailNeverStopsTheApprovalOrASignUp(): void
    {
        $this->pending('yes');
        $csrf = $this->as('helper@secure.test');
        unlink($this->mail);
        mkdir($this->mail); // the mail program cannot write
        try {
            self::assertSame(200, $this->change('yes@secure.test', 'approve', $csrf)[0]);
            $this->cookie = '';
            $new = ['full_name' => 'Some Body', 'email' => 'fresh@secure.test', 'password' => 'Another@Pass26'];
            self::assertSame(201, $this->call('POST', 'api/auth/signup.php', $new, $this->csrf())[0]);
        } finally {
            rmdir($this->mail);
            touch($this->mail);
        }
        self::assertSame('ACTIVE', $this->pdo()->query("SELECT status FROM users WHERE email = 'yes@secure.test'")->fetchColumn());
    }

    /** SEC-11: the sign-up page itself does not tell who has an account. Its owner hears of it, at most once an hour. */
    public function testSigningUpWithAKnownAddressLooksLikeANewOne(): void
    {
        $signUp = function (string $email): array {
            $this->cookie = '';
            $started = microtime(true);
            [$status, , $body] = $this->call('POST', 'api/auth/signup.php', ['full_name' => 'Some Body', 'email' => $email, 'password' => 'Another@Pass26'], $this->csrf());
            return [$status, array_diff_key($body['data'], ['email' => 1]), array_keys($body['data']), (int) round(microtime(true) - $started)];
        };
        $hash = fn (): string => (string) $this->pdo()->query("SELECT CONCAT(full_name, password_hash, status) FROM users WHERE email = 'user@secure.test'")->fetchColumn();
        $before = $hash();
        $new = $signUp('fresh@secure.test');
        self::assertSame([201, ['status' => 'PENDING', 'verification_sent' => true]], [$new[0], $new[1]]);
        file_put_contents($this->mail, '');
        self::assertSame(array_slice($new, 0, 3), array_slice($signUp(' User@Secure.test'), 0, 3));
        self::assertSame(array_slice($new, 0, 3), array_slice($signUp('user@secure.test'), 0, 3));
        self::assertSame($before, $hash(), 'the account is as it was');
        $mail = (string) file_get_contents($this->mail);
        self::assertSame(1, substr_count($mail, 'To: '), 'one email an hour');
        self::assertStringContainsString("To: user@secure.test\nSubject: You already have an EcoSync account", $mail);
        self::assertStringNotContainsString('Some Body', $mail, 'no words of the stranger');

        // The notice a stranger caused leaves room for the team's decision.
        $signUp('fresh@secure.test');
        file_put_contents($this->mail, '');
        self::assertSame(200, $this->change('fresh@secure.test', 'approve', $this->as(self::SUPER))[0]);
        self::assertStringContainsString('was approved', (string) file_get_contents($this->mail));
        self::assertSame(409, $this->call('POST', 'api/auth/signup.php', ['full_name' => 'Boss Two', 'email' => 'user@secure.test', 'password' => 'Another@Pass26', 'role' => 'SUPER_ADMIN'], $this->csrf())[0]);
    }

    /** SEC-11: nor does signing in afterwards, by email or by the user name a new account would have. */
    public function testSigningInAfterASignUpGivesTheSameAnswerForAKnownAddress(): void
    {
        $post = function (string $path, array $body): array {
            $this->cookie = '';
            [$status, , $answer] = $this->call('POST', $path, $body, $this->csrf());
            return [$status, $answer['error'] ?? null];
        };
        $signIn = static fn (string $login, string $password): array => $post('api/auth/login.php', ['email' => $login, 'password' => $password]);
        $wrong = $signIn('user@secure.test', 'Another@Pass26');
        self::assertSame(401, $wrong[0], 'before any sign-up');
        foreach (['fresh@secure.test', 'user@secure.test'] as $email) {
            self::assertSame(201, $post('api/auth/signup.php', ['full_name' => 'Some Body', 'email' => $email, 'password' => 'Another@Pass26'])[0]);
        }
        $new = $signIn('fresh@secure.test', 'Another@Pass26');
        self::assertSame(403, $new[0]);
        self::assertSame($new, $signIn('user@secure.test', 'Another@Pass26'));
        self::assertSame($new, $signIn(' USER@secure.test ', 'Another@Pass26'));
        $name = (string) $this->pdo()->query("SELECT username FROM users WHERE email = 'fresh@secure.test'")->fetchColumn();
        self::assertSame($new, $signIn($name, 'Another@Pass26'));
        self::assertSame($wrong, $signIn('user@secure.test', 'Different@Pass26'), 'another password is still wrong');
        self::assertSame(200, $signIn('user@secure.test', self::PASSWORD)[0], 'the owner signs in as before');

        // Nothing readable is kept, and it ends after a week.
        $kept = $this->pdo()->query('SELECT digest FROM signup_echoes')->fetchAll(\PDO::FETCH_COLUMN);
        self::assertNotEmpty($kept);
        foreach ($kept as $digest) {
            self::assertMatchesRegularExpression('/^[0-9a-f]{64}$/D', $digest);
            self::assertNotSame(hash('sha256', "user@secure.test\0Another@Pass26"), $digest);
        }
        $this->pdo()->exec('UPDATE signup_echoes SET created_at = NOW() - INTERVAL 8 DAY');
        self::assertSame($wrong, $signIn('user@secure.test', 'Another@Pass26'));
    }

    /** SEC-11: neither does the time it takes. */
    public function testBothSignUpsTakeTheSameTime(): void
    {
        $took = [];
        foreach (['fresh@secure.test', 'user@secure.test'] as $email) {
            $this->cookie = '';
            $csrf = $this->csrf();
            $started = microtime(true);
            $this->call('POST', 'api/auth/signup.php', ['full_name' => 'Some Body', 'email' => $email, 'password' => 'Another@Pass26'], $csrf);
            $took[] = microtime(true) - $started;
        }
        self::assertGreaterThan(1.99, min($took));
        self::assertLessThan(0.4, abs($took[0] - $took[1]), implode(' and ', $took));
    }

    /** X4 through the real sign-in: strangers guess from 20 addresses; the owner's own place, and a reset link, still work. */
    public function testTheOwnerSignsInWhileOthersGuess(): void
    {
        $signIn = function (string $email, string $password): int {
            $this->cookie = '';
            return $this->call('POST', 'api/auth/login.php', ['email' => $email, 'password' => $password], $this->csrf())[0];
        };
        $attack = function (string $email): void {
            $this->pdo()->exec('DELETE FROM login_attempts');
            for ($i = 1; $i <= 20; $i++) {
                $this->pdo()->prepare('INSERT INTO login_attempts (email_hash, ip) VALUES (?, ?)')->execute([hash('sha256', $email), "198.51.100.$i"]);
            }
        };
        self::assertSame(200, $signIn('user@secure.test', self::PASSWORD), 'before the attack');
        $attack('user@secure.test');
        self::assertSame(200, $signIn('user@secure.test', self::PASSWORD), 'the owner, from a place they used before');

        // As right after the update: no place of anybody is known yet, so nobody is kept out.
        $this->pdo()->exec('DELETE FROM login_addresses');
        $attack('user@secure.test');
        self::assertSame(200, $signIn('user@secure.test', self::PASSWORD), 'no known place yet');

        $this->pdo()->exec("UPDATE login_addresses SET ip = '192.0.2.1'"); // the owner is somewhere new
        $attack('user@secure.test');
        self::assertSame(429, $signIn('user@secure.test', self::PASSWORD), 'a new place, even with the right password');
        self::assertSame(1, (int) $this->pdo()->query('SELECT COUNT(*) FROM login_addresses')->fetchColumn());
        $attack('nobody@secure.test');
        self::assertSame(429, $signIn('nobody@secure.test', self::PASSWORD), 'the same for a name without an account');

        $attack('user@secure.test');
        file_put_contents($this->mail, '');
        $this->cookie = '';
        $this->call('POST', 'api/auth/recover.php', ['action' => 'request', 'login' => 'user@secure.test'], $this->csrf());
        self::assertSame(1, preg_match('/#reset=([0-9a-f]{64})/', (string) file_get_contents($this->mail), $found));
        self::assertSame(200, $this->call('POST', 'api/auth/recover.php', ['action' => 'reset', 'token' => $found[1], 'password' => 'Another@Pass2026'], $this->csrf())[0]);
        self::assertSame(200, $signIn('user@secure.test', 'Another@Pass2026'), 'after the reset link');
    }

    public function testOnlyAWrongCurrentPasswordCountsAsATry(): void
    {
        $csrf = $this->as('user@secure.test');
        $try = fn (string $current, string $new): int => $this->call('PATCH', 'api/account.php', ['action' => 'password', 'current_password' => $current, 'new_password' => $new], $csrf)[0];
        for ($i = 1; $i <= 6; $i++) {
            self::assertSame(400, $try(self::PASSWORD, 'short'), "try $i: the new password is the problem, not the current one");
        }
        for ($i = 1; $i <= 5; $i++) {
            self::assertSame(403, $try('Wrong@Pass2026', 'short'), "guess $i");
            self::assertSame($i < 5 ? 400 : 429, $try(self::PASSWORD, 'short'), 'a try that does not count never forgives the guesses before it');
        }
    }
}
