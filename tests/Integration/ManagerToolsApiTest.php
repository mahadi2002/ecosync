<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Services\ManagerMail;

/**
 * Migration 034 over HTTP: a message has an audience, managers are emailed about new sign-ups and reports, an
 * account's history is only for those who manage it, and everybody can change their own name.
 */
final class ManagerToolsApiTest extends HttpApiTestCase
{
    private const PASSWORD = 'Manager@Api2026';
    private const SUPER = 'superadmin@ecosync.local';
    private string $mail = '';

    protected function setUp(): void
    {
        $pdo = $this->pdo();
        foreach (['login_attempts', 'account_events', 'problem_reports', 'announcements'] as $table) {
            $pdo->exec("DELETE FROM $table");
        }
        $pdo->exec("DELETE FROM users WHERE email LIKE '%@manager.test'");
        foreach (['user', 'helper', 'second'] as $name) {
            $this->addUser("$name@manager.test", self::PASSWORD);
        }
        $pdo->exec("UPDATE users SET role = 'ADMIN' WHERE email IN ('helper@manager.test', 'second@manager.test')");
        $pdo->exec("UPDATE users SET created_at = NOW() - INTERVAL 2 DAY"); // only this test's sign-ups count as recent
        $this->mail = (string) tempnam(sys_get_temp_dir(), 'ecomail');
        $this->startServer();
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        unlink($this->mail);
        $this->pdo()->exec("DELETE FROM users WHERE email LIKE '%@manager.test'");
    }

    protected function extraEnv(): string
    {
        return "MAIL_LOG={$this->mail}\nAPP_URL=http://127.0.0.1\n";
    }

    private function as(string $email): string
    {
        $this->cookie = '';
        return $this->logIn($email, $email === self::SUPER ? 'EcoSync@2026' : self::PASSWORD);
    }

    /** @return list<string> */
    private function bell(string $email): array
    {
        $this->as($email);
        return array_column($this->call('GET', 'api/notifications.php')[2]['data']['announcements'], 'message');
    }

    private function id(string $email): int
    {
        $stmt = $this->pdo()->prepare('SELECT id FROM users WHERE email = ?');
        $stmt->execute([$email]);
        return (int) $stmt->fetchColumn();
    }

    private function verify(string ...$names): void
    {
        foreach ($names as $name) {
            $this->pdo()->exec("UPDATE users SET email_verified_at = NOW() WHERE email = '$name@manager.test'");
        }
    }

    public function testAMessageReachesOnlyItsAudience(): void
    {
        $csrf = $this->as('helper@manager.test');
        self::assertSame(400, $this->call('POST', 'api/announcements.php', ['message' => 'x', 'days' => 1, 'audience' => 'SUPER_ADMIN'], $csrf)[0]);
        foreach (['EVERYONE', 'USERS', 'ADMINS'] as $audience) {
            self::assertSame(201, $this->call('POST', 'api/announcements.php', ['message' => $audience, 'days' => 1, 'audience' => $audience], $csrf)[0]);
        }
        self::assertSame(['ADMINS', 'USERS', 'EVERYONE'], array_column($this->call('GET', 'api/announcements.php')[2]['data'], 'audience'));
        self::assertSame(['USERS', 'EVERYONE'], $this->bell('user@manager.test'));
        self::assertSame(['ADMINS', 'EVERYONE'], $this->bell('second@manager.test'));
        self::assertSame(['ADMINS', 'EVERYONE'], $this->bell(self::SUPER));
        self::assertSame([], $this->bell('helper@manager.test'), 'not their own');
    }

    public function testManagersAreEmailedAboutASignUpAndAReport(): void
    {
        $this->verify('helper'); // the second Admin has not confirmed an address, so gets nothing
        $this->cookie = '';
        [$status] = $this->call('POST', 'api/auth/signup.php', ['full_name' => 'Rafi Ahmed', 'email' => 'new@manager.test', 'password' => self::PASSWORD], $this->csrf());
        self::assertSame(201, $status);
        $csrf = $this->as('user@manager.test');
        self::assertSame(201, $this->call('POST', 'api/problems.php', ['subject' => "Fan https://evil.test/login\r\nBcc: x@manager.test", 'message' => 'My private words'], $csrf)[0]);

        $mail = (string) file_get_contents($this->mail);
        self::assertSame(1, substr_count($mail, 'New EcoSync account waiting: Rafi Ahmed'));
        self::assertStringContainsString('http://127.0.0.1/users.html#approvals', $mail);
        self::assertStringContainsString('http://127.0.0.1/users.html#reports', $mail);
        self::assertStringNotContainsString('My private words', $mail, 'the message itself stays in the panel');
        self::assertStringNotContainsString("\nBcc:", $mail);
        self::assertStringNotContainsString('evil.test', $mail, 'no foreign link in our own mail');
        self::assertStringNotContainsString('second@manager.test', $mail);
        self::assertStringNotContainsString(self::PASSWORD, $mail);
    }

