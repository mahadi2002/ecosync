<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Exceptions\ConflictException;
use App\Repositories\ClockRepository;
use App\Repositories\DashboardRepository;
use App\Repositories\DeviceStateRepository;
use App\Repositories\OccupancyRepository;
use App\Repositories\ScheduleRepository;
use App\Repositories\SensorRepository;
use App\Repositories\SettingsRepository;
use App\Services\DashboardService;
use App\Services\ReadingsCleanup;
use App\Services\SpaceScope;
use App\Simulation\PlaceClock;
use App\Simulation\SimulationEngine;
use App\Simulation\SimulationEngineFactory;
use DateTimeImmutable;
use PDO;

/** CR-007 (audit J3-3): UIU plays its simulated day, every other place follows the real time, and neither touches the other. */
final class TwoClocksTest extends DatabaseTestCase
{
    /** Everything a clock writes: table => the site of a row. */
    private const TABLES = [
        'energy_readings' => 'device', 'device_energy_hours' => 'device', 'device_state_log' => 'device', 'device_schedules' => 'device',
        'occupancy_log' => 'zone', 'climate_readings' => 'zone', 'site_energy_minutes' => 'site', 'devices' => 'zone', 'alerts' => 'device',
    ];

    private DateTimeImmutable $now;
    private int $home;
    private int $room;
    private int $lamp;
    private int $ac;

    protected function setUp(): void
    {
        self::setUpBeforeClass(); // every test from the fresh seed: they change nearly every table
        $pdo = $this->pdo();
        $pdo->exec("INSERT INTO sites (name, type, solar_kw) VALUES ('Lake home', 'HOME', 2)");
        $this->home = (int) $pdo->lastInsertId();
        $pdo->exec("INSERT INTO zones (site_id, name, floor, type, qr_token) VALUES ($this->home, 'Bedroom', '1', 'OFFICE', REPEAT('h', 32))");
        $this->room = (int) $pdo->lastInsertId();
        $this->lamp = $this->device('Lamp', 'LIGHTING', 100);
        $this->ac = $this->device('Home AC', 'HVAC', 1500);
        $this->now = new DateTimeImmutable('2027-01-05 10:00:20');
    }

    private function device(string $name, string $category, int $watt): int
    {
        $this->pdo()->prepare("INSERT INTO devices (zone_id, name, category, rated_watt, state) VALUES (?, ?, ?, ?, 'ON')")
            ->execute([$this->room, $name, $category, $watt]);
        return (int) $this->pdo()->lastInsertId();
    }

    private function uiu(): SimulationEngine
    {
        return SimulationEngineFactory::create($this->pdo(), false, PlaceClock::uiu(false), fn (): DateTimeImmutable => $this->now);
    }

    private function real(): SimulationEngine
    {
        return SimulationEngineFactory::create($this->pdo(), false, PlaceClock::real(), fn (): DateTimeImmutable => $this->now);
    }

    /** The real clock ticks each minute, as cron does. */
    private function minutes(int $n): void
    {
        for ($i = 0; $i < $n; $i++) {
            $this->now = $this->now->modify('+1 minute');
            $this->real()->tick();
        }
    }

    private function value(string $sql): mixed
    {
        return $this->pdo()->query($sql)->fetchColumn();
    }

    /** @return array<string, list<array<string, mixed>>> every row the clocks write, of UIU ("=") or of the other places ("<>") */
    private function rows(string $is): array
    {
        $out = [];
        foreach (self::TABLES as $table => $of) {
            $site = match ($of) {
                'device' => '(SELECT z.site_id FROM devices d JOIN zones z ON z.id = d.zone_id WHERE d.id = t.device_id)',
                'zone' => '(SELECT z.site_id FROM zones z WHERE z.id = t.zone_id)',
                default => 't.site_id',
            };
            $rows = $this->pdo()->query("SELECT t.* FROM $table t WHERE $site $is 1 ORDER BY 1, 2, 3")->fetchAll();
            $out[$table] = array_map(static fn (array $r): array => array_diff_key($r, ['updated_at' => 1]), $rows);
        }
        return $out;
    }

