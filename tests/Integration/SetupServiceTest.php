<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Exceptions\ConflictException;
use App\Exceptions\ForbiddenException;
use App\Exceptions\ValidationException;
use App\Models\User;
use App\Services\SetupService;

/**
 * SCRUM-112: the set-up wizard saves a place, its floors, units, rooms and appliances in one
 * transaction, checks every value first, and leaves nothing behind when any part fails.
 */
final class SetupServiceTest extends DatabaseTestCase
{
    private const SEED_ZONE_COUNT = 5;

    private User $owner;

    protected function setUp(): void
    {
        $pdo = $this->pdo();
        $pdo->exec('DELETE FROM devices WHERE zone_id > ' . self::SEED_ZONE_COUNT);
        $pdo->exec('DELETE FROM zones WHERE id > ' . self::SEED_ZONE_COUNT);
        $pdo->exec('DELETE FROM units WHERE site_id > 1');
        $pdo->exec('DELETE FROM floors WHERE site_id > 1');
        $pdo->exec('DELETE FROM sites WHERE id > 1');
        $pdo->prepare('DELETE FROM users WHERE email = ?')->execute(['owner@setup.test']);
        $pdo->exec("INSERT INTO users (full_name, email, password_hash, role, status) VALUES ('Setup User', 'owner@setup.test', 'x', 'USER', 'ACTIVE')");
        $this->owner = new User((int) $pdo->lastInsertId(), 'Setup User', 'owner@setup.test', 'x', User::USER, User::ACTIVE, '2026-12-19 00:00:00');
    }

    private function service(): SetupService
    {
        return new SetupService($this->pdo());
    }

    /** @return array<string, mixed> a two-room flat */
    private function flat(): array
    {
        return [
            'type' => 'FLAT',
            'name' => 'Flat 4B',
            'rooms' => [
                ['name' => 'Bedroom', 'type' => 'HOME_ROOM', 'appliances' => [
                    ['appliance_key' => 'ceiling_fan', 'count' => 2, 'rated_watt' => 75, 'hours' => 8],
                    ['appliance_key' => 'led_bulb', 'count' => 1, 'hours' => 5],
                ]],
                ['name' => 'Kitchen', 'type' => 'HOME_ROOM', 'appliances' => [
                    ['appliance_key' => 'refrigerator', 'count' => 1, 'amps' => '0.7', 'hours' => 24],
                ]],
            ],
        ];
    }

    private function rows(string $sql): int
    {
        return (int) $this->pdo()->query($sql)->fetchColumn();
    }

    /** @return array{sites: int, floors: int, units: int, zones: int, devices: int} */
    private function totals(): array
    {
        return [
            'sites' => $this->rows('SELECT COUNT(*) FROM sites'),
            'floors' => $this->rows('SELECT COUNT(*) FROM floors'),
            'units' => $this->rows('SELECT COUNT(*) FROM units'),
            'zones' => $this->rows('SELECT COUNT(*) FROM zones'),
            'devices' => $this->rows('SELECT COUNT(*) FROM devices'),
        ];
    }

    public function testAFlatGetsOneFloorOneUnitAndNumberedDevices(): void
    {
        self::assertTrue($this->service()->needsSetup($this->owner));
        $result = $this->service()->save($this->flat(), $this->owner);

        self::assertSame('Flat 4B', $result['site']['name']);
        self::assertSame('FLAT', $result['site']['type']);
        self::assertSame($this->owner->id, $result['site']['created_by']);
        self::assertSame([1, 1, 2, 4], [$result['floors'], $result['units'], $result['rooms'], $result['devices']]);
        self::assertFalse($this->service()->needsSetup($this->owner), 'a user with a site is not sent to the wizard again');

        $siteId = (int) $result['site']['id'];
        $unit = $this->pdo()->query("SELECT name, type FROM units WHERE site_id = $siteId")->fetch();
        self::assertSame(['name' => 'Flat 4B', 'type' => 'FLAT'], $unit);
        $devices = $this->pdo()->query(
            "SELECT d.name, d.rated_watt, d.watt_source, d.safety_critical, z.name AS room FROM devices d
             JOIN zones z ON z.id = d.zone_id WHERE z.site_id = $siteId ORDER BY d.id"
        )->fetchAll();
        self::assertSame(['Ceiling fan 1', 'Ceiling fan 2', 'LED bulb', 'Refrigerator'], array_column($devices, 'name'));
        self::assertSame([75, 75, 10, 154], array_map('intval', array_column($devices, 'rated_watt')), 'label, label, typical, 220 x 0.7 A');
        self::assertSame(['LABEL', 'LABEL', 'TYPICAL', 'AMPS_ESTIMATE'], array_column($devices, 'watt_source'));
        self::assertSame(1, (int) $devices[3]['safety_critical'], 'a fridge is never switched off by a rule');

        // 2 x 75 W x 8 h + 10 W x 5 h + 154 W x 24 h = 1.2 + 0.05 + 3.696 = 4.946 kWh a day.
        self::assertSame(4.95, $result['estimate']['daily_kwh']);
        self::assertSame(148.4, $result['estimate']['monthly_kwh']);
        self::assertSame(round(4.946 * 30 * 8), $result['estimate']['monthly_bdt'], 'at the average home price of 8 BDT per kWh');
    }

