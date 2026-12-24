<?php
declare(strict_types=1);

namespace Tests\Integration;

/** Only the Super Admin deletes an account; its places go with it and nobody else's do. */
final class DeleteAccountApiTest extends HttpApiTestCase
{
    private const PASSWORD = 'Delete@Api2026';

    protected function setUp(): void
    {
        $this->pdo()->exec('DELETE FROM login_attempts');
        $this->pdo()->exec('DELETE FROM account_events');
        foreach (['leaving', 'staying', 'boss'] as $name) {
            $this->addUser("$name@delete.test", self::PASSWORD);
        }
        $this->pdo()->exec("UPDATE users SET role = 'ADMIN' WHERE email = 'boss@delete.test'");
        $this->startServer();
    }

    private function id(string $email): int
    {
        return (int) $this->pdo()->query("SELECT id FROM users WHERE email = " . $this->pdo()->quote($email))->fetchColumn();
    }

    private function rows(string $sql): int
    {
        return (int) $this->pdo()->query("SELECT COUNT(*) FROM $sql")->fetchColumn();
    }

    /** A place with a floor, unit, room, device and history; optionally rooms set aside from it (CR-005). */
    private function place(int $owner, ?int $parkedFor = null): int
    {
        $pdo = $this->pdo();
        $pdo->prepare("INSERT INTO sites (name, type, created_by, parked_for) VALUES ('P', 'HOME', ?, ?)")->execute([$parkedFor === null ? $owner : null, $parkedFor]);
        $site = (int) $pdo->lastInsertId();
        $pdo->exec("INSERT INTO floors (site_id, label, sort_order) VALUES ($site, 'G', 0)");
        $floor = (int) $pdo->lastInsertId();
        $pdo->exec("INSERT INTO units (floor_id, site_id, name) VALUES ($floor, $site, 'U')");
        $unit = (int) $pdo->lastInsertId();
        $pdo->exec("INSERT INTO zones (name, floor, type, site_id, unit_id, qr_token) VALUES ('R$site', 0, 'HOME_ROOM', $site, $unit, '" . bin2hex(random_bytes(16)) . "')");
        $zone = (int) $pdo->lastInsertId();
        $pdo->exec("INSERT INTO devices (name, zone_id, category, rated_watt, state) VALUES ('Fan', $zone, 'FAN', 75, 'ON')");
        $device = (int) $pdo->lastInsertId();
        $pdo->exec("INSERT INTO device_state_log (device_id, from_state, to_state, source, user_id) VALUES ($device, 'OFF', 'ON', 'MANUAL', $owner)");
        return $site;
    }

    public function testOnlyTheSuperAdminMayDelete(): void
    {
        $leaving = $this->id('leaving@delete.test');
        self::assertSame(401, $this->call('DELETE', "api/users.php?id=$leaving", ['confirm' => 'leaving@delete.test'])[0], 'a guest');
        foreach (['staying@delete.test' => 'a User', 'boss@delete.test' => 'an Admin'] as $email => $who) {
            $this->cookie = '';
            $csrf = $this->logIn($email, self::PASSWORD);
            self::assertSame(403, $this->call('DELETE', "api/users.php?id=$leaving", ['confirm' => 'leaving@delete.test'], $csrf)[0], $who);
        }
        self::assertSame($leaving, $this->id('leaving@delete.test'));
    }

    public function testDeletesTheAccountAndItsPlacesAndNothingElse(): void
    {
        $leaving = $this->id('leaving@delete.test');
        $staying = $this->id('staying@delete.test');
        $gone = $this->place($leaving);
        $aside = $this->place($leaving, $gone);
        $kept = $this->place($staying);
        $before = ['sites' => $this->rows('sites'), 'devices' => $this->rows('devices')];

        $csrf = $this->logIn('superadmin@ecosync.local', 'EcoSync@2026');
        $url = "api/users.php?id=$leaving";
        self::assertSame(403, $this->call('DELETE', $url, ['confirm' => 'leaving@delete.test'])[0], 'CSRF');
        self::assertSame(400, $this->call('DELETE', $url, [], $csrf)[0], 'no email typed');
        self::assertSame(400, $this->call('DELETE', $url, ['confirm' => 'staying@delete.test'], $csrf)[0], 'the wrong email');
        self::assertSame($leaving, $this->id('leaving@delete.test'));

        self::assertSame(200, $this->call('DELETE', $url, ['confirm' => ' Leaving@delete.test '], $csrf)[0]);
        self::assertSame(0, $this->id('leaving@delete.test'));
        self::assertSame(0, $this->rows("sites WHERE id IN ($gone, $aside)"));
        self::assertSame(1, $this->rows("sites WHERE id = $kept"));
        self::assertSame(['sites' => $before['sites'] - 2, 'devices' => $before['devices'] - 2], ['sites' => $this->rows('sites'), 'devices' => $this->rows('devices')]);
        self::assertSame(404, $this->call('DELETE', $url, ['confirm' => 'leaving@delete.test'], $csrf)[0], 'a second click');
        [, , $events] = $this->call('GET', 'api/users.php?view=events');
        self::assertSame(['DELETE', 'Test Operator'], [$events['data'][0]['action'], $events['data'][0]['target']], 'the trail keeps the name');
        $this->pdo()->exec("DELETE d FROM devices d JOIN zones z ON z.id = d.zone_id WHERE z.site_id = $kept");
        foreach (['zones', 'units', 'floors'] as $table) {
            $this->pdo()->exec("DELETE FROM $table WHERE site_id = $kept");
        }
        $this->pdo()->exec("DELETE FROM sites WHERE id = $kept");
    }