    public function testAManagerSwitchesTheEmailsOffAndAUserCannot(): void
    {
        $this->verify('helper');
        $csrf = $this->as('user@manager.test');
        self::assertSame(403, $this->call('PATCH', 'api/account.php', ['action' => 'notify', 'on' => true], $csrf)[0]);
        self::assertArrayNotHasKey('notify_email', $this->call('GET', 'api/account.php')[2]['data']);
        $csrf = $this->as('helper@manager.test');
        self::assertSame(400, $this->call('PATCH', 'api/account.php', ['action' => 'notify', 'on' => 'no'], $csrf)[0]);
        self::assertSame(['notify_email' => false], $this->call('PATCH', 'api/account.php', ['action' => 'notify', 'on' => false], $csrf)[2]['data']);
        self::assertFalse($this->call('GET', 'api/account.php')[2]['data']['notify_email']);
        $csrf = $this->as('user@manager.test');
        self::assertSame(201, $this->call('POST', 'api/problems.php', ['subject' => 'Quiet', 'message' => 'x'], $csrf)[0]);
        self::assertStringNotContainsString('Quiet', (string) file_get_contents($this->mail));
    }

    public function testNobodyCanFloodTheInboxes(): void
    {
        $this->verify('helper');
        $user = $this->id('user@manager.test');
        $insert = $this->pdo()->prepare("INSERT INTO problem_reports (user_id, subject, message) VALUES (?, 'old', 'x')");
        for ($i = 0; $i < ManagerMail::PER_HOUR; $i++) {
            $insert->execute([$this->id('second@manager.test')]);
        }
        $csrf = $this->as('user@manager.test');
        self::assertSame(201, $this->call('POST', 'api/problems.php', ['subject' => 'Number eleven', 'message' => 'x'], $csrf)[0], 'the report itself is kept');
        self::assertStringNotContainsString('Number eleven', (string) file_get_contents($this->mail));
        self::assertGreaterThan(0, $user);
    }

    public function testAnAccountsHistoryIsForItsManagers(): void
    {
        $user = $this->id('user@manager.test');
        $second = $this->id('second@manager.test');
        $csrf = $this->as(self::SUPER);
        foreach (['deactivate', 'reactivate'] as $action) {
            self::assertSame(200, $this->call('PATCH', "api/users.php?id=$user", ['action' => $action], $csrf)[0]);
        }
        $this->as('helper@manager.test');
        [, , $events] = $this->call('GET', "api/users.php?view=events&user=$user");
        self::assertSame(['REACTIVATE', 'DEACTIVATE'], array_column($events['data'], 'action'));
        self::assertSame(404, $this->call('GET', "api/users.php?view=events&user=$second")[0], 'an Admin does not manage Admins');
        self::assertSame(400, $this->call('GET', 'api/users.php?view=events&user=x')[0]);
        self::assertSame(200, $this->call('GET', 'api/account.php')[0]);
        $this->as(self::SUPER);
        self::assertSame(1, $this->call('GET', 'api/account.php')[2]['data']['work']['DEACTIVATE']);
        $this->as('user@manager.test');
        self::assertSame(403, $this->call('GET', "api/users.php?view=events&user=$user")[0]);
    }

    public function testEverybodyChangesTheirOwnName(): void
    {
        $csrf = $this->as('user@manager.test');
        foreach (['', 'x', 'See www.evil.example', "Two\nlines", str_repeat('a', 101), 5] as $bad) {
            self::assertSame(400, $this->call('PATCH', 'api/account.php', ['action' => 'name', 'full_name' => $bad], $csrf)[0], (string) json_encode($bad));
        }
        self::assertSame('Rafi A. Khan', $this->call('PATCH', 'api/account.php', ['action' => 'name', 'full_name' => '  Rafi A. Khan '], $csrf)[2]['data']['full_name']);
        self::assertSame('Rafi A. Khan', $this->call('GET', 'api/auth/me.php')[2]['data']['user']['full_name']);
        self::assertSame(403, $this->call('PATCH', 'api/account.php', ['action' => 'name', 'full_name' => 'No Token'])[0]);
    }
}
