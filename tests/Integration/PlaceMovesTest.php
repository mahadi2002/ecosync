<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Exceptions\ForbiddenException;
use App\Models\User;
use App\Repositories\DeviceRepository;
use App\Repositories\DeviceStateRepository;
use App\Repositories\SettingsRepository;
use App\Repositories\SiteRepository;
use App\Repositories\ZoneRepository;
use App\Services\DeviceService;
use App\Services\DeviceToggleService;
use App\Services\SiteService;
use App\Services\ZoneService;

/**
 * SCRUM-125 (manual test TC-48): an Operator could move a UIU campus room or device into a place of
 * their own, and switch devices in a place someone else created. CR-002: every move needs the right to
 * manage both places (UIU campus is the UIU account's), a manual switch follows the place's edit rule,
 * and the Super Admin manages accounts only, so moves and switches nothing.
 * Zone 2 (Room 302, unit 2 "Floor 3") and Projector-301 (zone 1) are from the seed.
 */
final class PlaceMovesTest extends DatabaseTestCase
{
    private const SEED_ZONE_COUNT = 5;
    private const CAMPUS_ROOM = 2;
    private const CAMPUS_UNIT_FLOOR_3 = 2;
    private const CAMPUS_UNIT_FLOOR_4 = 3;

    private User $owner;
    private User $other;
    private User $superAdmin;
    private User $uiu;

    protected function setUp(): void
    {
        $pdo = $this->pdo();
        // Put back what a failed test may have moved, before the rows of added places go.
        $pdo->exec("UPDATE devices SET zone_id = 1 WHERE name = 'Projector-301'");
        $pdo->exec("UPDATE devices SET state = 'OFF', override_until = NULL WHERE name IN ('Projector-301', 'Lights-302')");
        $pdo->exec("UPDATE zones SET site_id = 1, unit_id = 2, name = 'Room 302', floor = 3 WHERE id = " . self::CAMPUS_ROOM);
        $pdo->exec('DELETE FROM device_state_log WHERE device_id IN (SELECT id FROM devices WHERE zone_id > ' . self::SEED_ZONE_COUNT . ')');
        $pdo->exec('DELETE FROM devices WHERE zone_id > ' . self::SEED_ZONE_COUNT);
        $pdo->exec('DELETE FROM zones WHERE id > ' . self::SEED_ZONE_COUNT);
        $pdo->exec('DELETE FROM units WHERE site_id > 1');
        $pdo->exec('DELETE FROM floors WHERE site_id > 1');
        $pdo->exec('DELETE FROM sites WHERE id > 1');
        $this->owner = $this->user('owner@moves.test');
        $this->other = $this->user('other@moves.test');
        $this->superAdmin = new User(1, 'EcoSync Super Admin', 'superadmin@ecosync.local', 'x', User::SUPER_ADMIN, User::ACTIVE, '2026-12-20 00:00:00');
        $this->uiu = new User(2, 'UIU Building', 'uiu@ecosync.local', 'x', User::USER, User::ACTIVE, '2026-12-20 00:00:00');
    }

    private function user(string $email): User
    {
        $pdo = $this->pdo();
        $pdo->prepare('DELETE FROM users WHERE email = ?')->execute([$email]);
        $pdo->prepare("INSERT INTO users (full_name, email, password_hash, role, status) VALUES ('Place User', ?, 'x', 'USER', 'ACTIVE')")
            ->execute([$email]);
        return new User((int) $pdo->lastInsertId(), 'Place User', $email, 'x', User::USER, User::ACTIVE, '2026-12-20 00:00:00');
    }

    private function zones(): ZoneService
    {
        return new ZoneService(new ZoneRepository($this->pdo()));
    }

    private function devices(): DeviceService
    {
        return new DeviceService(new DeviceRepository($this->pdo()));
    }

    private function toggle(): DeviceToggleService
    {
        return new DeviceToggleService(new DeviceStateRepository($this->pdo()), new SettingsRepository($this->pdo()));
    }

