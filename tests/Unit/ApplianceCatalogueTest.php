<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Devices\ApplianceCatalogue;
use App\Devices\DeviceCategories;
use PHPUnit\Framework\TestCase;
use UnexpectedValueException;

/** SCRUM-111: the appliance catalogue file loads, every entry is usable, and a broken file is refused. */
final class ApplianceCatalogueTest extends TestCase
{
    /** @return array<string, mixed> a small valid catalogue to break one field at a time */
    private static function valid(): array
    {
        return [
            'version' => 1,
            'note' => 'Typical values, not measured.',
            'volts' => 220,
            'appliances' => [
                ['key' => 'fan', 'name' => 'Fan', 'category' => 'FAN', 'typical_watts' => 75, 'label_hint' => 'Look for W.', 'auto_off_safe' => true],
                ['key' => 'fridge', 'name' => 'Fridge', 'category' => 'REFRIGERATION', 'typical_watts' => 150, 'label_hint' => 'Look for W.', 'auto_off_safe' => false],
            ],
        ];
    }

    /** @param array<string, mixed> $data */
    private static function assertRefused(array $data, string $why): void
    {
        try {
            ApplianceCatalogue::fromJson((string) json_encode($data));
            self::fail("accepted: $why");
        } catch (UnexpectedValueException $e) {
            self::assertNotSame('', $e->getMessage(), $why);
        }
    }

    public function testTheShippedFileLoadsAndEveryEntryIsUsable(): void
    {
        $catalogue = new ApplianceCatalogue();
        self::assertGreaterThanOrEqual(1, $catalogue->version());
        $all = $catalogue->all();
        self::assertGreaterThanOrEqual(80, count($all), 'SCRUM-120: at least 80 common household and office items');
        foreach ($all as $item) {
            self::assertTrue(DeviceCategories::isKnown($item['category']), $item['key']);
            self::assertGreaterThanOrEqual(1, $item['typical_watts'], $item['key']);
            self::assertLessThanOrEqual(20000, $item['typical_watts'], $item['key']);
            self::assertSame(0, $item['typical_watts'] % 5, "{$item['key']}: typical watts are round numbers");
            self::assertNotSame('', trim($item['label_hint']), $item['key']);
            self::assertArrayNotHasKey('name_bn', $item, "{$item['key']}: names are English only");
            self::assertDoesNotMatchRegularExpression('/\p{Bengali}/u', $item['name'] . $item['label_hint'], "{$item['key']}: English only");
        }
        $shape = $catalogue->toArray();
        self::assertSame(['version', 'note', 'volts', 'appliances'], array_keys($shape));
        self::assertStringContainsString('not measurements', $shape['note']);
    }

    public function testItHasTheCommonHouseholdAndOfficeItems(): void
    {
        $catalogue = new ApplianceCatalogue();
        foreach ([
            'ceiling_fan', 'table_fan', 'led_tube', 'led_bulb', 'energy_saver_bulb', 'split_ac_1_ton', 'split_ac_1_5_ton',
            'refrigerator', 'deep_freezer', 'tv_led_32', 'tv_led_43', 'desktop_pc', 'laptop', 'monitor', 'printer',
            'wifi_router', 'microwave', 'rice_cooker', 'electric_kettle', 'clothes_iron', 'water_pump', 'geyser',
            'washing_machine', 'projector', 'cctv_dvr',
        ] as $key) {
            self::assertNotNull($catalogue->find($key), $key);
        }
        self::assertNull($catalogue->find('toaster_9000'));
        self::assertSame('HVAC', $catalogue->find('split_ac_1_ton')['category'], 'ACs stay HVAC, so the AC rules see them');
        self::assertSame('LIGHTING', $catalogue->find('led_tube')['category'], 'lights stay LIGHTING, so lights off in empty zones sees them');
    }

    public function testFridgesFreezersAndMedicalEquipmentAreNotSafeToSwitchOff(): void
    {
        $catalogue = new ApplianceCatalogue();
        foreach (['refrigerator', 'deep_freezer', 'medical_equipment'] as $key) {
            self::assertFalse($catalogue->find($key)['auto_off_safe'], $key);
        }
        self::assertTrue($catalogue->find('ceiling_fan')['auto_off_safe']);
    }

