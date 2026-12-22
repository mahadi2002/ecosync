<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Exceptions\ConflictException;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Models\User;
use App\Repositories\ZoneRepository;
use App\Services\ZoneService;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Zone rules from the service layer (names, floors, types, descriptions, duplicates, delete)
 * and the zone queries the repository runs for the list, the occupancy and the device counts.
 */
final class ZoneServiceTest extends DatabaseTestCase
{
    /** Zones 1 to 4 come from the seed; every zone a test creates gets an id above this. */
    private const SEED_ZONE_COUNT = 5; // four rooms and the EV bay (SCRUM-76)

    protected function setUp(): void
    {
        $pdo = $this->pdo();
        $pdo->exec('DELETE FROM occupancy_log');
        $pdo->exec('DELETE FROM devices WHERE zone_id > ' . self::SEED_ZONE_COUNT);
        $pdo->exec('DELETE FROM zones WHERE id > ' . self::SEED_ZONE_COUNT);
        $pdo->exec('DELETE FROM sim_state');
        $pdo->exec(
            "INSERT INTO sim_state (id, scenario_id, sim_time, speed, running, last_tick_real)
             SELECT 1, id, '2026-12-21 00:00:00', 1, 0, NULL FROM scenarios WHERE csv_path = 'uiu-weekday.csv'"
        );
        $pdo->exec('UPDATE zones SET occupied = 0');
    }

    private function zones(): ZoneService
    {
        return new ZoneService(new ZoneRepository($this->pdo()));
    }

    private function repository(): ZoneRepository
    {
        return new ZoneRepository($this->pdo());
    }

    /** @param array<string, mixed> $overrides */
    private function input(array $overrides = []): array
    {
        return array_merge(['name' => 'Seminar 1', 'floor' => '2', 'type' => 'CLASSROOM', 'description' => ''], $overrides);
    }

    private function zoneCount(): int
    {
        return (int) $this->pdo()->query('SELECT COUNT(*) FROM zones')->fetchColumn();
    }

    private function zoneIdNamed(string $name): int
    {
        $stmt = $this->pdo()->prepare('SELECT id FROM zones WHERE name = ?');
        $stmt->execute([$name]);
        return (int) $stmt->fetchColumn();
    }

    public function testListSortsByFloorThenName(): void
    {
        $names = array_column($this->zones()->list(), 'name');

        self::assertSame(['Parking EV Bay', 'Room 301', 'Room 302', 'Faculty Office', 'Lab 4'], $names, 'floor 0 first');
    }

    public function testListCountsTheDevicesOfEachZone(): void
    {
        $counts = array_column($this->zones()->list(), 'device_count', 'name');

        self::assertSame(3, $counts['Room 301']);
        self::assertSame(4, $counts['Lab 4']);
    }

