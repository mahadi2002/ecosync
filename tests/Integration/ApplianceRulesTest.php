<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Repositories\DashboardRepository;
use App\Repositories\DeviceStateRepository;
use App\Repositories\RuleEngineRepository;
use App\Simulation\RuleEngine;
use DateTimeImmutable;

/**
 * SCRUM-111: the saving rules leave the household categories alone. "Lights off in empty zones"
 * still switches off LIGHTING only, the AC rules act on HVAC only, and a fridge is never switched off.
 */
final class ApplianceRulesTest extends DatabaseTestCase
{
    private const DAY = '2026-12-21';
    private const NEW_CATEGORIES = ['FAN', 'REFRIGERATION', 'ENTERTAINMENT', 'KITCHEN', 'WATER_PUMP', 'OTHER'];

    protected function setUp(): void
    {
        $pdo = $this->pdo();
        $pdo->exec("DELETE FROM devices WHERE name LIKE 'Test %'");
        $pdo->exec('DELETE FROM device_state_log');
        $pdo->exec('DELETE FROM occupancy_log');
        $pdo->exec('DELETE FROM external_cache');
        $pdo->exec('UPDATE rules SET enabled = 1');
        $pdo->exec("UPDATE devices SET state = 'ON', override_until = NULL WHERE name = 'Lights-301'");
    }

    private function engine(): RuleEngine
    {
        $pdo = $this->pdo();
        return new RuleEngine(new RuleEngineRepository($pdo), new DeviceStateRepository($pdo), new DashboardRepository($pdo));
    }

    private function addDevice(string $name, string $category, string $state, bool $safety = false): int
    {
        $this->pdo()->prepare(
            'INSERT INTO devices (zone_id, name, category, rated_watt, safety_critical, state) VALUES (1, ?, ?, 500, ?, ?)'
        )->execute([$name, $category, (int) $safety, $state]);
        return (int) $this->pdo()->lastInsertId();
    }

    private function state(string $name): string
    {
        $stmt = $this->pdo()->prepare('SELECT state FROM devices WHERE name = ?');
        $stmt->execute([$name]);
        return (string) $stmt->fetchColumn();
    }

    private function emptyRoom301AndHighCarbonAndSun(): void
    {
        $pdo = $this->pdo();
        $pdo->prepare("INSERT INTO occupancy_log (zone_id, occupied, source, sim_time) VALUES (1, 0, 'SCENARIO', ?)")
            ->execute([self::DAY . ' 09:00:00']);
        $pdo->prepare("REPLACE INTO external_cache (source, payload, fetched_at, ok) VALUES ('CARBON', ?, NOW(), 1)")
            ->execute([json_encode(['carbonIntensity' => 700])]);
        $pdo->prepare("REPLACE INTO external_cache (source, payload, fetched_at, ok) VALUES ('WEATHER', ?, NOW(), 1)")
            ->execute([json_encode(['current' => ['shortwave_radiation' => 800, 'temperature_2m' => 35]])]);
    }

    public function testNoRuleTouchesTheNewCategoriesInAnEmptyRoom(): void
    {
        $ids = [];
        foreach (self::NEW_CATEGORIES as $category) {
            $ids[] = $this->addDevice("Test $category", $category, 'ON');
        }
        $this->emptyRoom301AndHighCarbonAndSun();

        $decisions = $this->engine()->run(new DateTimeImmutable(self::DAY . ' 10:00:00'));

        self::assertSame('OFF', $this->state('Lights-301'), 'lights off in empty zones still works');
        foreach (self::NEW_CATEGORIES as $category) {
            self::assertSame('ON', $this->state("Test $category"), $category);
        }
        self::assertSame([], array_values(array_intersect($ids, array_column($decisions, 'device_id'))), 'no decision about them');
    }

    public function testAFridgeMarkedSafetyCriticalStaysOnEvenIfFiledAsLighting(): void
    {
        // A fridge saved in the wrong category is still kept on by its safety flag.
        $this->addDevice('Test Fridge as light', 'LIGHTING', 'ON', true);
        $this->emptyRoom301AndHighCarbonAndSun();

        $this->engine()->run(new DateTimeImmutable(self::DAY . ' 10:00:00'));

        self::assertSame('ON', $this->state('Test Fridge as light'));
    }

    public function testTheStateMachineAcceptsTheNewCategoriesForOnAndOffOnly(): void
    {
        foreach (self::NEW_CATEGORIES as $category) {
            self::assertNull(\App\Services\DeviceStateMachine::refusal('ON', 'OFF', $category, false, 'MANUAL'), $category);
            self::assertNull(\App\Services\DeviceStateMachine::refusal('OFF', 'ON', $category, false, 'RULE'), $category);
            self::assertSame("A $category device cannot be PAUSED", \App\Services\DeviceStateMachine::refusal('ON', 'PAUSED', $category, false, 'RULE'));
            self::assertSame(
                'A safety-critical device cannot be changed to OFF by RULE',
                \App\Services\DeviceStateMachine::refusal('ON', 'OFF', $category, true, 'RULE')
            );
        }
    }
}