    /** @return array{site: int, unit: int, room: int, device: int} a place of $by with one room and one device */
    private function place(User $by, string $name): array
    {
        $sites = new SiteService(new SiteRepository($this->pdo()));
        $site = $sites->createSite(['name' => $name, 'type' => 'HOME'], $by);
        $floor = $sites->createFloor(['site_id' => $site['id'], 'label' => 'Ground floor', 'sort_order' => 0], $by);
        $unit = $sites->createUnit(['floor_id' => $floor['id'], 'name' => 'Flat A', 'type' => 'FLAT'], $by);
        $room = $this->zones()->create(['name' => 'Bedroom', 'type' => 'HOME_ROOM', 'unit_id' => $unit['id']], $by);
        $device = $this->devices()->create(
            ['zone_id' => $room['id'], 'name' => 'Lamp', 'category' => 'LIGHTING', 'rated_watt' => 20, 'priority' => 'LOW'],
            $by
        );
        return ['site' => $site['id'], 'unit' => $unit['id'], 'room' => $room['id'], 'device' => (int) $device['id']];
    }

    private function deviceId(string $name): int
    {
        $stmt = $this->pdo()->prepare('SELECT id FROM devices WHERE name = ?');
        $stmt->execute([$name]);
        return (int) $stmt->fetchColumn();
    }

    /** @return array<string, mixed> */
    private function deviceRow(int $id): array
    {
        $stmt = $this->pdo()->prepare('SELECT zone_id, state FROM devices WHERE id = ?');
        $stmt->execute([$id]);
        return $stmt->fetch() ?: [];
    }

    /** @return array<string, mixed> */
    private function zoneRow(int $id): array
    {
        $stmt = $this->pdo()->prepare('SELECT site_id, unit_id FROM zones WHERE id = ?');
        $stmt->execute([$id]);
        return $stmt->fetch() ?: [];
    }

    /** @param array<string, mixed> $overrides */
    private static function deviceInput(int $zoneId, array $overrides = []): array
    {
        return array_merge(['zone_id' => $zoneId, 'name' => 'Projector-301', 'category' => 'IT_LOAD', 'rated_watt' => 300, 'priority' => 'LOW'], $overrides);
    }

    /** @param callable(): mixed $call */
    private static function assertForbidden(callable $call, string $what, string $message = ''): void
    {
        try {
            $call();
            self::fail("$what: expected 403");
        } catch (ForbiddenException $e) {
            if ($message !== '') {
                self::assertSame($message, $e->getMessage(), $what);
            }
        }
    }

    public function testAnOperatorCannotMoveACampusRoomIntoTheirOwnPlace(): void
    {
        $mine = $this->place($this->owner, 'Rafi home');

        self::assertForbidden(
            fn () => $this->zones()->update(self::CAMPUS_ROOM, ['name' => 'Room 302', 'type' => 'CLASSROOM', 'unit_id' => $mine['unit']], $this->owner),
            'TC-48: campus room into the Operator\'s own place',
            'Only the owner of this place can change its rooms.'
        );
        self::assertSame(['site_id' => 1, 'unit_id' => self::CAMPUS_UNIT_FLOOR_3], $this->zoneRow(self::CAMPUS_ROOM), 'the room did not move');
    }

    public function testAnOperatorCannotMoveARoomOfTheirPlaceIntoCampus(): void
    {
        $mine = $this->place($this->owner, 'Rafi home');

        self::assertForbidden(
            fn () => $this->zones()->update($mine['room'], ['name' => 'Bedroom', 'type' => 'HOME_ROOM', 'unit_id' => self::CAMPUS_UNIT_FLOOR_3], $this->owner),
            'own room into UIU campus',
            'Only the owner of this place can change its rooms.'
        );
        self::assertSame(['site_id' => $mine['site'], 'unit_id' => $mine['unit']], $this->zoneRow($mine['room']));
    }