    public function testTheSuperAdminAndTheBuildingAccountStay(): void
    {
        $csrf = $this->logIn('superadmin@ecosync.local', 'EcoSync@2026');
        [, , $list] = $this->call('GET', 'api/users.php');
        $deletable = array_column($list['data'], 'deletable', 'email');
        self::assertSame([false, false, true], [$deletable['superadmin@ecosync.local'], $deletable['uiu@ecosync.local'], $deletable['leaving@delete.test']]);
        foreach (['superadmin@ecosync.local', 'uiu@ecosync.local'] as $email) {
            self::assertSame(409, $this->call('DELETE', 'api/users.php?id=' . $this->id($email), ['confirm' => $email], $csrf)[0], $email);
        }
    }

    public function testTheTrailStillNamesADeletedAdmin(): void
    {
        $boss = $this->id('boss@delete.test');
        $this->pdo()->exec("UPDATE users SET full_name = 'Boss Person' WHERE id = $boss");
        $this->pdo()->exec("UPDATE users SET full_name = 'Leaving Person' WHERE email = 'leaving@delete.test'");
        $this->pdo()->exec("INSERT INTO account_events (actor_user_id, target_user_id, action) VALUES ($boss, {$this->id('leaving@delete.test')}, 'DEACTIVATE')");
        $csrf = $this->logIn('superadmin@ecosync.local', 'EcoSync@2026');
        $gone = $this->id('leaving@delete.test');
        foreach (['boss@delete.test', 'leaving@delete.test'] as $email) {
            self::assertSame(200, $this->call('DELETE', 'api/users.php?id=' . $this->id($email), ['confirm' => $email], $csrf)[0]);
        }
        [, , $events] = $this->call('GET', 'api/users.php?view=events');
        $old = array_values(array_filter($events['data'], static fn (array $e): bool => $e['action'] === 'DEACTIVATE'))[0];
        // The number tells two people with one name apart.
        self::assertSame(["Boss Person (account $boss)", "Leaving Person (account $gone)"], [$old['actor'], $old['target']]);
    }

    public function testASecondDeletionOfTheSameAccountDoesNothing(): void
    {
        $users = new \App\Repositories\UserRepository($this->pdo());
        $id = $this->id('leaving@delete.test');
        self::assertTrue($users->deleteWithPlaces($id));
        self::assertFalse($users->deleteWithPlaces($id), 'the click that lost the race: no second audit row');
    }

    public function testAPersonDeletesTheirOwnAccountWithThePasswordAndTheEmail(): void
    {
        $id = $this->id('leaving@delete.test');
        $site = $this->place($id);
        $other = $this->place($this->id('staying@delete.test'));
        self::assertSame(401, $this->call('PATCH', 'api/account.php', ['action' => 'delete'], $this->csrf())[0], 'a guest');

        $csrf = $this->logIn('leaving@delete.test', self::PASSWORD);
        $ask = fn (string $password, string $email): int => $this->call('PATCH', 'api/account.php', ['action' => 'delete', 'current_password' => $password, 'confirm' => $email], $csrf)[0];
        self::assertSame(403, $ask('wrong-password', 'leaving@delete.test'));
        self::assertSame(400, $ask(self::PASSWORD, 'staying@delete.test'), 'another email');
        self::assertSame($id, $this->id('leaving@delete.test'), 'nothing happened yet');

        self::assertSame(200, $ask(self::PASSWORD, ' Leaving@Delete.test '));
        self::assertSame(0, $this->id('leaving@delete.test'));
        self::assertSame([0, 1], [$this->rows("sites WHERE id = $site"), $this->rows("sites WHERE id = $other")]);
        self::assertSame(401, $this->call('GET', 'api/account.php')[0], 'signed out');
        self::assertSame(1, $this->rows("account_events WHERE action = 'SELF_DELETE' AND actor_user_id IS NULL AND target_name IS NOT NULL"));
    }