    public function testAnOfficeBuildingKeepsItsFloorsAndUnitsAndRoomNamesStayUniqueInTheSite(): void
    {
        $result = $this->service()->save([
            'type' => 'OFFICE_BUILDING',
            'name' => 'Lake Tower',
            'floors' => [
                ['label' => 'Level 1', 'units' => [
                    ['name' => 'Acme Ltd', 'type' => 'OFFICE', 'rooms' => [['name' => 'Meeting room', 'type' => 'OFFICE']]],
                    ['name' => 'Bright Co', 'type' => 'OFFICE', 'rooms' => [['name' => 'Meeting room', 'type' => 'OFFICE'], ['name' => 'Desk area', 'type' => 'OFFICE']]],
                ]],
                ['label' => 'Level 2', 'units' => [
                    ['name' => 'Acme Ltd', 'type' => 'OFFICE', 'rooms' => [['name' => 'Meeting room', 'type' => 'OFFICE', 'appliances' => [
                        ['appliance_key' => 'desktop_pc', 'name' => 'Desk PC', 'count' => 3, 'hours' => '9.5'],
                    ]]]],
                ]],
            ],
        ], $this->owner);

        self::assertSame([2, 3, 4, 3], [$result['floors'], $result['units'], $result['rooms'], $result['devices']]);
        $siteId = (int) $result['site']['id'];
        $rooms = $this->pdo()->query("SELECT name FROM zones WHERE site_id = $siteId ORDER BY id")->fetchAll(\PDO::FETCH_COLUMN);
        self::assertSame(['Meeting room (Level 1, Acme Ltd)', 'Meeting room (Bright Co)', 'Desk area', 'Meeting room (Level 2, Acme Ltd)'], $rooms);
        $floors = $this->pdo()->query("SELECT label FROM floors WHERE site_id = $siteId ORDER BY sort_order")->fetchAll(\PDO::FETCH_COLUMN);
        self::assertSame(['Level 1', 'Level 2'], $floors);
        self::assertSame(3, $this->rows("SELECT COUNT(*) FROM devices d JOIN zones z ON z.id = d.zone_id WHERE z.site_id = $siteId AND d.name LIKE 'Desk PC _'"));
    }

    public function testEveryValueIsCheckedBeforeAnythingIsWritten(): void
    {
        $before = $this->totals();
        $room = static fn (array $appliance): array => ['type' => 'HOME', 'name' => 'Home', 'rooms' => [['name' => 'Room', 'type' => 'HOME_ROOM', 'appliances' => [$appliance + ['appliance_key' => 'ceiling_fan']]]]];
        $cases = [
            'no type' => ['name' => 'X', 'rooms' => [['name' => 'R']]],
            'a campus is not offered' => ['type' => 'CAMPUS', 'name' => 'X', 'floors' => []],
            'no name' => ['type' => 'HOME', 'name' => '  ', 'rooms' => [['name' => 'R']]],
            'a long name' => ['type' => 'HOME', 'name' => str_repeat('a', 101), 'rooms' => [['name' => 'R']]],
            'no rooms' => ['type' => 'HOME', 'name' => 'X', 'rooms' => []],
            'floors for a home' => ['type' => 'HOME', 'name' => 'X', 'floors' => [['label' => 'G', 'units' => []]]],
            'rooms for a building' => ['type' => 'OFFICE_BUILDING', 'name' => 'X', 'rooms' => [['name' => 'R']]],
            'two floors on an office floor' => ['type' => 'OFFICE_FLOOR', 'name' => 'X', 'floors' => [
                ['label' => 'A', 'units' => [['name' => 'U', 'rooms' => [['name' => 'R']]]]],
                ['label' => 'B', 'units' => [['name' => 'U', 'rooms' => [['name' => 'R']]]]],
            ]],
            'the same floor twice' => ['type' => 'SOCIETY', 'name' => 'X', 'floors' => [
                ['label' => 'Block A', 'units' => [['name' => 'U', 'rooms' => [['name' => 'R']]]]],
                ['label' => 'block a', 'units' => [['name' => 'V', 'rooms' => [['name' => 'R']]]]],
            ]],
            'the same room twice in a unit' => ['type' => 'FLAT', 'name' => 'X', 'rooms' => [['name' => 'Bedroom'], ['name' => 'Bedroom']]],
            'an unknown room type' => ['type' => 'FLAT', 'name' => 'X', 'rooms' => [['name' => 'R', 'type' => 'GARAGE']]],
            'an unknown appliance' => $room(['appliance_key' => 'flux_capacitor', 'hours' => 1]),
            'count 0' => $room(['count' => 0, 'hours' => 1]),
            'count 51' => $room(['count' => 51, 'hours' => 1]),
            'count as text' => $room(['count' => 'two', 'hours' => 1]),
            'hours missing' => $room([]),
            'hours 25' => $room(['hours' => 25]),
            'negative hours' => $room(['hours' => -1]),
            'watts 0' => $room(['rated_watt' => 0, 'hours' => 1]),
            'watts 20001' => $room(['rated_watt' => 20001, 'hours' => 1]),
            'watts and amps' => $room(['rated_watt' => 75, 'amps' => 0.3, 'hours' => 1]),
            'amps too high' => $room(['amps' => 100, 'hours' => 1]),
            'a long appliance name' => $room(['name' => str_repeat('b', 91), 'hours' => 1]),
            'a room as a list' => ['type' => 'FLAT', 'name' => 'X', 'rooms' => [['a', 'b']]],
            'a name as a list' => ['type' => 'FLAT', 'name' => ['x'], 'rooms' => [['name' => 'R']]],
        ];
        foreach ($cases as $label => $input) {
            try {
                $this->service()->save($input, $this->owner);
                self::fail("$label was accepted");
            } catch (ValidationException) {
                // expected
            }
        }
        self::assertSame($before, $this->totals(), 'nothing was written');
    }

