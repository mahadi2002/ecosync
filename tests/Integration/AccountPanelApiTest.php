<?php
declare(strict_types=1);

namespace Tests\Integration;

/**
 * CR-002, the account panel over HTTP: the Super Admin adds and removes Admins, an Admin approves Users and handles
 * their reports, a User reports a problem and reads the reply. Every write needs the CSRF token, every rule is checked
 * on the server, and the header counts follow.
 */
final class AccountPanelApiTest extends HttpApiTestCase
{
    private const PASSWORD = 'Panel@Api2026';
    private const SUPER = ['superadmin@ecosync.local', 'EcoSync@2026'];

    protected function setUp(): void
    {
        $pdo = $this->pdo();
        foreach (['login_attempts', 'account_events', 'problem_reports'] as $table) {
            $pdo->exec("DELETE FROM $table");
        }
        $this->addUser('helper@panel.test', self::PASSWORD);
        $this->addUser('rafi@panel.test', self::PASSWORD);
        $pdo->exec("DELETE FROM users WHERE email = 'waiting@panel.test'");
        $pdo->exec("INSERT INTO users (full_name, email, password_hash, role, status) VALUES ('Waiting', 'waiting@panel.test', 'x', 'USER', 'PENDING')");
        $this->startServer();
    }

    private function id(string $email): int
    {
        $stmt = $this->pdo()->prepare('SELECT id FROM users WHERE email = ?');
        $stmt->execute([$email]);
        return (int) $stmt->fetchColumn();
    }

    private function signOut(): void
    {
        $this->cookie = '';
    }

    /** No mail reaches a .test address, so its account waits for the team. */
    protected function extraEnv(): string
    {
        return "MAIL_LOG=\n";
    }

    public function testTheWholePanelFlow(): void
    {
        // A User reports a problem and is no account manager.
        $csrf = $this->logIn('rafi@panel.test', self::PASSWORD);
        self::assertSame(403, $this->call('POST', 'api/problems.php', ['subject' => 'Hi', 'message' => 'x'])[0], 'CSRF');
        [$status, , $made] = $this->call('POST', 'api/problems.php', ['subject' => '<b>Cannot add a room</b>', 'message' => 'It says 403'], $csrf);
        self::assertSame(201, $status);
        $report = (int) $made['data']['id'];
        self::assertSame('<b>Cannot add a room</b>', $made['data']['subject'], 'stored as plain text; the page shows it with textContent');
        self::assertSame(403, $this->call('GET', 'api/users.php')[0], 'a User has no account panel');
        self::assertSame(403, $this->call('PATCH', "api/problems.php?id=$report", ['status' => 'RESOLVED'], $csrf)[0]);

        // The Super Admin adds an Admin by email; nothing without the token.
        $this->signOut();
        $csrf = $this->logIn(...self::SUPER);
        [, , $counts] = $this->call('GET', 'api/users.php?view=counts');
        self::assertSame(['pending' => 1, 'open_reports' => 1], $counts['data']);
        self::assertSame(403, $this->call('POST', 'api/users.php', ['action' => 'make_admin', 'email' => 'helper@panel.test'])[0], 'CSRF');
        [$status, , $promoted] = $this->call('POST', 'api/users.php', ['action' => 'make_admin', 'email' => 'helper@panel.test'], $csrf);
        self::assertSame([200, 'ADMIN'], [$status, $promoted['data']['role']]);
        self::assertSame(422, $this->call('POST', 'api/users.php', ['action' => 'make_admin', 'email' => 'waiting@panel.test'], $csrf)[0], 'not active');
        self::assertSame(404, $this->call('POST', 'api/users.php', ['action' => 'make_admin', 'email' => 'nobody@panel.test'], $csrf)[0]);
        self::assertSame(409, $this->call('PATCH', 'api/users.php?id=' . $this->id('superadmin@ecosync.local'), ['action' => 'deactivate'], $csrf)[0], 'never the Super Admin');

        // The new Admin approves a User, handles the report, and cannot touch Admins.
        $this->signOut();
        $csrf = $this->logIn('helper@panel.test', self::PASSWORD);
        [, , $list] = $this->call('GET', 'api/users.php');
        self::assertNotContains('superadmin@ecosync.local', array_column($list['data'], 'email'), 'an Admin lists Users only');
        self::assertNotContains('helper@panel.test', array_column($list['data'], 'email'));
        self::assertSame(200, $this->call('PATCH', 'api/users.php?id=' . $this->id('waiting@panel.test'), ['action' => 'approve'], $csrf)[0]);
        self::assertSame(403, $this->call('POST', 'api/users.php', ['action' => 'make_admin', 'email' => 'rafi@panel.test'], $csrf)[0], 'an Admin adds no Admin');
        self::assertSame(409, $this->call('PATCH', 'api/users.php?id=' . $this->id('superadmin@ecosync.local'), ['action' => 'deactivate'], $csrf)[0], 'nor touches the Super Admin');
        [, , $open] = $this->call('GET', 'api/problems.php?status=OPEN');
        self::assertSame([$report], array_column($open['data'], 'id'));
        [$status, , $done] = $this->call('PATCH', "api/problems.php?id=$report", ['status' => 'RESOLVED', 'reply' => 'Fixed'], $csrf);
        self::assertSame([200, 'RESOLVED'], [$status, $done['data']['status']]);
        [, , $mine] = $this->call('GET', 'api/users.php?view=events');
        self::assertSame(['REPORT_RESOLVE', 'REPORT_REPLY', 'APPROVE'], array_column($mine['data'], 'action'), 'an Admin sees the actions they performed');
        self::assertSame(403, $this->call('GET', 'api/dashboard.php')[0], 'and no Space data');

        // The User reads the reply; the Super Admin sees every action and removes the Admin again.
        $this->signOut();
        $this->logIn('rafi@panel.test', self::PASSWORD);
        [, , $mine] = $this->call('GET', 'api/problems.php');
        self::assertSame(['RESOLVED', 'Fixed', 'Test Operator'], [$mine['data'][0]['status'], $mine['data'][0]['reply'], $mine['data'][0]['replied_by']]);

        $this->signOut();
        $csrf = $this->logIn(...self::SUPER);
        [, , $all] = $this->call('GET', 'api/users.php?view=events');
        self::assertSame(['REPORT_RESOLVE', 'REPORT_REPLY', 'APPROVE', 'PROMOTE_ADMIN'], array_column($all['data'], 'action'));
        [$status, , $demoted] = $this->call('PATCH', 'api/users.php?id=' . $this->id('helper@panel.test'), ['action' => 'make_user'], $csrf);
        self::assertSame([200, 'USER'], [$status, $demoted['data']['role']]);
        [, , $counts] = $this->call('GET', 'api/users.php?view=counts');
        self::assertSame(['pending' => 0, 'open_reports' => 0], $counts['data']);
    }
}
