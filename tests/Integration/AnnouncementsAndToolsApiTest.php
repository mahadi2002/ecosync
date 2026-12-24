<?php
declare(strict_types=1);

namespace Tests\Integration;

/**
 * Migration 028's features over HTTP: announcements reach every User's bell, a manager sends a reset link, a User sets
 * a private monthly budget and turns a whole room off. Each rule is checked on the server.
 */
final class AnnouncementsAndToolsApiTest extends HttpApiTestCase
{
    private const PASSWORD = 'Tools@Api2026';
    private const SUPER = ['superadmin@ecosync.local', 'EcoSync@2026'];

    protected function setUp(): void
    {
        $pdo = $this->pdo();
        foreach (['login_attempts', 'account_events', 'problem_reports', 'announcements'] as $table) {
            $pdo->exec("DELETE FROM $table");
        }
        $this->addUser('rafi@tools.test', self::PASSWORD);
        $this->addUser('helper@tools.test', self::PASSWORD);
        $pdo->exec("UPDATE users SET role = 'ADMIN' WHERE email = 'helper@tools.test'");
        $this->startServer();
    }

    private function as(string $email, string $password = self::PASSWORD): string
    {
        $this->cookie = '';
        return $this->logIn($email, $password);
    }

    private function id(string $email): int
    {
        $stmt = $this->pdo()->prepare('SELECT id FROM users WHERE email = ?');
        $stmt->execute([$email]);
        return (int) $stmt->fetchColumn();
    }

    public function testAnnouncements(): void
    {
        $csrf = $this->as(...self::SUPER);
        self::assertSame(403, $this->call('POST', 'api/announcements.php', ['message' => 'x', 'days' => 1])[0], 'CSRF');
        foreach ([['message' => '  ', 'days' => 1], ['message' => str_repeat('a', 301), 'days' => 1], ['message' => 'x', 'days' => 31], ['message' => 'x', 'days' => '3'], []] as $bad) {
            self::assertContains($this->call('POST', 'api/announcements.php', $bad, $csrf)[0], [400, 422], json_encode($bad) ?: '');
        }
        [$status, , $made] = $this->call('POST', 'api/announcements.php', ['message' => "Maintenance on\n Friday <b>9 pm</b>", 'days' => 3], $csrf);
        self::assertSame(201, $status);
        $first = (int) $made['data']['id'];

        // An Admin adds one and removes only their own.
        $csrf = $this->as('helper@tools.test');
        self::assertSame(201, $this->call('POST', 'api/announcements.php', ['message' => 'New: monthly budgets', 'days' => 1], $csrf)[0]);
        [, , $list] = $this->call('GET', 'api/announcements.php');
        self::assertSame([true, false], array_column($list['data'], 'can_remove'));
        $second = (int) $list['data'][0]['id'];
        self::assertSame(403, $this->call('DELETE', "api/announcements.php?id=$first", null, $csrf)[0], "not the Super Admin's");
        self::assertSame([], $this->call('GET', 'api/notifications.php')[2]['data']['announcements'], 'these are for Users');

        // A User reads them in the bell, and only a User's own look clears them.
        $csrf = $this->as('rafi@tools.test');
        self::assertSame(403, $this->call('GET', 'api/announcements.php')[0]);
        self::assertSame(403, $this->call('POST', 'api/announcements.php', ['message' => 'I am a User', 'days' => 1], $csrf)[0]);
        self::assertSame(403, $this->call('DELETE', "api/announcements.php?id=$first", null, $csrf)[0]);
        [, , $bell] = $this->call('GET', 'api/notifications.php');
        self::assertSame(['New: monthly budgets', 'Maintenance on Friday <b>9 pm</b>'], array_column($bell['data']['announcements'], 'message'));
        self::assertSame([true, true], array_column($bell['data']['announcements'], 'unread'));
        self::assertArrayNotHasKey('author', $bell['data']['announcements'][0]);
        [, , $bell] = $this->call('PATCH', 'api/notifications.php', ['announcements_up_to' => $first], $csrf);
        self::assertSame([true, false], array_column($bell['data']['announcements'], 'unread'));
        $this->call('PATCH', 'api/notifications.php', ['announcements_up_to' => 999999], $csrf);
        self::assertSame($second, (int) $this->pdo()->query("SELECT announcement_seen_id FROM users WHERE email = 'rafi@tools.test'")->fetchColumn(), 'a made-up id cannot hide later ones');

        // An ended one is gone; the Super Admin removes any.
        $this->pdo()->exec("UPDATE announcements SET ends_at = NOW() - INTERVAL 1 MINUTE WHERE id = $first");
        [, , $bell] = $this->call('GET', 'api/notifications.php');
        self::assertSame([$second], array_column($bell['data']['announcements'], 'id'));
        $csrf = $this->as(...self::SUPER);
        self::assertSame(200, $this->call('DELETE', "api/announcements.php?id=$second", null, $csrf)[0]);
        self::assertSame(404, $this->call('DELETE', "api/announcements.php?id=$second", null, $csrf)[0]);
        for ($i = 0; $i < 5; $i++) {
            self::assertSame(201, $this->call('POST', 'api/announcements.php', ['message' => "n$i", 'days' => 1], $csrf)[0]);
        }
        self::assertSame(409, $this->call('POST', 'api/announcements.php', ['message' => 'one too many', 'days' => 1], $csrf)[0]);
    }

