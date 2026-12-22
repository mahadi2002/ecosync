<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Exceptions\ConflictException;
use App\Exceptions\ValidationException;
use App\Models\User;
use App\Repositories\DeviceRepository;
use App\Repositories\ZoneRepository;
use App\Services\DeviceService;
use App\Services\ZoneService;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * SCRUM-11 and SCRUM-12: zone and device rules, run against the real schema.
 * Rohana's checks from her ZoneAndDeviceValidationTest script, as PHPUnit tests.
 */
final class ZoneAndDeviceServiceTest extends DatabaseTestCase
{
    private function zones(): ZoneService
    {
        return new ZoneService(new ZoneRepository($this->pdo()));
    }

    private function devices(): DeviceService
    {
        return new DeviceService(new DeviceRepository($this->pdo()));
    }

    /** CR-002: the UIU account, owner of the seeded rooms. */
    private function superAdmin(): User
    {
        return new User(2, 'UIU Building', 'uiu@ecosync.local', 'x', User::USER, User::ACTIVE, '2026-12-17 00:00:00');
    }

    public function testZoneWithDevicesCannotBeDeleted(): void
    {
        $this->expectException(ConflictException::class);
        $this->zones()->delete(1); // Room 301 has devices in the seed
    }

    /** @return array<string, array{mixed}> */
    public static function badWatts(): array
    {
        return ['zero' => [0], 'negative' => [-5], 'too high' => [20001], 'text' => ['abc'], 'fraction' => [12.5]];
    }

    #[DataProvider('badWatts')]
    public function testCreateRejectsBadRatedWatt(mixed $watts): void
    {
        $this->expectException(ValidationException::class);
        $this->devices()->create(
            ['zone_id' => 2, 'name' => 'Test AC', 'category' => 'HVAC', 'priority' => 'LOW', 'rated_watt' => $watts],
            $this->superAdmin()
        );
    }

    /** @return array<string, array{int}> */
    public static function goodWatts(): array
    {
        return ['lowest' => [1], 'typical' => [1500], 'highest' => [20000]];
    }

    #[DataProvider('goodWatts')]
    public function testCreateAcceptsRatedWattFrom1To20000(int $watts): void
    {
        $created = $this->devices()->create(
            ['zone_id' => 2, 'name' => "Test AC $watts", 'category' => 'HVAC', 'priority' => 'LOW', 'rated_watt' => $watts],
            $this->superAdmin()
        );

        self::assertGreaterThan(0, (int) ($created['id'] ?? 0));
    }

    public function testDuplicateZoneNameIsAConflict(): void
    {
        $this->expectException(ConflictException::class);
        $this->zones()->create(['name' => 'Room 301', 'floor' => '3', 'type' => 'CLASSROOM', 'description' => '']);
    }
}