    public function testMoreThan500AppliancesAreRefused(): void
    {
        $rooms = [];
        for ($i = 1; $i <= 11; $i++) {
            $rooms[] = ['name' => "Room $i", 'appliances' => [['appliance_key' => 'led_bulb', 'count' => 50, 'hours' => 1]]];
        }
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('up to 500');
        $this->service()->save(['type' => 'HOME', 'name' => 'Big house', 'rooms' => $rooms], $this->owner);
    }

    /** SCRUM-129: "Add only one floor.", not "Add up to 1 of each floor.". */
    public function testAnOfficeFloorWithTwoFloorsIsToldToAddOnlyOne(): void
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('Add only one floor.');
        $this->service()->save(['type' => 'OFFICE_FLOOR', 'name' => 'X', 'floors' => [
            ['label' => 'A', 'units' => [['name' => 'U', 'rooms' => [['name' => 'R']]]]],
            ['label' => 'B', 'units' => [['name' => 'U', 'rooms' => [['name' => 'R']]]]],
        ]], $this->owner);
    }

    public function testTooManyAppliancesInARoomNamesThemInThePlural(): void
    {
        $rows = array_fill(0, 31, ['appliance_key' => 'led_bulb', 'count' => 1, 'hours' => 1]);
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('Add up to 30 appliances in ');
        $this->service()->save(['type' => 'HOME', 'name' => 'Many bulbs', 'rooms' => [['name' => 'Hall', 'appliances' => $rows]]], $this->owner);
    }

    public function testAFailureHalfWayRollsEverythingBack(): void
    {
        $before = $this->totals();
        // "Office" is used in both units, so Bright's becomes "Office (Bright)", and Acme already has
        // a room by that exact name: the third zone insert fails after the site, the floor, both
        // units, two rooms and a device were written.
        try {
            $this->service()->save([
                'type' => 'OFFICE_FLOOR',
                'name' => 'Rollback floor',
                'floors' => [['label' => 'Level 9', 'units' => [
                    ['name' => 'Acme', 'rooms' => [['name' => 'Office (Bright)', 'type' => 'OFFICE', 'appliances' => [['appliance_key' => 'laptop', 'hours' => 8]]], ['name' => 'Office', 'type' => 'OFFICE']]],
                    ['name' => 'Bright', 'rooms' => [['name' => 'Office', 'type' => 'OFFICE']]],
                ]]],
            ], $this->owner);
            self::fail('the clash was accepted');
        } catch (ConflictException) {
            // expected
        }
        self::assertSame($before, $this->totals(), 'no partial rows');
        self::assertFalse($this->pdo()->inTransaction());
        self::assertTrue($this->service()->needsSetup($this->owner));
    }

    public function testWhoMaySaveAndWhoIsSentToTheWizard(): void
    {
        $superAdmin = new User(1, 'EcoSync Super Admin', 'superadmin@ecosync.local', 'x', User::SUPER_ADMIN, User::ACTIVE, '2026-12-17 00:00:00');
        self::assertFalse($this->service()->needsSetup($superAdmin), 'the Super Admin runs the campus');
        $pending = new User($this->owner->id, 'Setup User', 'owner@setup.test', 'x', User::USER, User::PENDING, '2026-12-19 00:00:00');
        self::assertFalse($this->service()->needsSetup($pending));

        $options = $this->service()->options($this->owner);
        self::assertTrue($options['needs_setup']);
        self::assertTrue($options['can_save']);
        self::assertSame([8.0, 12.58, 15.36], [$options['tariffs']['HOME'], $options['tariffs']['CAMPUS'], $options['tariffs']['OFFICE_FLOOR']]);
        self::assertSame([], array_diff(SetupService::PLACE_TYPES, array_keys($options['tariffs'])), 'every place type has a price');
        self::assertSame(30, $options['days_per_month']);
        self::assertContains('HOME_ROOM', $options['room_types']);

        $this->expectException(ForbiddenException::class);
        $this->service()->save($this->flat(), $pending);
    }
}
