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
        foreach (['boss@delete.test', 'leaving@delete.test'] as $email) {
            self::assertSame(200, $this->call('DELETE', 'api/users.php?id=' . $this->id($email), ['confirm' => $email], $csrf)[0]);
        }
        [, , $events] = $this->call('GET', 'api/users.php?view=events');
        $old = array_values(array_filter($events['data'], static fn (array $e): bool => $e['action'] === 'DEACTIVATE'))[0];
        self::assertSame(['Boss Person', 'Leaving Person'], [$old['actor'], $old['target']]);
    }

    public function testASecondDeletionOfTheSameAccountDoesNothing(): void
    {
        $users = new \App\Repositories\UserRepository($this->pdo());
        $id = $this->id('leaving@delete.test');
        self::assertTrue($users->deleteWithPlaces($id));
        self::assertFalse($users->deleteWithPlaces($id), 'the click that lost the race: no second audit row');
    }
}