    public function testTheBudgetIsTheUsersOwnBusiness(): void
    {
        $csrf = $this->as('rafi@tools.test');
        foreach ([0, -5, 1.5, '2000', 10_000_001] as $bad) {
            self::assertContains($this->call('PATCH', 'api/account.php', ['action' => 'budget', 'monthly_budget_bdt' => $bad], $csrf)[0], [400, 422], var_export($bad, true));
        }
        self::assertSame(200, $this->call('PATCH', 'api/account.php', ['action' => 'budget', 'monthly_budget_bdt' => 2000], $csrf)[0]);
        [, , $me] = $this->call('GET', 'api/auth/me.php');
        self::assertSame(2000, $me['data']['user']['monthly_budget_bdt']);
        $csrf = $this->as(...self::SUPER);
        self::assertStringNotContainsString('budget', (string) json_encode($this->call('GET', 'api/users.php')[2]), 'managers never see it');
        self::assertSame(403, $this->call('PATCH', 'api/account.php', ['action' => 'budget', 'monthly_budget_bdt' => 5], $csrf)[0]);
        $csrf = $this->as('rafi@tools.test');
        self::assertSame(200, $this->call('PATCH', 'api/account.php', ['action' => 'budget', 'monthly_budget_bdt' => null], $csrf)[0]);
        self::assertNull($this->call('GET', 'api/auth/me.php')[2]['data']['user']['monthly_budget_bdt']);
    }

    public function testOnlyTheRightManagerSendsAResetLink(): void
    {
        $rafi = $this->id('rafi@tools.test');
        $csrf = $this->as('rafi@tools.test');
        self::assertSame(403, $this->call('PATCH', "api/users.php?id=$rafi", ['action' => 'send_reset'], $csrf)[0], 'a User');
        $csrf = $this->as('helper@tools.test');
        self::assertSame(409, $this->call('PATCH', 'api/users.php?id=' . $this->id(self::SUPER[0]), ['action' => 'send_reset'], $csrf)[0], 'never the Super Admin');
        self::assertSame(409, $this->call('PATCH', 'api/users.php?id=' . $this->id('uiu@ecosync.local'), ['action' => 'send_reset'], $csrf)[0], 'no real mailbox');
        self::assertSame(0, (int) $this->pdo()->query("SELECT COUNT(*) FROM account_events WHERE action = 'RESET_LINK'")->fetchColumn(), 'nothing sent, nothing recorded');
    }

    public function testTurnARoomOff(): void
    {
        $pdo = $this->pdo();
        $zone = (int) $pdo->query("SELECT zone_id FROM devices WHERE safety_critical = 1 ORDER BY id LIMIT 1")->fetchColumn();
        $before = $pdo->query("SELECT id, state, override_until FROM devices WHERE zone_id = $zone")->fetchAll(\PDO::FETCH_ASSOC);
        $pdo->exec("UPDATE devices SET state = 'ON' WHERE zone_id = $zone");
        $others = (int) $pdo->query("SELECT COUNT(*) FROM devices WHERE zone_id = $zone AND safety_critical = 0")->fetchColumn();
        $elsewhere = $pdo->query("SELECT GROUP_CONCAT(state ORDER BY id) FROM devices WHERE zone_id <> $zone")->fetchColumn();
        self::assertGreaterThan(0, $others);

        $csrf = $this->as('rafi@tools.test');
        self::assertSame(403, $this->call('POST', "api/devices/room-off.php?id=$zone", [], $csrf)[0], "somebody else's room");
        self::assertSame(404, $this->call('POST', 'api/devices/room-off.php?id=999999', [], $csrf)[0]);
        $csrf = $this->as(...self::SUPER);
        self::assertSame(403, $this->call('POST', "api/devices/room-off.php?id=$zone", [], $csrf)[0], 'a manager');

        $csrf = $this->as('uiu@ecosync.local', 'EcoSync@2026');
        self::assertSame(403, $this->call('POST', "api/devices/room-off.php?id=$zone")[0], 'CSRF');
        [$status, , $done] = $this->call('POST', "api/devices/room-off.php?id=$zone", [], $csrf);
        self::assertSame([200, $others], [$status, $done['data']['switched']]);
        self::assertSame(0, (int) $pdo->query("SELECT COUNT(*) FROM devices WHERE zone_id = $zone AND safety_critical = 0 AND state <> 'OFF'")->fetchColumn());
        self::assertSame(0, (int) $pdo->query("SELECT COUNT(*) FROM devices WHERE zone_id = $zone AND safety_critical = 1 AND state <> 'ON'")->fetchColumn(), 'safety-critical stays on');
        self::assertSame($pdo->query("SELECT name FROM devices WHERE zone_id = $zone AND safety_critical = 1 ORDER BY id")->fetchAll(\PDO::FETCH_COLUMN), $done['data']['kept_on']);
        self::assertSame($elsewhere, $pdo->query("SELECT GROUP_CONCAT(state ORDER BY id) FROM devices WHERE zone_id <> $zone")->fetchColumn(), 'no other room changes');
        self::assertSame(0, $this->call('POST', "api/devices/room-off.php?id=$zone", [], $csrf)[2]['data']['switched'], 'a double click is harmless');

        $restore = $pdo->prepare('UPDATE devices SET state = ?, override_until = ? WHERE id = ?');
        foreach ($before as $d) {
            $restore->execute([$d['state'], $d['override_until'], $d['id']]);
        }
        $pdo->exec("DELETE FROM device_state_log WHERE source = 'MANUAL'");
    }
}
