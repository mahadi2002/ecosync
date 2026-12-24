<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Repositories\DashboardRepository;
use App\Repositories\SensorRepository;
use App\Repositories\SettingsRepository;
use App\Repositories\SimulationRepository;
use App\Repositories\WeeklyReportRepository;
use App\Services\DashboardService;
use App\Services\SensorService;
use App\Services\SpaceScope;
use App\Services\WeeklyReportService;
use App\Simulation\NoRules;
use App\Simulation\ScenarioLoader;
use App\Simulation\SimulationEngine;
use App\Simulation\SimulationEngineFactory;
use DateTimeImmutable;

/**
 * J3-1: a real meter counts on the real clock, apart from the simulated day. J3-2: in live mode a meter that went
 * silent adds no energy, instead of its last watts for the rest of the day.
 */
final class MeterReadingsTest extends DatabaseTestCase
{
    private DateTimeImmutable $now;

    protected function setUp(): void
    {
        $pdo = $this->pdo();
        foreach (['energy_readings', 'device_energy_hours', 'meter_readings', 'occupancy_log', 'device_state_log', 'alerts', 'sensor_keys'] as $table) {
            $pdo->exec("DELETE FROM $table");
        }
        $pdo->exec("UPDATE devices SET sensor_seen_at = NULL, state = 'ON', override_until = NULL");
        $pdo->exec("UPDATE sim_state SET sim_time = '2026-12-21 00:00:00', running = 0, speed = 1, last_tick_real = NULL");
        $this->now = new DateTimeImmutable('2027-01-05 10:00:00');
    }

    private function id(string $device): int
    {
        return (int) $this->pdo()->query("SELECT id FROM devices WHERE name = '$device'")->fetchColumn();
    }

    private function read(string $device, float $watts, string $at, bool $live): void
    {
        (new SensorRepository($this->pdo(), live: $live))->storeWatts($this->id($device), $watts, substr($at, 0, 16) . ':00', $at);
    }

    /** @return array<string, mixed> */
    private function board(bool $live, ?SpaceScope $scope = null): array
    {
        return (new DashboardService(new DashboardRepository($this->pdo(), $scope), new SettingsRepository($this->pdo()), live: $live))->build($this->now);
    }

    /** @return array<string, mixed> */
    private function device(string $name, bool $live): array
    {
        foreach ($this->board($live)['zones'] as $zone) {
            foreach ($zone['devices'] as $device) {
                if ($device['name'] === $name) {
                    return $device;
                }
            }
        }
        self::fail("no $name");
    }

    /** @return array<string, mixed> */
    private function week(string $week, bool $live): array
    {
        $pdo = $this->pdo();
        return (new WeeklyReportService(new WeeklyReportRepository($pdo), new SettingsRepository($pdo), new SimulationRepository($pdo), \App\Energy\Prices::create($pdo), live: $live))->report($week);
    }

    private function liveTick(string $at): void
    {
        $this->now = new DateTimeImmutable($at);
        (new SimulationEngine(new SimulationRepository($this->pdo()), new ScenarioLoader(dirname(__DIR__, 2) . '/scenarios'), new NoRules(),
            fn (): DateTimeImmutable => $this->now, live: true))->liveTick();
    }

    /** @return list<string> "HH:MM watts" */
    private function minutes(string $device): array
    {
        return $this->pdo()->query("SELECT CONCAT(DATE_FORMAT(sim_time, '%H:%i '), ROUND(watts)) FROM energy_readings WHERE device_id = {$this->id($device)} ORDER BY sim_time, id")
            ->fetchAll(\PDO::FETCH_COLUMN);
    }

