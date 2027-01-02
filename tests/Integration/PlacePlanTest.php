<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Exceptions\ConflictException;
use App\Exceptions\ForbiddenException;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Models\User;
use App\Repositories\ScheduleRepository;
use App\Repositories\SiteRepository;
use App\Services\PlacePlanService;
use App\Services\RoomKits;
use App\Services\SetupService;

/** CR-005: an owner grows a room into a building and back. Nothing is ever deleted on the way. */
final class PlacePlanTest extends DatabaseTestCase
{
    private const EMAIL = 'owner@plan.test';
    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->removeOwner();
        $this->owner = $this->user(self::EMAIL, User::USER);
    }

    protected function tearDown(): void
    {
        $this->removeOwner();
        parent::tearDown();
    }

    private function user(string $email, string $role): User
    {
        $this->pdo()->prepare("INSERT INTO users (full_name, email, password_hash, role, status) VALUES ('Plan User', ?, 'x', ?, 'ACTIVE')")->execute([$email, $role]);
        return new User((int) $this->pdo()->lastInsertId(), 'Plan User', $email, 'x', $role, User::ACTIVE, '2026-12-22 00:00:00');
    }

    private function removeOwner(): void
    {
        $pdo = $this->pdo();
        $sites = "SELECT id FROM (SELECT s.id FROM sites s JOIN users u ON u.id = s.created_by WHERE u.email LIKE '%@plan.test') x";
        $pdo->exec("DELETE FROM devices WHERE zone_id IN (SELECT id FROM zones WHERE site_id IN ($sites))");
        foreach (['zones', 'units', 'floors'] as $table) {
            $pdo->exec("DELETE FROM $table WHERE site_id IN ($sites)");
        }
        $pdo->exec("DELETE FROM sites WHERE parked_for IS NOT NULL AND id IN ($sites)");
        $pdo->exec("DELETE FROM sites WHERE id IN ($sites)");
        $pdo->exec("DELETE FROM users WHERE email LIKE '%@plan.test'");
    }

    private function plans(): PlacePlanService
    {
        return new PlacePlanService($this->pdo());
    }

    /** @return array<string, mixed> the first place as the page sees it */
    private function place(): array
    {
        return $this->plans()->overview($this->owner)['places'][0];
    }

    /** @param list<array{0: string, 1: int, 2: int, 3: string}> $floors @return array<string, mixed> */
    private function build(array $floors, ?int $site = null, bool $shared = false): array
    {
        $rows = array_map(static fn (array $f): array => ['label' => $f[0], 'rooms' => $f[1], 'first_number' => $f[2], 'kind' => $f[3]], $floors);
        return $this->plans()->build(($site === null ? ['name' => 'Lake Tower'] : ['site_id' => $site]) + ['floors' => $rows, 'shared' => $shared], $this->owner);
    }

    private function deviceCount(): int
    {
        $stmt = $this->pdo()->prepare('SELECT COUNT(*) FROM devices d JOIN zones z ON z.id = d.zone_id JOIN sites s ON s.id = z.site_id WHERE s.created_by = ?');
        $stmt->execute([$this->owner->id]);
        return (int) $stmt->fetchColumn();
    }

    public function testBuildsAWholeBuildingInOneRequest(): void
    {
        $result = $this->build([['Ground floor', 2, 1, 'SHOP'], ['Floor 1', 4, 101, 'OFFICE'], ['Floor 2', 3, 201, 'CLASSROOM']], shared: true);

        self::assertSame([3, 12, 0], [$result['floors'], $result['rooms'], $result['skipped']], '9 rooms and 3 corridors');
        $kits = 2 * count(RoomKits::devices('SHOP')) + 4 * count(RoomKits::devices('OFFICE')) + 3 * count(RoomKits::devices('CLASSROOM'));
        self::assertSame($kits + 3 * count(RoomKits::corridor()), $result['devices']);
        self::assertSame('BUILDING', $result['place']['level']);
        self::assertSame(['Ground floor', 'Floor 1', 'Floor 2'], array_column($result['place']['floors'], 'label'));
        self::assertSame(0, (int) $this->pdo()->query("SELECT COUNT(*) FROM devices d JOIN zones z ON z.id = d.zone_id WHERE z.site_id = {$result['place']['id']} AND d.state <> 'OFF'")->fetchColumn(), 'nothing starts on');

        $again = $this->build([['Floor 1', 5, 101, 'OFFICE']], $result['place']['id']);
        self::assertSame([0, 1, 4], [$again['floors'], $again['rooms'], $again['skipped']], 'only Room 105 is new');
    }

    public function testRoomsAddedToAFloorWithItsOwnNameGetThatFloorsNumber(): void
    {
        $id = $this->build([['Ground floor', 1, 1, 'SHOP'], ['Floor 1', 1, 101, 'OFFICE'], ['Rooftop', 1, 901, 'OFFICE']])['place']['id'];
        $this->build([['Rooftop', 2, 901, 'OFFICE']], $id);
        self::assertSame(['901' => '2', '902' => '2'], $this->pdo()->query("SELECT SUBSTRING(name, 6), floor FROM zones WHERE site_id = $id AND name LIKE 'Room 9%' ORDER BY name")->fetchAll(\PDO::FETCH_KEY_PAIR) ?: []);
    }

    public function testARoomGrowsIntoABuildingAndKeepsItsDevices(): void
    {
        (new SetupService($this->pdo()))->save(['type' => 'HOME', 'scope' => 'ROOM', 'name' => 'My room', 'rooms' => [
            ['name' => 'My room', 'type' => 'HOME_ROOM', 'appliances' => [['appliance_key' => 'ceiling_fan', 'count' => 1, 'hours' => 8]]],
        ]], $this->owner);
        $room = $this->place();
        self::assertSame('ROOM', $room['level']);

        $building = $this->plans()->change(['site_id' => $room['id'], 'level' => 'BUILDING'], $this->owner);
        self::assertSame(['BUILDING', 'OFFICE_BUILDING'], [$building['level'], $building['type']]);
        self::assertSame($room['rooms'], $building['rooms'], 'the same room, id and devices');

        $this->build([['Floor 1', 2, 101, 'OFFICE']], $room['id']);
        self::assertCount(3, $this->place()['rooms']);
    }

    public function testGoingDownSetsRoomsAsideAndGoingUpBringsThemBack(): void
    {
        $place = $this->build([['Ground floor', 2, 1, 'SHOP'], ['Floor 1', 3, 101, 'OFFICE'], ['Floor 2', 2, 201, 'LAB']])['place'];
        $pdo = $this->pdo();
        $keep = array_values(array_filter($place['rooms'], static fn (array $r): bool => $r['name'] === 'Room 102'))[0]['id'];
        $aside = array_values(array_filter($place['rooms'], static fn (array $r): bool => $r['name'] === 'Room 201'))[0]['id'];
        $pdo->exec("UPDATE devices SET state = 'ON' WHERE zone_id IN ($keep, $aside)");
        $pdo->exec("INSERT INTO device_schedules (device_id, days, on_at, off_at) SELECT MIN(id), 'MON', '08:00', '09:00' FROM devices WHERE zone_id = $aside");
        $schedules = count((new ScheduleRepository($pdo))->enabledWithDevices());
        $devices = $this->deviceCount();
        $layout = $pdo->query("SELECT z.id, z.name, f.label FROM zones z JOIN units u ON u.id = z.unit_id JOIN floors f ON f.id = u.floor_id WHERE z.site_id = {$place['id']} ORDER BY z.id")->fetchAll();

        $room = $this->plans()->change(['site_id' => $place['id'], 'level' => 'ROOM', 'keep_room_id' => $keep], $this->owner);
        self::assertSame(['ROOM', [$keep], 6], [$room['level'], array_column($room['rooms'], 'id'), $room['set_aside']['rooms']]);
        self::assertSame($devices, $this->deviceCount(), 'no device is deleted');
        self::assertSame('0', (string) $pdo->query("SELECT COUNT(*) FROM devices WHERE zone_id = $aside AND state = 'ON'")->fetchColumn(), 'set aside means switched off');
        self::assertNotSame('0', (string) $pdo->query("SELECT COUNT(*) FROM devices WHERE zone_id = $keep AND state = 'ON'")->fetchColumn(), 'the kept room is untouched');
        self::assertCount($schedules - 1, (new ScheduleRepository($pdo))->enabledWithDevices(), 'its schedule sleeps');
        self::assertSame([$place['id']], array_column((new \App\Services\SiteService(new SiteRepository($pdo)))->tree($this->owner), 'id'), 'the user sees one place');

        $floor = $this->plans()->change(['site_id' => $place['id'], 'level' => 'FLOOR'], $this->owner);
        self::assertSame(['FLOOR', 3, 4], [$floor['level'], count($floor['rooms']), $floor['set_aside']['rooms']], 'the rest of its own floor is back');

        $building = $this->plans()->change(['site_id' => $place['id'], 'level' => 'BUILDING'], $this->owner);
        self::assertSame([7, 0], [count($building['rooms']), $building['set_aside']['rooms']]);
        self::assertSame($layout, $pdo->query("SELECT z.id, z.name, f.label FROM zones z JOIN units u ON u.id = z.unit_id JOIN floors f ON f.id = u.floor_id WHERE z.site_id = {$place['id']} ORDER BY z.id")->fetchAll(), 'every room is where it was');
        self::assertCount($schedules, (new ScheduleRepository($pdo))->enabledWithDevices());
        self::assertSame(0, (int) $pdo->query("SELECT COUNT(*) FROM sites WHERE parked_for = {$place['id']}")->fetchColumn());
    }

    public function testASocietyOrAMosqueThatGrowsBackIsOneAgain(): void
    {
        foreach ([['SOCIETY', null], ['OTHER', 'Mosque']] as [$type, $label]) {
            $id = $this->build([['Floor 1', 2, 101, 'OFFICE'], ['Floor 2', 2, 201, 'OFFICE']])['place']['id'];
            $this->pdo()->prepare('UPDATE sites SET type = ?, type_label = ? WHERE id = ?')->execute([$type, $label, $id]);
            $floors = $this->plans()->change(['site_id' => $id, 'level' => 'BUILDING'], $this->owner)['floors'];
            $down = $this->plans()->change(['site_id' => $id, 'level' => 'FLOOR', 'keep_floor_id' => $floors[0]['id']], $this->owner);
            self::assertSame('OFFICE_FLOOR', $down['type']);
            $up = $this->plans()->change(['site_id' => $id, 'level' => 'BUILDING'], $this->owner);
            self::assertSame($type, $up['type']);
            self::assertSame($up['prices']['BUILDING'], $down['prices']['BUILDING'], 'the price shown before the change is the one that comes');
            $row = $this->pdo()->query("SELECT type, type_label FROM sites WHERE id = $id")->fetch();
            self::assertSame([$type, $label], [$row['type'], $row['type_label']]);
            // A kind chosen while the rooms are set aside is the newer decision.
            $this->plans()->change(['site_id' => $id, 'level' => 'FLOOR', 'keep_floor_id' => $floors[0]['id']], $this->owner);
            $this->pdo()->exec("UPDATE sites SET type = 'CAMPUS', type_label = NULL WHERE id = $id");
            self::assertSame('CAMPUS', $this->plans()->change(['site_id' => $id, 'level' => 'BUILDING'], $this->owner)['type']);
            $this->removeOwner();
            $this->owner = $this->user(self::EMAIL, User::USER);
        }
    }

    public function testARoomAddedMeanwhileWithTheSameNameKeepsItsName(): void
    {
        $place = $this->build([['Floor 1', 2, 101, 'EMPTY']])['place'];
        $this->plans()->change(['site_id' => $place['id'], 'level' => 'ROOM', 'keep_room_id' => $place['rooms'][0]['id']], $this->owner);
        $this->pdo()->exec("INSERT INTO zones (site_id, unit_id, name, floor, type, qr_token) SELECT site_id, unit_id, 'Room 102', 1, 'OFFICE', MD5(RAND()) FROM zones WHERE id = {$place['rooms'][0]['id']}");

        $names = array_column($this->plans()->change(['site_id' => $place['id'], 'level' => 'BUILDING'], $this->owner)['rooms'], 'name');
        self::assertSame(['Room 101', 'Room 102', 'Room 102 (2)'], $names);
    }

    public function testARealDeviceIsNeverLeftBehind(): void
    {
        $place = $this->build([['Floor 1', 1, 101, 'EMPTY'], ['Floor 2', 1, 201, 'OFFICE']])['place'];
        $this->pdo()->exec("UPDATE devices SET driver = 'mqtt' WHERE zone_id = {$place['rooms'][1]['id']} LIMIT 1");
        try {
            $this->plans()->change(['site_id' => $place['id'], 'level' => 'FLOOR', 'keep_floor_id' => $place['floors'][0]['id']], $this->owner);
            self::fail('a real device was set aside');
        } catch (ConflictException) {
            self::assertCount(2, $this->place()['rooms'], 'and nothing moved');
        }
    }

    public function testOnlyTheOwnerChangesAPlaceAndTheUiuBuildingStaysABuilding(): void
    {
        $place = $this->build([['Floor 1', 2, 101, 'EMPTY']])['place'];
        $stranger = $this->user('stranger@plan.test', User::USER);
        $refused = 0;
        foreach ([['change', ['site_id' => $place['id'], 'level' => 'ROOM']], ['build', ['site_id' => $place['id'], 'floors' => [['label' => 'Floor 2', 'rooms' => 1, 'first_number' => 1, 'kind' => 'EMPTY']]]]] as [$method, $input]) {
            try {
                $this->plans()->$method($input, $stranger);
            } catch (NotFoundException) {
                $refused++;
            }
        }
        self::assertSame(2, $refused);

        $this->pdo()->exec("UPDATE sites SET created_by = {$this->owner->id} WHERE id = 1");
        try {
            $this->plans()->change(['site_id' => 1, 'level' => 'ROOM'], $this->owner);
            self::fail('the scenario building was changed');
        } catch (ConflictException) {
            self::assertSame(5, (int) $this->pdo()->query('SELECT COUNT(*) FROM zones WHERE site_id = 1')->fetchColumn());
        } finally {
            $this->pdo()->exec('UPDATE sites SET created_by = NULL WHERE id = 1');
        }

        $this->expectException(ForbiddenException::class);
        $this->plans()->overview($this->user('admin@plan.test', User::ADMIN));
    }

    public function testAnAccountCannotGrowPastTheRoomLimitBySettingRoomsAside(): void
    {
        $full = array_map(static fn (int $n): array => ["Floor $n", 36, $n * 100 + 1, 'EMPTY'], range(1, 11));
        $id = $this->build($full)['place']['id'];
        $this->plans()->change(['site_id' => $id, 'level' => 'FLOOR', 'keep_floor_id' => $this->place()['floors'][0]['id']], $this->owner);
        $this->expectException(ConflictException::class);
        $this->build([['Floor 1', 36, 101, 'EMPTY']]);
    }

    /** @return array<string, array{array<string, mixed>}> */
    public static function badBuilds(): array
    {
        $floor = ['label' => 'Floor 1', 'rooms' => 1, 'first_number' => 101, 'kind' => 'OFFICE'];
        return [
            'no name' => [['floors' => [$floor]]],
            'no floors' => [['name' => 'X', 'floors' => []]],
            '37 rooms on a floor' => [['name' => 'X', 'floors' => [['rooms' => 37] + $floor]]],
            'a text number' => [['name' => 'X', 'floors' => [['rooms' => '4'] + $floor]]],
            'unknown kind' => [['name' => 'X', 'floors' => [['kind' => 'POOL'] + $floor]]],
            'the same floor twice' => [['name' => 'X', 'floors' => [$floor, $floor]]],
        ];
    }

    /**
     * @dataProvider badBuilds
     * @param array<string, mixed> $input
     */
    public function testRefusesABadBuildAndSavesNothing(array $input): void
    {
        try {
            $this->plans()->build($input, $this->owner);
            self::fail('it was accepted');
        } catch (ValidationException) {
            self::assertSame([], $this->plans()->overview($this->owner)['places']);
        }
    }
}
