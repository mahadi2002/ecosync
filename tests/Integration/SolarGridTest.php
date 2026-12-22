<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Energy\EnergyFlow;
use App\Simulation\SimulationEngine;
use App\Simulation\SimulationEngineFactory;

/**
 * CR-003 on the real clock: each place's solar, battery and grid flow per minute, the battery saved
 * for the peak, surplus sold to the grid, and the peak-limit rule holding the EV charger back.
 * The pilot floor (seed): 30 kW of panels, a 15 kWh battery, at most 6 kW from the grid at peak.
 */
final class SolarGridTest extends DatabaseTestCase
{
    private SimulationEngine $engine;

    protected function setUp(): void
    {
        $pdo = $this->pdo();
        $pdo->exec('DELETE FROM external_cache');
        $pdo->exec(
            "INSERT INTO external_cache (source, payload, fetched_at) VALUES
             ('CARBON', '{\"zone\":null,\"carbonIntensity\":550}', NOW()),
             ('WEATHER', '{\"current\":{\"temperature_2m\":24,\"cloud_cover\":20,\"shortwave_radiation\":0}}', NOW())"
        );
        $pdo->exec("UPDATE devices SET override_until = NULL");
        $pdo->exec('UPDATE sites SET solar_kw = 30.00, battery_kwh = 15.00, peak_grid_limit_kw = 6.00, exports_to_grid = 1 WHERE id = 1');
        $this->engine = SimulationEngineFactory::create($pdo, false);
    }

    /** @return list<array<string, mixed>> */
    private function minutes(): array
    {
        return $this->pdo()->query('SELECT * FROM site_energy_minutes WHERE site_id = 1 ORDER BY minute_at')->fetchAll(\PDO::FETCH_ASSOC);
    }

    private function runTo(int $hour): void
    {
        $state = $this->engine->state();
        $from = SimulationEngine::secondOfDay($state['sim_time']) / 60;
        for ($left = (int) ($hour * 60 - $from); $left > 0; $left -= min($left, 60)) {
            $this->engine->step(min($left, 60));
        }
    }

    private function evState(): string
    {
        return (string) $this->pdo()->query("SELECT state FROM devices WHERE name = 'EV-Charger-1'")->fetchColumn();
    }

    public function testEveryMinuteIsRecordedAndEnergyIsConserved(): void
    {
        $this->pdo()->exec("UPDATE devices SET state = 'OFF' WHERE name = 'EV-Charger-1'");
        $this->engine->reset(3); // UIU holiday: little load, strong sun
        $this->runTo(13);

        $rows = $this->minutes();
        self::assertCount(13 * 60 + 1, $rows, 'one row per minute from 00:00 to 13:00');
        $reserve = 15000 * EnergyFlow::RESERVE_SHARE;
        foreach ($rows as $r) {
            $f = array_map('floatval', $r);
            self::assertEqualsWithDelta($f['solar_w'], $f['solar_used_w'] + $f['charge_w'] + $f['export_w'] + $f['curtailed_w'], 0.5, "solar at {$r['minute_at']}");
            self::assertEqualsWithDelta($f['load_w'], $f['solar_used_w'] + $f['discharge_w'] + $f['import_w'], 0.5, "load at {$r['minute_at']}");
            self::assertGreaterThanOrEqual($reserve - 0.5, $f['soc_wh'], 'never below the reserve');
        }
        $night = $rows[60]; // 01:00: no sun, so everything comes from the grid (the battery waits for the peak)
        self::assertSame(0.0, (float) $night['solar_w']);
        self::assertSame((float) $night['load_w'], (float) $night['import_w']);

        $noon = $rows[12 * 60];
        self::assertGreaterThan(0.0, (float) $noon['solar_w']);
        self::assertSame(0.0, (float) $noon['import_w'], 'at noon on a holiday the sun covers the floor');
        self::assertGreaterThan(0.0, (float) $noon['export_w'] + (float) $noon['charge_w'], 'and the surplus is stored or sold');
        self::assertGreaterThan($reserve, (float) $noon['soc_wh'], 'the battery has charged from the surplus');
        self::assertGreaterThan(0.0, array_sum(array_map(static fn (array $r): float => (float) $r['export_w'], $rows)), 'surplus was sold to the grid');
    }

    public function testTheBatteryCoversThePeakAndAResetStartsTheDayAgain(): void
    {
        $this->pdo()->exec("UPDATE devices SET state = 'OFF' WHERE name = 'EV-Charger-1'");
        $this->engine->reset(1); // UIU weekday
        $this->runTo(18);

        $rows = $this->minutes();
        $peak = array_values(array_filter($rows, static fn (array $r): bool => (int) $r['peak'] === 1));
        self::assertSame('17:00:00', substr((string) $peak[0]['minute_at'], 11), 'the peak starts at 17:00 (settings)');
        self::assertGreaterThan(0.0, (float) $peak[0]['discharge_w'], 'the solar stored at midday is spent in the peak');
        $beforePeak = $rows[17 * 60 - 1];
        self::assertSame(0.0, (float) $beforePeak['discharge_w'], 'not before it');

        $this->engine->reset();
        self::assertSame([], $this->minutes(), 'a reset clears the day');
    }

    public function testThePeakLimitKeepsThePausedChargerFromRestartingUntilItFits(): void
    {
        $pdo = $this->pdo();
        $pdo->exec("UPDATE devices SET state = 'ON' WHERE name = 'EV-Charger-1'");
        $pdo->exec('UPDATE sites SET battery_kwh = NULL, peak_grid_limit_kw = 1.00 WHERE id = 1');
        $this->engine->reset(1);
        $this->runTo(17);
        $this->runTo(18);
        self::assertSame('PAUSED', $this->evState(), 'rule 1 paused it at 17:00 (carbon 680)');

        // At 20:00 carbon is back to 560: rule 6 would restart the charger, but its 6.8 kW would take
        // the floor far over the 1 kW peak limit, so the peak rule (priority 2) keeps it paused.
        $this->runTo(21);
        self::assertSame('PAUSED', $this->evState());

        // Without a limit, rule 6 restarts it as before.
        $pdo->exec('UPDATE sites SET peak_grid_limit_kw = NULL WHERE id = 1');
        $pdo->exec("UPDATE devices SET state = 'ON', override_until = NULL WHERE name = 'EV-Charger-1'");
        $this->engine->reset(1);
        $this->runTo(21);
        self::assertSame('ON', $this->evState());
    }

    public function testTheSavingsReplaysSeeNoSurplusAndNoPeak(): void
    {
        $rules = SimulationEngineFactory::rules($this->pdo());
        $energy = (new \ReflectionClass($rules))->getProperty('energy')->getValue($rules);

        self::assertNull($energy, 'the replay rule engine has no energy view, so the 30.99 kWh weekday comparison is unchanged');
    }
}