    public function testClosingKeepsEverythingAndTheTeamCanReopen(): void
    {
        $id = $this->id('leaving@delete.test');
        $site = $this->place($id);
        $csrf = $this->logIn('leaving@delete.test', self::PASSWORD);
        self::assertSame(200, $this->call('PATCH', 'api/account.php', ['action' => 'close', 'current_password' => self::PASSWORD], $csrf)[0]);
        self::assertSame([1, 1], [$this->rows("users WHERE id = $id AND status = 'INACTIVE'"), $this->rows("sites WHERE id = $site")]);
        $again = $this->call('POST', 'api/auth/login.php', ['email' => 'leaving@delete.test', 'password' => self::PASSWORD], $this->csrf());
        self::assertSame(403, $again[0]);
        self::assertStringContainsString('not active', (string) $again[2]['error']);

        $csrf = $this->logIn('boss@delete.test', self::PASSWORD);
        self::assertSame(200, $this->call('PATCH', "api/users.php?id=$id", ['action' => 'reactivate'], $csrf)[0]);
    }

    public function testTheSuperAdminAndTheBuildingsAccountCannotLeave(): void
    {
        $hash = password_hash(self::PASSWORD, PASSWORD_BCRYPT, ['cost' => 4]);
        $this->pdo()->prepare("UPDATE users SET password_hash = ? WHERE role = 'SUPER_ADMIN' OR id = (SELECT created_by FROM sites ORDER BY id LIMIT 1)")->execute([$hash]);
        $boss = (string) $this->pdo()->query("SELECT email FROM users WHERE role = 'SUPER_ADMIN'")->fetchColumn();
        $owner = (string) $this->pdo()->query('SELECT u.email FROM sites s JOIN users u ON u.id = s.created_by ORDER BY s.id LIMIT 1')->fetchColumn();
        foreach ([$boss => 403, $owner => 409] as $email => $status) {
            $csrf = $this->logIn($email, self::PASSWORD);
            foreach (['close', 'delete'] as $action) {
                self::assertSame($status, $this->call('PATCH', 'api/account.php', ['action' => $action, 'current_password' => self::PASSWORD, 'confirm' => $email], $csrf)[0], "$email $action");
            }
        }
    }

    public function testALongHistoryIsDeletedAndTheNeighboursStays(): void
    {
        $mine = $this->place($this->id('leaving@delete.test'));
        $other = $this->place($this->id('staying@delete.test'));
        $device = fn (int $site): int => (int) $this->pdo()->query("SELECT d.id FROM devices d JOIN zones z ON z.id = d.zone_id WHERE z.site_id = $site LIMIT 1")->fetchColumn();
        [$gone, $stays] = [$device($mine), $device($other)];
        foreach ([$gone => 12000, $stays => 20] as $id => $rows) {
            $this->pdo()->exec("INSERT INTO energy_readings (device_id, watts, sim_time) SELECT $id, 100, '2025-01-01' + INTERVAL seq MINUTE FROM seq_1_to_$rows");
        }
        $csrf = $this->logIn('leaving@delete.test', self::PASSWORD);
        self::assertSame(200, $this->call('PATCH', 'api/account.php', ['action' => 'delete', 'current_password' => self::PASSWORD, 'confirm' => 'leaving@delete.test'], $csrf)[0]);
        self::assertSame(0, $this->rows("energy_readings WHERE device_id = $gone"));
        self::assertGreaterThanOrEqual(20, $this->rows("energy_readings WHERE device_id = $stays"));
        $this->pdo()->exec("DELETE FROM energy_readings WHERE device_id = $stays AND sim_time < '2025-02-01'");
    }

    public function testAFailedDeleteLeavesTheAccountInUse(): void
    {
        $id = $this->id('leaving@delete.test');
        $this->place($id);
        $this->pdo()->exec("ALTER TABLE account_events MODIFY action ENUM('APPROVE', 'DEACTIVATE', 'REACTIVATE', 'PROMOTE_ADMIN', 'DEMOTE_ADMIN', 'REPORT_RESOLVE', 'REPORT_REOPEN', 'REPORT_REPLY', 'RESET_LINK', 'DELETE', 'REJECT', 'ANNOUNCE', 'ANNOUNCE_REMOVE', 'SELF_CLOSE') NOT NULL");
        try {
            (new \App\Repositories\UserRepository($this->pdo()))->deleteWithPlaces($id);
            self::fail('the audit line cannot be written, so nothing may be deleted');
        } catch (\PDOException) {
            self::assertSame(1, $this->rows("users WHERE id = $id AND status = 'ACTIVE'"));
            self::assertGreaterThan(0, $this->rows("sites WHERE created_by = $id"));
        } finally {
            $this->pdo()->exec((string) preg_replace('/^--.*$/m', '', (string) file_get_contents(dirname(__DIR__, 2) . '/database/migrations/030_audit_fixes.sql')));
        }
    }
}
