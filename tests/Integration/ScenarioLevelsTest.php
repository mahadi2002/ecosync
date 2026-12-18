<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Repositories\DashboardRepository;
use App\Repositories\SettingsRepository;
use App\Services\DashboardService;
use App\Simulation\SimulationEngine;
use App\Simulation\SimulationEngineFactory;
use DateTimeImmutable;

/**
 * SCRUM-89: the seeded UIU weekday sets grid carbon and sunshine, so the carbon and solar
 * rules fire at known times with or without internet. The live cache holds the offline
 * sample (550 g/kWh, 450 W/m2: both MEDIUM) the whole time, to prove the scenario wins.
 */
final class ScenarioLevelsTest extends DatabaseTestCase
{
    private SimulationEngine $engine;

    protected function setUp(): void
    {
        $pdo = $this->pdo();
        $pdo->exec('DELETE FROM external_cache');
        $pdo->exec(
            "INSERT INTO external_cache (source, payload, fetched_at) VALUES
             ('CARBON', '{\"zone\":null,\"carbonIntensity\":550}', NOW()),
             ('WEATHER', '{\"current\":{\"temperature_2m\":24,\"cloud_cover\":20,\"shortwave_radiation\":450}}', NOW())"
        );
        $this->engine = SimulationEngineFactory::create($pdo);
        $this->engine->reset();
    }

    /** Moves the clock from 00:00 to $hour:00 and returns every rule decision made on the way. */
    private function runTo(int $hour): array
    {
        $decisions = [];
        for ($left = $hour * 60; $left > 0; $left -= min($left, 60)) {
            $decisions = [...$decisions, ...$this->engine->step(min($left, 60))['rule_decisions']];
        }
        return $decisions;
    }

    private function dashboard(): array
    {
        $service = new DashboardService(
            new DashboardRepository($this->pdo()),
            new SettingsRepository($this->pdo()),
            SimulationEngineFactory::levels($this->pdo()),
        );
        return $service->build(new DateTimeImmutable())['kpis'];
    }

    public function testLevelsFollowTheScenarioThroughTheDay(): void
    {
        $levels = SimulationEngineFactory::levels($this->pdo());

        $this->runTo(9);
        self::assertSame(['carbon' => 550, 'solar' => 150.0], $levels->now());

        $this->runTo(3); // 09:00 -> 12:00
        self::assertSame(620.0, $levels->now()['solar']);

        $this->runTo(6); // 12:00 -> 18:00
        self::assertSame(['carbon' => 680, 'solar' => 0.0], $levels->now());
    }

    public function testTheDashboardShowsTheScenarioValueAndSaysSo(): void
    {
        $this->runTo(18);
        $kpis = $this->dashboard();

        self::assertSame(680, $kpis['grid_carbon']['g_per_kwh']);
        self::assertSame('HIGH', $kpis['grid_carbon']['level']);
        self::assertSame('scenario', $kpis['grid_carbon']['source']);
        self::assertSame('scenario', $kpis['weather']['solar_source']);
        self::assertSame(24.0, (float) $kpis['weather']['temperature_c'], 'temperature still comes from the live cache');
    }

    public function testWithoutTheHookTheDashboardStillUsesTheLiveCache(): void
    {
        $this->runTo(18);
        $kpis = (new DashboardService(new DashboardRepository($this->pdo()), new SettingsRepository($this->pdo())))
            ->build(new DateTimeImmutable())['kpis'];

        self::assertSame(550, $kpis['grid_carbon']['g_per_kwh']);
        self::assertSame('api', $kpis['grid_carbon']['source']);
    }

    public function testTheEveningPeakTriggersTheHighCarbonRulesOffline(): void
    {
        $decisions = $this->runTo(18);

        // Rule 2 (setpoint) is the high-carbon rule with something to act on in this seed: AC is ON.
        // Until SCRUM-76 adds the setpoint column it reports NOT_SUPPORTED; that still proves the
        // condition fired at 17:00 although the live cache says MEDIUM all day.
        $carbonRule = array_values(array_filter($decisions, static fn (array $d): bool => $d['rule'] === 'Raise AC setpoint at high carbon'));
        self::assertNotEmpty($carbonRule);
        self::assertSame('17:00', $carbonRule[0]['time']);
    }

    public function testResetGoesBackToTheMidnightLevels(): void
    {
        $this->runTo(18);
        $this->engine->reset();

        self::assertSame(['carbon' => 550, 'solar' => 0.0], SimulationEngineFactory::levels($this->pdo())->now());
    }
}