    public function testTheUiuAccountMovesACampusRoomIntoAnotherOfItsPlacesAndBack(): void
    {
        $mine = $this->place($this->uiu, 'UIU annex');
        $zones = $this->zones();

        self::assertForbidden(
            fn () => $zones->update(self::CAMPUS_ROOM, ['name' => 'Room 302', 'type' => 'CLASSROOM', 'unit_id' => $mine['unit']], $this->superAdmin),
            'the Super Admin moves no room'
        );
        $moved = $zones->update(self::CAMPUS_ROOM, ['name' => 'Room 302', 'type' => 'CLASSROOM', 'unit_id' => $mine['unit']], $this->uiu);
        self::assertSame($mine['unit'], $moved['unit_id']);
        self::assertSame(['site_id' => $mine['site'], 'unit_id' => $mine['unit']], $this->zoneRow(self::CAMPUS_ROOM));

        $back = $zones->update(self::CAMPUS_ROOM, ['name' => 'Room 302', 'type' => 'CLASSROOM', 'unit_id' => self::CAMPUS_UNIT_FLOOR_3], $this->uiu);
        self::assertSame(self::CAMPUS_UNIT_FLOOR_3, $back['unit_id']);
        self::assertSame(1, $this->zoneRow(self::CAMPUS_ROOM)['site_id']);
    }

    public function testOnlyTheUiuAccountEditsACampusRoomInsideCampus(): void
    {
        $this->place($this->owner, 'Rafi home');
        $zones = $this->zones();
        self::assertForbidden(
            fn () => $zones->update(self::CAMPUS_ROOM, ['name' => 'Room 302', 'type' => 'CLASSROOM', 'floor' => '3', 'description' => 'Mine'], $this->owner),
            'another User edits no campus room'
        );

        $edited = $zones->update(self::CAMPUS_ROOM, ['name' => 'Room 302', 'type' => 'CLASSROOM', 'floor' => '3', 'description' => 'Edited'], $this->uiu);
        self::assertSame('Edited', $edited['description'], 'the old way, with a floor number');
        self::assertSame(self::CAMPUS_UNIT_FLOOR_3, $edited['unit_id']);

        $same = $zones->update(self::CAMPUS_ROOM, ['name' => 'Room 302', 'type' => 'CLASSROOM', 'unit_id' => self::CAMPUS_UNIT_FLOOR_3], $this->uiu);
        self::assertSame(self::CAMPUS_UNIT_FLOOR_3, $same['unit_id'], 'unit_id of the unit it is in');

        $floor4 = $zones->update(self::CAMPUS_ROOM, ['name' => 'Room 302', 'type' => 'CLASSROOM', 'unit_id' => self::CAMPUS_UNIT_FLOOR_4], $this->uiu);
        self::assertSame(self::CAMPUS_UNIT_FLOOR_4, $floor4['unit_id'], 'another unit of UIU campus');
        $zones->update(self::CAMPUS_ROOM, ['name' => 'Room 302', 'type' => 'CLASSROOM', 'floor' => '3'], $this->uiu);
        self::assertSame(['site_id' => 1, 'unit_id' => self::CAMPUS_UNIT_FLOOR_3], $this->zoneRow(self::CAMPUS_ROOM), 'floor 3 again');
    }

    public function testARoomMovesBetweenTwoPlacesOnlyForWhoManagesBoth(): void
    {
        $first = $this->place($this->owner, 'Rafi home');
        $second = $this->place($this->owner, 'Rafi shop');
        $theirs = $this->place($this->other, 'Nadia home');
        $zones = $this->zones();

        self::assertForbidden(
            fn () => $zones->update($first['room'], ['name' => 'Bedroom', 'type' => 'HOME_ROOM', 'unit_id' => $theirs['unit']], $this->owner),
            'into a place someone else created'
        );
        $moved = $zones->update($first['room'], ['name' => 'Guest room', 'type' => 'HOME_ROOM', 'unit_id' => $second['unit']], $this->owner);
        self::assertSame($second['unit'], $moved['unit_id'], 'the owner of both places moves it');
    }

