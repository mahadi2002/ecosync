<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Exceptions\ConflictException;
use App\Exceptions\ForbiddenException;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Models\User;
use App\Repositories\DeviceRepository;
use App\Services\DeviceService;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Device rules from the service layer: who may set safety_critical, EV charger states,
 * input checks and what ends up in the devices table. Zones 1 and 2 are from the seed.
 */
final class DeviceServiceTest extends DatabaseTestCase
{
    protected function setUp(): void
    {
        $pdo = $this->pdo();
        $pdo->exec('DELETE FROM devices');
        $insert = $pdo->prepare(
            'INSERT INTO devices (zone_id, name, category, rated_watt, priority, safety_critical, state)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        );
        $insert->execute([1, 'AC-A', 'HVAC', 1500, 'LOW', 0, 'ON']);
        $insert->execute([1, 'Server', 'IT_LOAD', 1200, 'HIGH', 1, 'ON']);
        $insert->execute([2, 'Lights-B', 'LIGHTING', 240, 'LOW', 0, 'OFF']);
    }

    private function service(): DeviceService
    {
        return new DeviceService(new DeviceRepository($this->pdo()));
    }

    /** CR-002: the seeded UIU account, the owner of the Space these rooms are in. */
    private function admin(): User
    {
        return new User(2, 'UIU Building', 'uiu@ecosync.local', 'x', User::USER, User::ACTIVE, '2026-12-17 00:00:00');
    }

    /** The owner decides whether a device is safety-critical (CR-002). */
    private function superAdmin(): User
    {
        return $this->admin();
    }

    /** A User who does not own the Space. */
    private function stranger(): User
    {
        return new User(999, 'Stranger', 'stranger@ecosync.local', 'x', User::USER, User::ACTIVE, '2026-12-17 00:00:00');
    }

    public function testTheSuperAdminCannotAddOrChangeDevices(): void
    {
        $realSuperAdmin = new User(1, 'EcoSync Super Admin', 'superadmin@ecosync.local', 'x', User::SUPER_ADMIN, User::ACTIVE, '2026-12-17 00:00:00');
        $this->expectException(ForbiddenException::class);
        $this->service()->create($this->input(), $realSuperAdmin);
    }

    /** @param array<string, mixed> $overrides */
    private function input(array $overrides = []): array
    {
        return array_merge([
            'zone_id' => 2,
            'name' => 'Projector-B',
            'category' => 'IT_LOAD',
            'priority' => 'LOW',
            'rated_watt' => 300,
        ], $overrides);
    }

    private function id(string $name): int
    {
        $stmt = $this->pdo()->prepare('SELECT id FROM devices WHERE name = ?');
        $stmt->execute([$name]);
        return (int) $stmt->fetchColumn();
    }

    private function deviceCount(): int
    {
        return (int) $this->pdo()->query('SELECT COUNT(*) FROM devices')->fetchColumn();
    }

    private function insertDevice(string $name, string $category, string $state): int
    {
        $this->pdo()->prepare(
            'INSERT INTO devices (zone_id, name, category, rated_watt, priority, safety_critical, state)
             VALUES (1, ?, ?, 7000, \'LOW\', 0, ?)'
        )->execute([$name, $category, $state]);
        return $this->id($name);
    }

    private function categoryOf(int $id): string
    {
        $stmt = $this->pdo()->prepare('SELECT category FROM devices WHERE id = ?');
        $stmt->execute([$id]);
        return (string) $stmt->fetchColumn();
    }

    public function testListForUnknownZoneIsNotFound(): void
    {
        $this->expectException(NotFoundException::class);
        $this->service()->list(999);
    }

    public function testListReturnsOnlyTheDevicesOfThatZone(): void
    {
        $names = array_column($this->service()->list(1), 'name');

        self::assertSame(['AC-A', 'Server'], $names);
    }

    public function testListWithoutZoneReturnsEveryDevice(): void
    {
        self::assertCount(3, $this->service()->list());
    }

    public function testAdminCannotCreateSafetyCriticalDevice(): void
    {
        try {
            $this->service()->create($this->input(['safety_critical' => true]), $this->stranger());
            self::fail('Expected ForbiddenException');
        } catch (ForbiddenException $e) {
            self::assertSame('Only the owner of this Space can change its devices.', $e->getMessage());
        }
        self::assertSame(3, $this->deviceCount(), 'nothing is written after a refusal');
    }

    public function testAdminCanCreateADeviceThatIsNotSafetyCritical(): void
    {
        $created = $this->service()->create($this->input(['safety_critical' => false]), $this->admin());

        self::assertFalse($created['safety_critical']);
        self::assertSame('Projector-B', $created['name']);
        self::assertSame(2, $created['zone_id']);
        self::assertSame(300, $created['rated_watt']);
    }

    public function testSuperAdminCanCreateSafetyCriticalDevice(): void
    {
        $created = $this->service()->create($this->input(['safety_critical' => true]), $this->superAdmin());

        self::assertTrue($created['safety_critical']);
        self::assertSame('ON', $created['state'], 'a safety-critical device starts ON');
        self::assertTrue($this->id('Projector-B') > 0);
    }

    public function testCreateInUnknownZoneIsNotFound(): void
    {
        $this->expectException(NotFoundException::class);
        $this->service()->create($this->input(['zone_id' => 999]), $this->admin());
    }

    public function testCreateDefaultsPriorityToLow(): void
    {
        $input = $this->input();
        unset($input['priority']);

        $created = $this->service()->create($input, $this->admin());

        self::assertSame('LOW', $created['priority']);
    }

    public function testCreateTrimsTheNameAndUppercasesTheCategory(): void
    {
        $created = $this->service()->create(
            $this->input(['name' => '  Projector-B  ', 'category' => 'it_load']),
            $this->admin()
        );

        self::assertSame('Projector-B', $created['name']);
        self::assertSame('IT_LOAD', $created['category']);
    }

    /** @return array<string, array{string, mixed}> */
    public static function invalidCreateInput(): array
    {
        return [
            'empty name' => ['name', '   '],
            'name too long' => ['name', str_repeat('n', 101)],
            'unknown category' => ['category', 'HEATING'],
            'unknown priority' => ['priority', 'MEDIUM'],
            'zone id zero' => ['zone_id', 0],
            'zone id text' => ['zone_id', 'abc'],
            'zone id missing' => ['zone_id', null],
            'watt zero' => ['rated_watt', 0],
            'watt above limit' => ['rated_watt', 20001],
            'watt boolean' => ['rated_watt', true],
            'watt fraction' => ['rated_watt', '12.5'],
            'watt negative' => ['rated_watt', '-5'],
        ];
    }

    #[DataProvider('invalidCreateInput')]
    public function testCreateRejectsInvalidInputAndWritesNothing(string $field, mixed $value): void
    {
        $this->expectException(ValidationException::class);
        try {
            $this->service()->create($this->input([$field => $value]), $this->admin());
        } finally {
            self::assertSame(3, $this->deviceCount());
        }
    }

    public function testUpdateOfUnknownDeviceIsNotFound(): void
    {
        $this->expectException(NotFoundException::class);
        $this->service()->update(999, $this->input(), $this->admin());
    }

    public function testUpdateToUnknownZoneIsNotFound(): void
    {
        $this->expectException(NotFoundException::class);
        $this->service()->update($this->id('AC-A'), $this->input(['zone_id' => 999]), $this->admin());
    }

    public function testUpdateRejectsInvalidPriorityAndKeepsTheRow(): void
    {
        $id = $this->id('AC-A');

        try {
            $this->service()->update($id, $this->input(['priority' => 'MEDIUM']), $this->admin());
            self::fail('Expected ValidationException');
        } catch (ValidationException $e) {
            self::assertSame('Invalid priority. Allowed: HIGH, LOW.', $e->getMessage());
        }
        self::assertSame('AC-A', $this->service()->list(1)[0]['name']);
    }

    public function testUpdateChangesTheFieldsAndPersistsThem(): void
    {
        $id = $this->id('AC-A');

        $updated = $this->service()->update(
            $id,
            $this->input(['zone_id' => 2, 'name' => 'AC-B', 'category' => 'HVAC', 'priority' => 'HIGH', 'rated_watt' => 900]),
            $this->admin()
        );

        self::assertSame(2, $updated['zone_id']);
        self::assertSame('AC-B', $updated['name']);
        self::assertSame('HIGH', $updated['priority']);
        self::assertSame(900, $updated['rated_watt']);
    }

    /** @return array<string, array{string}> */
    public static function eventRestrictedStates(): array
    {
        return ['paused' => ['PAUSED'], 'throttled' => ['THROTTLED']];
    }

    #[DataProvider('eventRestrictedStates')]
    public function testEvChargerInRestrictedStateCannotChangeCategory(string $state): void
    {
        $id = $this->insertDevice('Bay-1', 'EV_CHARGER', $state);

        try {
            $this->service()->update($id, $this->input(['name' => 'Bay-1', 'category' => 'HVAC', 'zone_id' => 1]), $this->admin());
            self::fail('Expected ConflictException');
        } catch (ConflictException $e) {
            self::assertSame("Cannot change category from EV_CHARGER while device state is {$state}.", $e->getMessage());
        }
        self::assertSame('EV_CHARGER', $this->categoryOf($id));
    }

    public function testEvChargerThatIsOffCanChangeCategory(): void
    {
        $id = $this->insertDevice('Bay-2', 'EV_CHARGER', 'OFF');

        $updated = $this->service()->update($id, $this->input(['name' => 'Bay-2', 'category' => 'IT_LOAD', 'zone_id' => 1]), $this->admin());

        self::assertSame('IT_LOAD', $updated['category']);
    }

    public function testAdminCannotSetSafetyCriticalOnAnExistingDevice(): void
    {
        $id = $this->id('AC-A');

        $this->expectException(ForbiddenException::class);
        $this->service()->update($id, $this->input(['name' => 'AC-A', 'category' => 'HVAC', 'zone_id' => 1, 'safety_critical' => true]), $this->stranger());
    }

    public function testAdminCannotClearSafetyCriticalOnAnExistingDevice(): void
    {
        $id = $this->id('Server');

        try {
            $this->service()->update($id, $this->input(['name' => 'Server', 'category' => 'IT_LOAD', 'zone_id' => 1, 'safety_critical' => false]), $this->stranger());
            self::fail('Expected ForbiddenException');
        } catch (ForbiddenException $e) {
            self::assertSame('Only the owner of this Space can change its devices.', $e->getMessage());
        }
        self::assertSame(1, (int) $this->pdo()->query("SELECT safety_critical FROM devices WHERE id = {$id}")->fetchColumn());
    }

    public function testAdminUpdateWithoutSafetyFieldKeepsTheSafetyFlag(): void
    {
        $id = $this->id('Server');

        $updated = $this->service()->update($id, $this->input(['name' => 'Server B', 'category' => 'IT_LOAD', 'zone_id' => 1]), $this->admin());

        self::assertTrue($updated['safety_critical']);
        self::assertSame('Server B', $updated['name']);
    }

    public function testSuperAdminCanSetSafetyCriticalOnAnExistingDevice(): void
    {
        $id = $this->id('AC-A');

        $updated = $this->service()->update($id, $this->input(['name' => 'AC-A', 'category' => 'HVAC', 'zone_id' => 1, 'safety_critical' => true]), $this->superAdmin());

        self::assertTrue($updated['safety_critical']);
    }

    public function testDeleteOfUnknownDeviceIsNotFound(): void
    {
        $this->expectException(NotFoundException::class);
        $this->service()->delete(999);
    }

    public function testDeleteRemovesTheDeviceRow(): void
    {
        $id = $this->id('Lights-B');

        $this->service()->delete($id);

        self::assertNull((new DeviceRepository($this->pdo()))->findById($id));
        self::assertSame(2, $this->deviceCount());
    }

    public function testRepositoryFindByIdCastsColumnsToPhpTypes(): void
    {
        $row = (new DeviceRepository($this->pdo()))->findById($this->id('Server'));

        self::assertSame(1200, $row['rated_watt']);
        self::assertTrue($row['safety_critical']);
        self::assertSame(0.0, $row['active_hours']);
        self::assertSame(1, $row['zone_id']);
    }

    public function testRepositoryFindByIdReturnsNullForUnknownId(): void
    {
        self::assertNull((new DeviceRepository($this->pdo()))->findById(999));
    }
}