    public function testAValidCatalogueLoadsFromJson(): void
    {
        $catalogue = ApplianceCatalogue::fromJson((string) json_encode(self::valid()));
        self::assertSame(['fan', 'fridge'], array_column($catalogue->all(), 'key'));
        self::assertFalse($catalogue->find('fridge')['auto_off_safe']);
    }

    public function testBrokenCataloguesAreRefused(): void
    {
        $cases = [];
        $d = self::valid(); $d['version'] = 0; $cases['version 0'] = $d;
        $d = self::valid(); $d['version'] = '1'; $cases['version as text'] = $d;
        $d = self::valid(); $d['note'] = ' '; $cases['blank note'] = $d;
        $d = self::valid(); $d['volts'] = 110; $cases['other volts'] = $d;
        $d = self::valid(); $d['appliances'] = []; $cases['no appliances'] = $d;
        $d = self::valid(); $d['appliances'][1]['key'] = 'fan'; $cases['duplicate key'] = $d;
        $d = self::valid(); $d['appliances'][0]['key'] = 'Ceiling Fan'; $cases['key with spaces'] = $d;
        $d = self::valid(); $d['appliances'][0]['name'] = ''; $cases['empty name'] = $d;
        $d = self::valid(); $d['appliances'][0]['category'] = 'TOASTER'; $cases['unknown category'] = $d;
        $d = self::valid(); $d['appliances'][0]['typical_watts'] = 0; $cases['zero watts'] = $d;
        $d = self::valid(); $d['appliances'][0]['typical_watts'] = 20001; $cases['too many watts'] = $d;
        $d = self::valid(); $d['appliances'][0]['typical_watts'] = 7.5; $cases['fractional watts'] = $d;
        $d = self::valid(); unset($d['appliances'][0]['label_hint']); $cases['no hint'] = $d;
        $d = self::valid(); $d['appliances'][0]['auto_off_safe'] = 'yes'; $cases['auto_off_safe as text'] = $d;
        $d = self::valid(); $d['appliances'][0] = 'fan'; $cases['entry not an object'] = $d;
        foreach ($cases as $why => $data) {
            self::assertRefused($data, $why);
        }
    }

    public function testNotJsonAndAMissingFileAreRefused(): void
    {
        try {
            ApplianceCatalogue::fromJson('{nope');
            self::fail('accepted bad JSON');
        } catch (UnexpectedValueException $e) {
            self::assertStringContainsString('not valid JSON', $e->getMessage());
        }
        $this->expectException(UnexpectedValueException::class);
        new ApplianceCatalogue(__DIR__ . '/no-such-catalogue.json');
    }

    /** SCRUM-120: the items the ticket names, and the ones that must never be switched off by a rule. */
    public function testItHasTheSCRUM120ItemsWithTheSafeDefaults(): void
    {
        $catalogue = new ApplianceCatalogue();
        foreach (['room_heater', 'hair_dryer', 'blender', 'induction_cooker', 'air_cooler', 'exhaust_fan', 'ips_inverter', 'aquarium_pump'] as $key) {
            self::assertNotNull($catalogue->find($key), $key);
        }
        foreach (['ips_inverter', 'ups', 'aquarium_pump', 'aquarium_heater', 'oxygen_concentrator', 'cpap', 'incubator',
            'mini_fridge', 'double_door_fridge', 'network_switch', 'cctv_camera', 'deep_tube_well_pump'] as $key) {
            self::assertFalse($catalogue->find($key)['auto_off_safe'] ?? true, "$key keeps running: never switched off by a rule");
        }
        self::assertSame('Ceiling fan', $catalogue->find('ceiling_fan')['name'] ?? null);
        $fans = array_filter($catalogue->all(), static fn (array $a): bool => stripos($a['name'], 'fan') !== false);
        self::assertGreaterThanOrEqual(7, count($fans));
    }
}
