<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Devices\ApplianceCatalogue;
use App\Exceptions\ForbiddenException;
use App\Exceptions\ValidationException;
use App\Models\User;
use App\Repositories\DeviceRepository;
use App\Services\DeviceService;

/**
 * SCRUM-111: devices from the appliance catalogue, watts from amps (220 x A) and the safety default.
 * Zones 1 and 2 are from the seed.
 */
final class ApplianceDeviceTest extends DatabaseTestCase
{
    protected function setUp(): void
    {
        $this->pdo()->exec("DELETE FROM devices WHERE name LIKE 'Test %' OR name IN ('Refrigerator', 'Ceiling fan')");
    }

    private function service(): DeviceService
    {
        return new DeviceService(new DeviceRepository($this->pdo()), new ApplianceCatalogue());
    }

    /** CR-002: the UIU account, owner of the seeded rooms; it decides what is safety-critical. */
    private function admin(): User
    {
        return new User(2, 'UIU Building', 'uiu@ecosync.local', 'x', User::USER, User::ACTIVE, '2026-12-17 00:00:00');
    }

    private function superAdmin(): User
    {
        return $this->admin();
    }

    /** @return array<string, mixed> */
    private function row(int $id): array
    {
        $stmt = $this->pdo()->prepare('SELECT name, category, rated_watt, watt_source, safety_critical FROM devices WHERE id = ?');
        $stmt->execute([$id]);
        return $stmt->fetch();
    }

    private function deviceCount(): int
    {
        return (int) $this->pdo()->query('SELECT COUNT(*) FROM devices')->fetchColumn();
    }

    public function testAFridgeFromTheCatalogueIsSafetyCriticalByDefault(): void
    {
        $fridge = $this->service()->create(['zone_id' => 2, 'appliance_key' => 'refrigerator'], $this->admin());

        self::assertTrue($fridge['safety_critical'], 'an Operator gets the safer default too');
        self::assertSame('Refrigerator', $fridge['name'], 'name from the catalogue');
        self::assertSame('REFRIGERATION', $fridge['category']);
        self::assertSame(150, $fridge['rated_watt'], 'the typical watts');
        self::assertSame('TYPICAL', $fridge['watt_source']);
        self::assertSame(1, (int) $this->row($fridge['id'])['safety_critical']);
        self::assertSame('ON', $fridge['state'], 'a fridge is running when it is added, and no rule switches it off');
    }

    public function testTheOwnerMayLowerTheDefaultWhenAsked(): void
    {
        $byOperator = $this->service()->create(
            ['zone_id' => 2, 'appliance_key' => 'refrigerator', 'name' => 'Test Fridge A'],
            $this->admin()
        );
        self::assertTrue($byOperator['safety_critical'], 'without the field the catalogue default holds');

        $askedOn = $this->service()->create(
            ['zone_id' => 2, 'appliance_key' => 'deep_freezer', 'name' => 'Test Freezer', 'safety_critical' => true],
            $this->admin()
        );
        self::assertTrue($askedOn['safety_critical'], 'asking for the default is not refused');

        $bySuperAdmin = $this->service()->create(
            ['zone_id' => 2, 'appliance_key' => 'refrigerator', 'name' => 'Test Fridge B', 'safety_critical' => false],
            $this->superAdmin()
        );
        self::assertFalse($bySuperAdmin['safety_critical']);
        self::assertSame('ON', $byOperator['state'], 'safety-critical devices start ON');
        self::assertSame('OFF', $bySuperAdmin['state'], 'not safety-critical: starts OFF like any other device');
    }

    public function testAnEntrySafeToSwitchOffIsNotSafetyCritical(): void
    {
        $fan = $this->service()->create(['zone_id' => 1, 'appliance_key' => 'ceiling_fan', 'name' => 'Test Fan', 'rated_watt' => 80], $this->admin());

        self::assertFalse($fan['safety_critical']);
        self::assertSame('FAN', $fan['category']);
        self::assertSame(80, $fan['rated_watt'], 'the label wins over the typical value');
        self::assertSame('LABEL', $fan['watt_source']);
        self::assertSame('OFF', $fan['state'], 'a device that may be switched off starts OFF');

        $marked = $this->service()->create(['zone_id' => 1, 'appliance_key' => 'ceiling_fan', 'name' => 'Test Fan 2', 'safety_critical' => true], $this->admin());
        self::assertTrue($marked['safety_critical'], 'the owner of the Space may mark one (CR-002)');
    }