    public function testARealMeterShowsItsRealEnergyWhileTheSimulatedDayPlays(): void
    {
        SimulationEngineFactory::create($this->pdo(), false)->step(60);
        $before = [$this->board(false)['kpis']['today_carbon'], $this->week('2026-W52', false)['totals']];
        self::assertGreaterThan(0, $before[0]['kwh']);

        // 1200 W from 09:00, 600 W from 09:05, 0 W from 09:07: 0.1 + 0.02 kWh. The 23:55 reading counts 5 minutes of today.
        foreach ([['2027-01-04 23:55:00', 1200], ['2027-01-05 09:00:10', 1200], ['2027-01-05 09:05:10', 600], ['2027-01-05 09:07:10', 0], ['2027-01-05 09:58:20', 300]] as [$at, $watts]) {
            $this->read('AC-301', $watts, $at, false);
        }
        $ac = $this->device('AC-301', false);
        self::assertSame(['watts' => 300.0, 'last_at' => '2027-01-05 09:58:20', 'silent' => false, 'kwh_today' => 0.23], $ac['meter']);
        self::assertSame(['SENSOR', 'estimated'], [$ac['source'], $ac['energy_basis']], 'the simulated figures are not called measured');
        self::assertNull($this->device('AC-302', false)['meter']);

        self::assertSame($before, [$this->board(false)['kpis']['today_carbon'], $this->week('2026-W52', false)['totals']], 'no simulated total changed');
        self::assertSame(0.0, $this->week('2027-W01', false)['totals']['kwh']);
        self::assertSame(0.0, $this->week('2026-W52', false)['energy_basis']['measured_kwh']);

        // The simulated day played on the same date as the real one, and started again: the meter keeps its energy.
        $this->pdo()->exec("UPDATE sim_state SET sim_time = '2027-01-05 09:30:00'");
        SimulationEngineFactory::create($this->pdo(), false)->reset(1);
        self::assertSame(0.23, $this->device('AC-301', false)['meter']['kwh_today'] ?? null);

        // Silent after ten minutes: what was measured stays, the watts are unknown.
        $this->now = new DateTimeImmutable('2027-01-05 10:30:00');
        self::assertSame(['watts' => null, 'last_at' => '2027-01-05 09:58:20', 'silent' => true, 'kwh_today' => 0.27], $this->device('AC-301', false)['meter']);
        $this->now = new DateTimeImmutable('2027-01-06 10:00:00');
        self::assertSame(0.0, $this->device('AC-301', false)['meter']['kwh_today'] ?? null, 'a new real day');
    }

    public function testInLiveModeASilentMeterAddsNoEnergyAndIsShownAsSilent(): void
    {
        $this->liveTick('2027-01-05 09:00:05');
        for ($minute = 0; $minute <= 5; $minute++) {
            $this->read('AC-301', 1000, sprintf('2027-01-05 09:%02d:30', $minute), true);
            $this->liveTick(sprintf('2027-01-05 09:%02d:05', $minute + 1));
        }
        $this->liveTick('2027-01-05 09:12:05');
        $this->liveTick('2027-01-05 12:00:05'); // it said nothing since 09:05:30
        $ac = array_values(array_filter($this->minutes('AC-301'), static fn (string $m): bool => $m >= '09:00'));
        self::assertSame('09:00 1000', $ac[0]);
        self::assertSame('09:14 1000', $ac[array_key_last($ac)], 'ten minutes after the last reading it is unknown');
        self::assertCount(15, $ac);
        self::assertNotEmpty(preg_grep('/^11:59 /', $this->minutes('AC-302')), 'a device without a meter goes on as before');

        $shown = $this->device('AC-301', true);
        self::assertSame([true, null, 0.25, 0, 'SIMULATED', 'estimated'],
            [$shown['meter']['silent'], $shown['meter']['watts'], $shown['meter']['kwh_today'], $shown['now_watts'], $shown['source'], $shown['energy_basis']]);

        // It reports again: only what it says from then on.
        $this->read('AC-301', 500, '2027-01-05 12:00:40', true);
        $this->liveTick('2027-01-05 12:02:05');
        self::assertSame(['12:00 500', '12:01 500', '12:02 500'], array_slice($this->minutes('AC-301'), -3));
        self::assertSame('SENSOR', $this->device('AC-301', true)['source']);
    }

    public function testTheScenarioDoesNotSpeakForASilentMeter(): void
    {
        $this->liveTick('2027-01-05 08:00:05');
        $this->read('AC-Lab4', 1500, '2027-01-05 08:00:30', true);
        $this->liveTick('2027-01-05 08:35:05'); // the scenario says 1900 W at 08:30
        $minutes = $this->minutes('AC-Lab4');
        self::assertSame('08:09 1500', $minutes[array_key_last($minutes)]);
    }

    public function testRevokingTheLastKeyMakesItADeviceWithoutAMeterAgain(): void
    {
        $service = new SensorService(new SensorRepository($this->pdo()));
        $first = $service->createKey(['device' => 'AC-301'])['id'];
        $second = $service->createKey(['device' => 'AC-301'])['id'];
        $this->read('AC-301', 1000, '2027-01-05 09:55:00', false);
        $service->revokeKey($first, $this->now);
        self::assertNotNull($this->device('AC-301', false)['meter'], 'another key still works');
        $service->revokeKey($second, $this->now);
        self::assertNull($this->device('AC-301', false)['meter']);
    }

    public function testTheKeyListSaysWhatWasMeasuredToday(): void
    {
        $service = new SensorService(new SensorRepository($this->pdo()));
        $service->createKey(['device' => 'AC-301']);
        $service->createKey(['zone' => 'Room 301']);
        self::assertSame([null, null], array_column($service->listKeys(), 'meter'), 'nothing sent yet');
        $now = new DateTimeImmutable('-1 minute');
        $this->read('AC-301', 40, $now->format('Y-m-d H:i:s'), false);
        $meters = array_column($service->listKeys(), 'meter', 'kind');
        self::assertSame([40.0, false], [$meters['device']['watts'], $meters['device']['silent']]);
        self::assertNull($meters['zone']);
    }
}
