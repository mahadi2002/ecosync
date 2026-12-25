<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Repositories\DashboardRepository;
use App\Repositories\SettingsRepository;
use App\Services\DashboardService;
use DateTimeImmutable;

/** SCRUM-111: each dashboard device says whether its energy is measured or estimated, and keeps every older field. */
final class DashboardEnergyBasisTest extends DatabaseTestCase
{
    protected function tearDown(): void
    {
        $this->pdo()->exec('UPDATE devices SET sensor_seen_at = NULL');
        $this->pdo()->exec("UPDATE devices SET watt_source = 'LABEL'");
    }

    /** @return array<string, array<string, mixed>> device name => dashboard device */
    private function devices(DateTimeImmutable $now, bool $live = true): array
    {
        $pdo = $this->pdo();
        $board = (new DashboardService(new DashboardRepository($pdo), new SettingsRepository($pdo), live: $live))->build($now);
        $out = [];
        foreach ($board['zones'] as $zone) {
            foreach ($zone['devices'] as $device) {
                $out[$device['name']] = $device;
            }
        }
        return $out;
    }

    public function testARecentSensorReadingMeansMeasuredAndRatedWattsMeanEstimated(): void
    {
        $pdo = $this->pdo();
        $pdo->exec("UPDATE devices SET sensor_seen_at = '2026-12-21 09:55:00' WHERE name = 'AC-301'");
        $pdo->exec("UPDATE devices SET sensor_seen_at = '2026-12-21 09:40:00' WHERE name = 'AC-302'");
        $pdo->exec("UPDATE devices SET watt_source = 'AMPS_ESTIMATE' WHERE name = 'Lights-301'");

        $devices = $this->devices(new DateTimeImmutable('2026-12-21 10:00:00'));

        self::assertSame('measured', $devices['AC-301']['energy_basis']);
        self::assertSame('SENSOR', $devices['AC-301']['source']);
        self::assertSame('estimated', $devices['AC-302']['energy_basis'], 'sensor silent for 20 minutes');
        self::assertSame('estimated', $devices['Lights-301']['energy_basis']);
        self::assertSame('AMPS_ESTIMATE', $devices['Lights-301']['watt_source']);
        self::assertSame('LABEL', $devices['AC-301']['watt_source']);

        // J3-1: in the simulated day these figures are simulated, also for a device whose sensor reports.
        $devices = $this->devices(new DateTimeImmutable('2026-12-21 10:00:00'), false);
        self::assertSame(['estimated', 'SENSOR'], [$devices['AC-301']['energy_basis'], $devices['AC-301']['source']]);
    }

    public function testAHandSwitchIsShownOnlyWhileItHolds(): void
    {
        $pdo = $this->pdo();
        $pdo->exec("UPDATE sim_state SET sim_time = '2026-12-21 12:05:00' WHERE id = 1");
        $pdo->exec("UPDATE devices SET override_until = '2026-12-21 13:05:00' WHERE name = 'AC-301'");
        $pdo->exec("UPDATE devices SET override_until = '2026-12-21 12:05:00' WHERE name = 'AC-302'");

        $devices = $this->devices(new DateTimeImmutable('2026-12-21 10:00:00'));

        self::assertSame('2026-12-21 13:05:00', $devices['AC-301']['override_until']);
        self::assertNull($devices['AC-302']['override_until'], 'it ended this minute');
    }

    public function testTheOlderFieldsAreAllStillThere(): void
    {
        $device = $this->devices(new DateTimeImmutable('2026-12-21 10:00:00'))['AC-301'];
        foreach (['id', 'zone_id', 'name', 'category', 'rated_watt', 'priority', 'safety_critical', 'state',
            'override_until', 'active_hours', 'energy_kwh', 'source'] as $field) {
            self::assertArrayHasKey($field, $device);
        }
    }
}