    public function testHalfAnAmpIsSavedAs110WattsEstimated(): void
    {
        $device = $this->service()->create(
            ['zone_id' => 2, 'name' => 'Test Pump', 'category' => 'WATER_PUMP', 'amps' => 0.5],
            $this->superAdmin()
        );

        self::assertSame(110, $device['rated_watt']);
        self::assertSame('AMPS_ESTIMATE', $device['watt_source']);
        self::assertSame(['Test Pump', 'WATER_PUMP', 110, 'AMPS_ESTIMATE'], array_values(array_slice($this->row($device['id']), 0, 4)));

        $fromText = $this->service()->create(['zone_id' => 2, 'name' => 'Test TV', 'category' => 'ENTERTAINMENT', 'amps' => '0.25'], $this->admin());
        self::assertSame(55, $fromText['rated_watt']);
    }

    public function testEditingSwitchesBetweenAmpsAndLabelWatts(): void
    {
        $service = $this->service();
        $device = $service->create(['zone_id' => 2, 'name' => 'Test Kettle', 'category' => 'KITCHEN', 'rated_watt' => 1500], $this->admin());
        self::assertSame('LABEL', $device['watt_source']);

        $edited = $service->update($device['id'], ['zone_id' => 2, 'name' => 'Test Kettle', 'category' => 'KITCHEN', 'amps' => 7], $this->admin());
        self::assertSame(1540, $edited['rated_watt']);
        self::assertSame('AMPS_ESTIMATE', $edited['watt_source']);

        $back = $service->update($device['id'], ['zone_id' => 2, 'name' => 'Test Kettle', 'category' => 'KITCHEN', 'rated_watt' => 1800], $this->admin());
        self::assertSame(1800, $back['rated_watt']);
        self::assertSame('LABEL', $back['watt_source']);
    }

    public function testBadAmpsAndAppliancesAreRefusedAndWriteNothing(): void
    {
        $base = ['zone_id' => 2, 'name' => 'Test Bad', 'category' => 'OTHER'];
        $cases = [
            'both watts and amps' => $base + ['rated_watt' => 100, 'amps' => 0.5],
            'zero amps' => $base + ['amps' => 0],
            'negative amps' => $base + ['amps' => -1],
            'too many amps' => $base + ['amps' => 91],
            'amps as words' => $base + ['amps' => 'half'],
            'amps as a bool' => $base + ['amps' => true],
            'amps with a unit' => $base + ['amps' => '0.5A'],
            'unknown appliance' => $base + ['appliance_key' => 'toaster_9000', 'rated_watt' => 100],
            'unknown category' => ['zone_id' => 2, 'name' => 'Test Bad', 'category' => 'TOASTER', 'rated_watt' => 100],
            'no watts at all' => $base,
        ];
        $before = $this->deviceCount();
        foreach ($cases as $why => $input) {
            try {
                $this->service()->create($input, $this->superAdmin());
                self::fail("accepted: $why");
            } catch (ValidationException $e) {
                self::assertNotSame('', $e->getMessage(), $why);
            }
        }
        self::assertSame($before, $this->deviceCount());
    }

    public function testEveryNewCategoryCanBeSaved(): void
    {
        foreach (['FAN', 'REFRIGERATION', 'ENTERTAINMENT', 'KITCHEN', 'WATER_PUMP', 'OTHER'] as $category) {
            $device = $this->service()->create(['zone_id' => 1, 'name' => "Test $category", 'category' => strtolower($category), 'rated_watt' => 100], $this->admin());
            self::assertSame($category, $device['category']);
            self::assertFalse($device['safety_critical'], 'no catalogue entry, no safety default');
        }
    }
}