    public function testListShowsOccupancyAsItWasAtTheSimulatedTime(): void
    {
        $pdo = $this->pdo();
        $pdo->exec("INSERT INTO occupancy_log (zone_id, occupied, source, sim_time) VALUES
            (1, 1, 'SCENARIO', '2026-12-20 23:00:00'),
            (1, 0, 'SCENARIO', '2026-12-21 00:30:00')");

        $occupied = array_column($this->zones()->list(), 'occupied', 'name');

        self::assertTrue($occupied['Room 301'], 'the 23:00 row is the latest at or before 00:00');
        self::assertFalse($occupied['Room 302'], 'a zone with no row is empty');
    }

    public function testListUsesTheZoneFlagWhenThereIsNoSimulation(): void
    {
        $this->pdo()->exec('DELETE FROM sim_state');
        $this->pdo()->exec('UPDATE zones SET occupied = 1 WHERE id = 2');

        $occupied = array_column($this->zones()->list(), 'occupied', 'name');

        self::assertTrue($occupied['Room 302']);
        self::assertFalse($occupied['Room 301']);
    }

    /**
     * Audit M1: a room's QR token lets anyone who holds it mark the room occupied or empty, so the
     * list sends it only to the owner of that place (CR-002), and lists only the viewer's own rooms.
     */
    public function testTheQrTokenGoesOnlyToWhoeverMayManageThePlace(): void
    {
        $pdo = $this->pdo();
        $pdo->exec("DELETE FROM sites WHERE name = 'Owner Flat'");
        $owner = $this->member('owner@qr-token.test');
        $other = $this->member('other@qr-token.test');
        $pdo->prepare("INSERT INTO sites (name, type, created_by) VALUES ('Owner Flat', 'HOME', ?)")->execute([$owner->id]);
        $siteId = (int) $pdo->lastInsertId();
        $pdo->prepare("INSERT INTO zones (site_id, name, floor, type, qr_token) VALUES (?, 'Owner Bedroom', '1', 'HOME_ROOM', ?)")
            ->execute([$siteId, str_repeat('a', 32)]);
        $superAdmin = new User(1, 'EcoSync Super Admin', 'superadmin@ecosync.local', 'x', User::SUPER_ADMIN, User::ACTIVE, '2026-12-17 00:00:00');

        $tokens = fn (User $viewer): array => array_column($this->zones()->list($viewer), 'qr_token', 'name');
        self::assertSame(str_repeat('a', 32), $tokens($owner)['Owner Bedroom'], 'the owner prints the QR codes of their own rooms');
        self::assertArrayNotHasKey('Owner Bedroom', $tokens($other), "another user does not even see the owner's room");
        self::assertArrayNotHasKey('Room 301', $tokens($other), 'nor the UIU rooms');
        self::assertSame([], $tokens($superAdmin), 'the Super Admin sees no room at all');
        self::assertNotNull($tokens(new User(2, 'UIU Building', 'uiu@ecosync.local', 'x', User::USER, User::ACTIVE, '2026-12-17 00:00:00'))['Room 301'], 'the UIU account prints the UIU codes');
        $pdo->exec('DELETE FROM zones WHERE site_id = ' . $siteId);
        $pdo->exec('DELETE FROM sites WHERE id = ' . $siteId);
    }

    private function member(string $email): User
    {
        $pdo = $this->pdo();
        $pdo->prepare('DELETE FROM users WHERE email = ?')->execute([$email]);
        $pdo->prepare("INSERT INTO users (full_name, email, password_hash, role, status) VALUES ('Zone User', ?, 'x', 'USER', 'ACTIVE')")
            ->execute([$email]);
        return new User((int) $pdo->lastInsertId(), 'Zone User', $email, 'x', User::USER, User::ACTIVE, '2026-12-17 00:00:00');
    }

    public function testCreateReturnsTheNewZoneWithAQrTokenAndNoDevices(): void
    {
        $zone = $this->zones()->create($this->input(['floor' => '5', 'type' => 'LAB']));

        self::assertSame('Seminar 1', $zone['name']);
        self::assertSame(5, $zone['floor']);
        self::assertSame('LAB', $zone['type']);
        self::assertSame(0, $zone['device_count']);
        self::assertFalse($zone['occupied']);
        self::assertMatchesRegularExpression('/^[0-9a-f]{32}$/', (string) $zone['qr_token']);
    }

    public function testCreateTrimsTheNameAndUppercasesTheType(): void
    {
        $zone = $this->zones()->create($this->input(['name' => '  Seminar 2  ', 'type' => 'office']));

        self::assertSame('Seminar 2', $zone['name']);
        self::assertSame('OFFICE', $zone['type']);
    }

    public function testCreateAcceptsAFloorBelowGroundLevel(): void
    {
        $zone = $this->zones()->create($this->input(['floor' => '-1']));

        self::assertSame(-1, $zone['floor']);
    }

    public function testEachNewZoneGetsItsOwnQrToken(): void
    {
        $first = $this->zones()->create($this->input(['name' => 'Seminar A']));
        $second = $this->zones()->create($this->input(['name' => 'Seminar B']));

        self::assertNotSame($first['qr_token'], $second['qr_token']);
    }

    public function testCreateAcceptsADescriptionOfExactlyOneThousandCharacters(): void
    {
        $zone = $this->zones()->create($this->input(['description' => str_repeat('d', 1000)]));

        self::assertSame(1000, mb_strlen((string) $zone['description']));
    }

    /** @return array<string, array{string, mixed}> */
    public static function invalidZoneInput(): array
    {
        return [
            'empty name' => ['name', '  '],
            'name too long' => ['name', str_repeat('z', 101)],
            'floor text' => ['floor', 'third'],
            'floor boolean' => ['floor', true],
            'floor fraction' => ['floor', '3.5'],
            'unknown type' => ['type', 'GYM'],
            'description too long' => ['description', str_repeat('x', 1001)],
        ];
    }

    #[DataProvider('invalidZoneInput')]
    public function testCreateRejectsInvalidInputAndWritesNothing(string $field, mixed $value): void
    {
        $before = $this->zoneCount();

        try {
            $this->zones()->create($this->input([$field => $value]));
            self::fail('Expected ValidationException');
        } catch (ValidationException) {
            self::assertSame($before, $this->zoneCount());
        }
    }

    public function testCreateRejectsANameThatAlreadyExists(): void
    {
        $this->expectException(ConflictException::class);
        $this->zones()->create($this->input(['name' => 'Lab 4']));
    }

    public function testUpdateOfUnknownZoneIsNotFound(): void
    {
        $this->expectException(NotFoundException::class);
        $this->zones()->update(999, $this->input());
    }

    public function testUpdateChangesTheFieldsOfAZone(): void
    {
        $id = $this->zones()->create($this->input())['id'];

        $zone = $this->zones()->update($id, $this->input(['name' => 'Seminar 9', 'floor' => '6', 'type' => 'HOME_ROOM', 'description' => 'Moved']));

        self::assertSame('Seminar 9', $zone['name']);
        self::assertSame(6, $zone['floor']);
        self::assertSame('HOME_ROOM', $zone['type']);
        self::assertSame('Moved', $zone['description']);
    }

    public function testUpdateKeepsTheSameNameWithoutAConflict(): void
    {
        $id = $this->zones()->create($this->input())['id'];

        $zone = $this->zones()->update($id, $this->input(['floor' => '7']));

        self::assertSame(7, $zone['floor']);
    }

    public function testUpdateToAnotherZonesNameIsAConflictAndChangesNothing(): void
    {
        $id = $this->zones()->create($this->input())['id'];

        try {
            $this->zones()->update($id, $this->input(['name' => 'Room 301']));
            self::fail('Expected ConflictException');
        } catch (ConflictException $e) {
            self::assertSame('A room named "Room 301" already exists.', $e->getMessage());
        }
        self::assertSame('Seminar 1', $this->repository()->findById($id)['name']);
    }

    public function testUpdateRejectsAnUnknownZoneType(): void
    {
        $id = $this->zones()->create($this->input())['id'];

        $this->expectException(ValidationException::class);
        $this->zones()->update($id, $this->input(['type' => 'GYM']));
    }

    public function testDeleteOfUnknownZoneIsNotFound(): void
    {
        $this->expectException(NotFoundException::class);
        $this->zones()->delete(999);
    }

    public function testDeleteRemovesAZoneWithoutDevices(): void
    {
        $id = $this->zones()->create($this->input())['id'];

        $this->zones()->delete($id);

        self::assertNull($this->repository()->findById($id));
    }

    public function testDeleteOfAZoneWithDevicesNamesTheDeviceCount(): void
    {
        $labId = $this->zoneIdNamed('Lab 4');

        try {
            $this->zones()->delete($labId);
            self::fail('Expected ConflictException');
        } catch (ConflictException $e) {
            self::assertSame('Cannot delete room because it still has 4 device(s).', $e->getMessage());
        }
        self::assertNotNull($this->repository()->findById($labId));
    }

    public function testRepositoryFindByIdReturnsNullForAnUnknownZone(): void
    {
        self::assertNull($this->repository()->findById(999));
    }

    public function testRepositoryFindByNameReturnsNullWhenNoZoneHasTheName(): void
    {
        self::assertNull($this->repository()->findByName('Nowhere'));
    }

    public function testRepositoryCountDevicesCountsOnlyTheGivenZone(): void
    {
        self::assertSame(4, $this->repository()->countDevices($this->zoneIdNamed('Lab 4')));
    }

    public function testRepositoryCreateWithADuplicateQrTokenIsAConflict(): void
    {
        $existingToken = (string) $this->pdo()->query('SELECT qr_token FROM zones WHERE id = 1')->fetchColumn();

        $this->expectException(ConflictException::class);
        $this->expectExceptionMessage('A zone conflict occurred while creating the zone.');
        $this->repository()->create('Gym', 1, 'CLASSROOM', '', $existingToken);
    }

    public function testRepositoryUpdateToADuplicateNameIsAConflict(): void
    {
        $id = $this->zones()->create($this->input())['id'];

        $this->expectException(ConflictException::class);
        $this->expectExceptionMessage('A zone conflict occurred while updating the zone.');
        $this->repository()->update($id, 'Lab 4', 2, 'CLASSROOM', '');
    }

    public function testRepositoryDeleteOfAZoneWithDevicesIsRefusedByTheDatabase(): void
    {
        $this->expectException(ConflictException::class);
        $this->expectExceptionMessage('Zone cannot be deleted while devices still belong to it.');
        $this->repository()->delete($this->zoneIdNamed('Room 301'));
    }
}