    /** A home with something in every table, all on the real clock. */
    private function liveInTheHome(): void
    {
        $pdo = $this->pdo();
        $this->real()->tick();
        $this->minutes(3);
        (new DeviceStateRepository($pdo))->changeState($this->ac, 'ON', 'OFF', 'MANUAL', 1, 60, false);
        (new OccupancyRepository($pdo))->checkIn($this->room, true, '2000-01-01 00:00:00', 'phone');
        (new ScheduleRepository($pdo))->save($this->lamp, ['MON', 'TUE'], '08:00', '20:00', true, 1);
        $pdo->exec("INSERT INTO climate_readings (zone_id, metric, value, source, sim_time) VALUES ($this->room, 'TEMPERATURE', 26, 'SCENARIO', '2027-01-05 10:02:00')");
        $pdo->exec("INSERT INTO alerts (device_id, type, severity, message, sim_time, action_status) VALUES
            ($this->lamp, 'AFTER_HOURS', 'INFO', 'Lamp is ON', '2027-01-05 10:02:00', 'PENDING'), ($this->lamp, 'LONG_RUNTIME', 'WARNING', 'x', '2027-01-05 10:02:00', NULL)");
        $pdo->exec("INSERT INTO alerts (device_id, type, severity, message, sim_time, action_status, keep_until) VALUES
            ($this->ac, 'AFTER_HOURS', 'INFO', 'AC is ON', '2027-01-05 10:02:00', 'KEPT_ON', '2027-01-05 21:00:00')");
    }

    /** @return array<string, array{string}> UIU's day on another date, and on the very same date as the real one */
    public static function buildingDays(): array
    {
        return ['another date' => ['2026-12-21'], 'the same date' => ['2027-01-05']];
    }

    /** @dataProvider buildingDays */
    public function testPlayStepAndResetOfUiuLeaveAnotherPlaceUnchanged(string $day): void
    {
        $this->pdo()->exec("UPDATE sim_state SET sim_time = '$day 00:00:00' WHERE id = 1");
        $this->liveInTheHome();
        $before = $this->rows('<>');
        foreach (self::TABLES as $table => $of) {
            self::assertNotSame([], $before[$table], "$table has rows of the home");
        }
        $realTime = $this->value('SELECT sim_time FROM sim_state WHERE id = 2');

        $this->uiu()->play();
        $this->uiu()->setSpeed(60);
        $this->now = $this->now->modify('+5 seconds');
        self::assertSame("$day 00:05:00", $this->uiu()->tick()['sim_time']);
        $this->uiu()->pause();
        foreach ([240, 240, 240, 240, 240, 120] as $minutes) {
            $this->uiu()->step($minutes); // well into the evening: rules, after-hours questions, long runtimes
        }
        self::assertSame($before, $this->rows('<>'), 'after a whole day');
        self::assertGreaterThan(0, (int) $this->value("SELECT COUNT(*) FROM alerts a JOIN devices d ON d.id = a.device_id JOIN zones z ON z.id = d.zone_id WHERE z.site_id = 1"));

        $this->uiu()->reset();
        self::assertSame($before, $this->rows('<>'), 'after Reset');
        self::assertSame($realTime, $this->value('SELECT sim_time FROM sim_state WHERE id = 2'));
        self::assertSame(0, (int) $this->value('SELECT COUNT(*) FROM energy_readings r JOIN devices d ON d.id = r.device_id JOIN zones z ON z.id = d.zone_id WHERE z.site_id = 1'));
    }

    /** @dataProvider buildingDays */
    public function testTheRealClockNeverTouchesUiu(string $day): void
    {
        $pdo = $this->pdo();
        $pdo->exec("UPDATE sim_state SET sim_time = '$day 00:00:00' WHERE id = 1");
        foreach ([240, 240, 60] as $minutes) {
            $this->uiu()->step($minutes);
        }
        $pdo->exec("UPDATE devices SET override_until = '2099-01-01 00:00:00' WHERE id = 1");
        $before = $this->rows('=');
        $clock = $pdo->query('SELECT * FROM sim_state WHERE id = 1')->fetch();
        $this->real()->tick();
        $this->minutes(20);
        self::assertSame($before, $this->rows('='));
        self::assertSame($clock, $pdo->query('SELECT * FROM sim_state WHERE id = 1')->fetch());
    }

    public function testTheRealClockCountsTheHomesEnergyMinuteByMinute(): void
    {
        $this->real()->tick(); // starts now: nothing is made up for the morning
        self::assertSame('2027-01-05 10:00:00', $this->value('SELECT sim_time FROM sim_state WHERE id = 2'));
        self::assertSame(1, (int) $this->value("SELECT COUNT(*) FROM energy_readings WHERE device_id = $this->lamp"));
        $this->minutes(9);
        self::assertSame(10, (int) $this->value("SELECT COUNT(*) FROM energy_readings WHERE device_id = $this->lamp"));
        self::assertEqualsWithDelta(10 * 1600, (float) $this->value("SELECT SUM(watt_minutes) FROM device_energy_hours WHERE hour_start = '2027-01-05 10:00:00'"), 0.01);
        self::assertSame(10, (int) $this->value("SELECT COUNT(*) FROM site_energy_minutes WHERE site_id = $this->home"));
        $again = $this->real()->tick();
        self::assertFalse($again['moved'], 'once per minute, whoever asks');
        self::assertSame(['real', [], null], [$again['mode'], $again['occupancy'], $again['scenario']]);
    }

    public function testCorrectedWattsCountFromTheNextMinuteOn(): void
    {
        $this->real()->tick();
        $this->minutes(2);
        $this->pdo()->exec("UPDATE devices SET rated_watt = 1500 WHERE id = $this->lamp");
        $this->minutes(2);
        self::assertSame([100, 100, 100, 1500, 1500], array_map(intval(...), $this->pdo()->query("SELECT watts FROM energy_readings WHERE device_id = $this->lamp ORDER BY sim_time")->fetchAll(PDO::FETCH_COLUMN)));
    }

    public function testAfterADowntimeTheRealClockGoesOnFromNow(): void
    {
        $this->real()->tick();
        $this->now = $this->now->modify('+10 minutes');
        $this->real()->tick();
        self::assertSame(11, (int) $this->value("SELECT COUNT(*) FROM energy_readings WHERE device_id = $this->lamp"), 'a short stop is caught up');
        $this->now = $this->now->modify('+5 hours');
        self::assertSame('2027-01-05 15:10:00', $this->real()->tick()['sim_time']);
        self::assertSame(12, (int) $this->value("SELECT COUNT(*) FROM energy_readings WHERE device_id = $this->lamp"), 'a long one is not made up');
        $this->now = new DateTimeImmutable('2027-01-08 00:00:10');
        $this->real()->tick();
        $this->minutes(2);
        self::assertSame(3, (int) $this->value("SELECT COUNT(*) FROM energy_readings WHERE device_id = $this->lamp AND sim_time >= '2027-01-08'"));
    }

    public function testNobodyPlaysPausesOrResetsTheRealClock(): void
    {
        $this->real()->tick();
        foreach (['play', 'pause', 'step', 'reset'] as $action) {
            try {
                $this->real()->$action();
                self::fail("$action was allowed");
            } catch (ConflictException $e) {
                self::assertStringContainsString('real time', $e->getMessage());
            }
        }
    }

    public function testTheFirstTickHandsTheOtherPlacesOverFromTheSimulatedDay(): void
    {
        $pdo = $this->pdo();
        // What the shared clock left behind: an override and a schedule at simulated times, a waiting question that
        // would switch the lamp off, an old check-in, a switch and a reading at times that have not come yet.
        $pdo->exec("UPDATE devices SET override_until = '2027-01-05 23:00:00' WHERE id IN ($this->lamp, 1)");
        $pdo->exec("UPDATE devices SET auto_off_after_hours = 1 WHERE id = $this->lamp");
        $pdo->exec("INSERT INTO device_schedules (device_id, days, on_at, off_at, handled_until) VALUES ($this->ac, 'MON,TUE,WED,THU,FRI,SAT,SUN', '06:00', '09:00', NULL)");
        $pdo->exec("INSERT INTO alerts (device_id, type, severity, message, sim_time, action_status, deadline) VALUES ($this->lamp, 'AFTER_HOURS', 'INFO', 'x', '2026-12-21 20:00:00', 'PENDING', '2026-12-21 20:15:00')");
        $pdo->exec("INSERT INTO occupancy_log (zone_id, occupied, source, sim_time, visitor, created_at) VALUES ($this->room, 1, 'QR', '2026-12-21 09:00:00', 'phone', NOW() - INTERVAL 2 DAY)");
        $pdo->exec("INSERT INTO device_state_log (device_id, from_state, to_state, source, sim_time) VALUES ($this->lamp, 'OFF', 'ON', 'MANUAL', '2027-01-05 18:00:00'), ($this->ac, 'OFF', 'ON', 'MANUAL', '2026-12-21 08:00:00')");
        $pdo->exec("INSERT INTO energy_readings (device_id, watts, sim_time) VALUES ($this->lamp, 77, '2027-01-05 12:00:00'), (1, 88, '2027-01-05 12:00:00')");

        $this->real()->tick();
        $this->minutes(2);

        self::assertSame(['ON', 'ON'], $pdo->query("SELECT state FROM devices WHERE id IN ($this->lamp, $this->ac) ORDER BY id")->fetchAll(PDO::FETCH_COLUMN), 'nothing is switched by old business');
        self::assertNull($this->value("SELECT override_until FROM devices WHERE id = $this->lamp"));
        self::assertSame('2027-01-05 23:00:00', $this->value('SELECT override_until FROM devices WHERE id = 1'), "UIU's stays");
        self::assertSame('RESOLVED', $this->value("SELECT action_status FROM alerts WHERE device_id = $this->lamp"));
        self::assertSame(1, (int) $this->value("SELECT COUNT(*) FROM alerts WHERE device_id IN ($this->lamp, $this->ac)"), 'no alert about 21 December');
        self::assertFalse((new OccupancyRepository($pdo))->occupiedAt($this->room, '2027-01-05 10:02:00'));
        self::assertSame([0, 1], [(int) $this->value('SELECT COUNT(*) FROM energy_readings WHERE watts = 77'), (int) $this->value('SELECT COUNT(*) FROM energy_readings WHERE watts = 88')]);
        self::assertNull($this->value("SELECT sim_time FROM device_state_log WHERE device_id = $this->lamp"));
        self::assertSame('2027-01-05 10:00:20', $this->value('SELECT started_at FROM sim_state WHERE id = 2'));

        $pdo->exec("UPDATE devices SET override_until = '2027-01-05 11:00:00' WHERE id = $this->lamp");
        $this->minutes(1);
        self::assertSame('2027-01-05 11:00:00', $this->value("SELECT override_until FROM devices WHERE id = $this->lamp"), 'only the first time');
    }

    public function testHandSwitchesCheckInsAndSchedulesUseTheTimeOfTheirPlace(): void
    {
        $pdo = $this->pdo();
        $pdo->exec("UPDATE sim_state SET sim_time = '2026-12-21 09:00:00' WHERE id = 1");
        $this->real()->tick();
        $states = new DeviceStateRepository($pdo);
        $states->changeState($this->lamp, 'ON', 'OFF', 'MANUAL', 1, 60, false);
        $uiu = (int) $this->value("SELECT id FROM devices WHERE name = 'Lights-301'");
        $states->changeState($uiu, 'ON', 'OFF', 'MANUAL', 1, 60, false);
        self::assertSame('2027-01-05 11:00:00', $this->value("SELECT override_until FROM devices WHERE id = $this->lamp"));
        self::assertSame('2026-12-21 10:00:00', $this->value("SELECT override_until FROM devices WHERE id = $uiu"));
        self::assertSame('2027-01-05 10:00:00', $this->value("SELECT sim_time FROM device_state_log WHERE device_id = $this->lamp"));
        self::assertTrue($states->endOverride($this->lamp, 1));

        $occupancy = new OccupancyRepository($pdo);
        self::assertSame('2027-01-05 10:00:00', $occupancy->checkIn($this->room, true, '2000-01-01 00:00:00'));
        self::assertSame('2026-12-21 09:00:00', $occupancy->checkIn(1, true, '2000-01-01 00:00:00'));
        (new ScheduleRepository($pdo))->save($this->lamp, ['MON'], '08:00', '09:00', true, 1);
        self::assertSame('2027-01-05 10:00:00', $this->value('SELECT handled_until FROM device_schedules'));
    }

    public function testASchedulesComfortAndTheRulesOfTheHomeRunOnTheRealClock(): void
    {
        $pdo = $this->pdo();
        $fan = $this->device('Fan', 'FAN', 60);
        $pdo->exec("UPDATE devices SET state = 'OFF' WHERE id = $fan");
        $this->real()->tick();
        $pdo->exec("INSERT INTO device_schedules (device_id, days, on_at, off_at, handled_until) VALUES ($this->ac, 'TUE', '08:00', '10:02', '2027-01-05 10:00:00')");
        (new OccupancyRepository($pdo))->checkIn($this->room, true, '2000-01-01 00:00:00');
        $pdo->exec("INSERT INTO climate_readings (zone_id, metric, value, source, sim_time) VALUES ($this->room, 'TEMPERATURE', 31, 'SENSOR', '2027-01-05 10:00:00')");
        $this->minutes(3);
        self::assertSame('SCHEDULE', $this->value("SELECT source FROM device_state_log WHERE device_id = $this->ac AND to_state = 'OFF' ORDER BY id LIMIT 1"));
        self::assertSame('COMFORT', $this->value("SELECT source FROM device_state_log WHERE device_id = $fan"));

        (new OccupancyRepository($pdo))->checkIn($this->room, false, '2000-01-01 00:00:00');
        $this->minutes(40);
        self::assertSame('ON', $this->value("SELECT state FROM devices WHERE id = $this->lamp"), 'the owner has not switched the rules on');
        $pdo->exec("UPDATE sites SET auto_rules = 1 WHERE id = $this->home");
        $pdo->exec("INSERT INTO rules (site_id, name_scope, name, condition_key, action_key, priority, grace_minutes, enabled) SELECT $this->home, $this->home, name, condition_key, action_key, priority, grace_minutes, 1 FROM suggested_rules");
        $this->minutes(1);
        self::assertSame('OFF', $this->value("SELECT state FROM devices WHERE id = $this->lamp"));
    }

    public function testARoomNobodyReportsOnIsNotCalledEmpty(): void
    {
        $this->real()->tick();
        $this->pdo()->exec("UPDATE sim_state SET started_at = '2027-01-05 07:00:00' WHERE id = 2");
        $this->minutes(1);
        self::assertSame(0, (int) $this->value("SELECT COUNT(*) FROM alerts WHERE type = 'EMPTY_ZONE'"));
        $this->pdo()->exec("INSERT INTO occupancy_log (zone_id, occupied, source, sim_time) VALUES ($this->room, 0, 'SENSOR', '2027-01-05 08:00:00')");
        $this->minutes(1);
        self::assertSame(2, (int) $this->value("SELECT COUNT(*) FROM alerts WHERE type = 'EMPTY_ZONE'"));
    }

    public function testAMeterCountsInAHomeAndNotInUiusSimulatedDay(): void
    {
        $pdo = $this->pdo();
        $this->real()->tick();
        $sensors = new SensorRepository($pdo, null, false);
        $sensors->storeWatts($this->lamp, 42.0, '2027-01-05 10:01:00', '2027-01-05 10:01:05');
        $sensors->storeWatts(1, 42.0, '2027-01-05 10:01:00', '2027-01-05 10:01:05');
        $this->minutes(2);
        self::assertSame(['42.0', '42.0'], array_map(static fn ($w): string => number_format((float) $w, 1), $pdo->query("SELECT watts FROM energy_readings WHERE device_id = $this->lamp AND sim_time > '2027-01-05 10:00:00' ORDER BY sim_time")->fetchAll(PDO::FETCH_COLUMN)));
        self::assertSame(0, (int) $this->value('SELECT COUNT(*) FROM energy_readings WHERE device_id = 1'));
        // Ten silent minutes: no energy is made up, and the owner hears about it once.
        $this->minutes(15);
        self::assertSame(1, (int) $this->value("SELECT COUNT(*) FROM alerts WHERE type = 'SENSOR_SILENT' AND device_id = $this->lamp"));
        self::assertSame(0, (int) $this->value("SELECT COUNT(*) FROM alerts WHERE type = 'SENSOR_SILENT' AND device_id = 1"));
        self::assertSame(0, (int) $this->value("SELECT COUNT(*) FROM energy_readings WHERE device_id = $this->lamp AND sim_time >= '2027-01-05 10:12:00'"));
    }

    public function testTheDashboardNeverAddsTheTwoDaysTogether(): void
    {
        $pdo = $this->pdo();
        $this->uiu()->step(60);
        $this->real()->tick();
        $this->minutes(5);
        $build = fn (array $sites): array => (new DashboardService(new DashboardRepository($pdo, SpaceScope::sites($sites)), new SettingsRepository($pdo)))->build($this->now);

        $home = $build([$this->home]);
        self::assertSame(0.16, $home['kpis']['today_carbon']['kwh'], '1600 W for six minutes');
        self::assertArrayNotHasKey('real_time', $home['kpis']['today_carbon']);
        $uiu = $build([1]);
        self::assertGreaterThan(1.0, $uiu['kpis']['today_carbon']['kwh']);
        $both = $build([1, $this->home])['kpis']['today_carbon'];
        self::assertSame($uiu['kpis']['today_carbon']['kwh'], $both['kwh']);
        self::assertSame(['day' => '2027-01-05', 'kwh' => 0.16, 'kg' => $home['kpis']['today_carbon']['kg']], $both['real_time']);

        $clocks = new ClockRepository($pdo);
        self::assertSame([1, 2, 2], array_map(static fn (array $s): int => $clocks->forScope(SpaceScope::sites($s))->id, [[1, $this->home], [$this->home], []]));
    }

    public function testOldMinutesOfTheHomeGoAndUiusSimulatedDayStays(): void
    {
        $pdo = $this->pdo();
        $pdo->exec("INSERT INTO energy_readings (device_id, watts, sim_time) VALUES ($this->lamp, 60, '2026-12-21 09:10:00'), (1, 60, '2026-12-21 09:10:00'), ($this->lamp, 60, '2026-12-30 09:10:00')");
        $pdo->exec("UPDATE devices SET sensor_seen_at = NOW() WHERE id = $this->lamp"); // a meter's minutes stay the whole week
        self::assertSame(1, (new ReadingsCleanup($pdo))->afterTick($this->now, false, '8'));
        self::assertSame(1, (int) $this->value('SELECT COUNT(*) FROM energy_readings WHERE device_id = 1'));
        self::assertSame('2026-12-30 09:10:00', $this->value("SELECT sim_time FROM energy_readings WHERE device_id = $this->lamp"));
        self::assertSame(1, (int) $this->value("SELECT COUNT(*) FROM device_energy_hours WHERE device_id = $this->lamp AND hour_start = '2026-12-21 09:00:00'"), 'their hours stay');
    }

    /** The host's disk is small: estimates stay for two days, a meter's minutes for the week the alerts compare with. */
    public function testEstimatedMinutesGoAfterYesterdayAndTheirHoursStay(): void
    {
        $pdo = $this->pdo();
        $ids = $pdo->query('SELECT d.id FROM devices d JOIN zones z ON z.id = d.zone_id WHERE z.site_id <> (SELECT MIN(id) FROM sites) ORDER BY d.id LIMIT 2')->fetchAll(\PDO::FETCH_COLUMN);
        self::assertCount(2, $ids);
        [$estimate, $meter] = $ids;
        $pdo->exec("DELETE FROM energy_readings WHERE device_id IN ($estimate, $meter)");
        $pdo->exec("UPDATE devices SET sensor_seen_at = NULL WHERE id = $estimate");
        $pdo->exec("UPDATE devices SET sensor_seen_at = NOW() WHERE id = $meter");
        $at = fn (int $days): string => $this->now->modify("-$days days")->format('Y-m-d 10:00:00');
        foreach ([0, 1, 2, 3] as $days) {
            foreach ($ids as $id) {
                $pdo->exec("INSERT INTO energy_readings (device_id, watts, sim_time) VALUES ($id, 60, '{$at($days)}')");
            }
        }
        $uiu = (int) $pdo->query('SELECT COUNT(*) FROM energy_readings')->fetchColumn() - 8;
        (new ReadingsCleanup($pdo))->run($this->now, false, '36500');
        self::assertSame($uiu + 8, (int) $pdo->query('SELECT COUNT(*) FROM energy_readings')->fetchColumn(), 'a longer time that was asked for is kept');
        (new ReadingsCleanup($pdo))->run($this->now, false, '8');
        $left = fn (int $id): array => $pdo->query("SELECT sim_time FROM energy_readings WHERE device_id = $id ORDER BY sim_time DESC")->fetchAll(\PDO::FETCH_COLUMN);
        self::assertSame([$at(0), $at(1)], $left((int) $estimate));
        self::assertCount(4, $left((int) $meter));
        self::assertSame(120.0, (float) $pdo->query("SELECT SUM(watt_minutes) FROM device_energy_hours WHERE device_id = $estimate AND hour_start IN ('{$at(2)}', '{$at(3)}')")->fetchColumn());
        self::assertSame($uiu + 6, (int) $pdo->query('SELECT COUNT(*) FROM energy_readings')->fetchColumn(), "UIU's day stays");
    }

    public function testOneClockFailingOrMissingDoesNotStopTheOther(): void
    {
        $this->pdo()->exec('DELETE FROM sim_state WHERE id = 2');
        try {
            $this->real()->tick();
            self::fail('no row 2');
        } catch (ConflictException) {
        }
        self::assertSame('2026-12-21 00:15:00', $this->uiu()->step(15)['sim_time']);
        (new DeviceStateRepository($this->pdo()))->changeState($this->lamp, 'ON', 'OFF', 'MANUAL', 1, 60, false);
        self::assertNotNull($this->value("SELECT override_until FROM devices WHERE id = $this->lamp"), 'the real time stands in');
    }
}