    public function testAnOperatorCannotMoveACampusDeviceIntoTheirOwnRoom(): void
    {
        $mine = $this->place($this->owner, 'Rafi home');
        $projector = $this->deviceId('Projector-301');

        self::assertForbidden(
            fn () => $this->devices()->update($projector, self::deviceInput($mine['room']), $this->owner),
            'TC-48: campus device into the Operator\'s own room',
            'Only the owner of this Space can change its devices.'
        );
        self::assertSame(1, $this->deviceRow($projector)['zone_id'], 'the device did not move');
    }

    public function testAnOperatorCannotMoveADeviceOfTheirPlaceIntoCampus(): void
    {
        $mine = $this->place($this->owner, 'Rafi home');

        self::assertForbidden(
            fn () => $this->devices()->update($mine['device'], self::deviceInput(1, ['name' => 'Lamp', 'category' => 'LIGHTING', 'rated_watt' => 20]), $this->owner),
            'own device into UIU campus',
            'Only the owner of this Space can change its devices.'
        );
        self::assertSame($mine['room'], $this->deviceRow($mine['device'])['zone_id']);
    }

    public function testTheUiuAccountMovesACampusDeviceIntoAnotherOfItsPlacesAndBack(): void
    {
        $mine = $this->place($this->uiu, 'UIU annex');
        $projector = $this->deviceId('Projector-301');

        self::assertForbidden(fn () => $this->devices()->update($projector, self::deviceInput($mine['room']), $this->superAdmin), 'the Super Admin moves no device');
        self::assertSame($mine['room'], $this->devices()->update($projector, self::deviceInput($mine['room']), $this->uiu)['zone_id']);
        self::assertSame(1, $this->devices()->update($projector, self::deviceInput(1), $this->uiu)['zone_id']);
    }

    public function testDevicesStillMoveInsideAPlace(): void
    {
        $mine = $this->place($this->owner, 'Rafi home');
        $kitchen = $this->zones()->create(['name' => 'Kitchen', 'type' => 'HOME_ROOM', 'unit_id' => $mine['unit']], $this->owner);
        $lamp = ['name' => 'Lamp', 'category' => 'LIGHTING', 'rated_watt' => 20];

        $moved = $this->devices()->update($mine['device'], self::deviceInput($kitchen['id'], $lamp), $this->owner);
        self::assertSame($kitchen['id'], $moved['zone_id'], 'between two rooms of the Operator\'s own place');

        $projector = $this->deviceId('Projector-301');
        self::assertForbidden(fn () => $this->devices()->update($projector, self::deviceInput(2), $this->other), 'another User moves no campus device');
        self::assertSame(2, $this->devices()->update($projector, self::deviceInput(2), $this->uiu)['zone_id'], 'between two campus rooms');
        $this->devices()->update($projector, self::deviceInput(1), $this->uiu);
    }

    public function testOnlyTheOwnerSwitchesDevicesOfAPlace(): void
    {
        $mine = $this->place($this->owner, 'Rafi home');

        self::assertForbidden(
            fn () => $this->toggle()->toggle($this->other, $mine['device'], 'ON'),
            'another Operator switches a device in the owner\'s place',
            'Only the owner of this Space can switch its devices'
        );
        self::assertSame('OFF', $this->deviceRow($mine['device'])['state'], 'nothing changed');

        self::assertSame('ON', $this->toggle()->toggle($this->owner, $mine['device'], 'ON')['state'], 'the owner switches it');
        self::assertForbidden(fn () => $this->toggle()->toggle($this->superAdmin, $mine['device'], 'OFF'), 'the Super Admin switches nothing');
    }

    public function testOnlyTheUiuAccountSwitchesCampusDevices(): void
    {
        $this->place($this->owner, 'Rafi home');
        $lights = $this->deviceId('Lights-302');

        self::assertForbidden(fn () => $this->toggle()->toggle($this->owner, $lights, 'ON'), 'another User');
        self::assertSame('ON', $this->toggle()->toggle($this->uiu, $lights, 'ON')['state']);
        self::assertSame('OFF', $this->toggle()->toggle($this->uiu, $lights, 'OFF')['state']);
    }
}
