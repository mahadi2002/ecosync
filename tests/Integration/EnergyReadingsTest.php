<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Repositories\DashboardRepository;
use App\Repositories\SettingsRepository;
use App\Repositories\SimulationRepository;
use App\Services\DashboardService;
use App\Simulation\NoRules;
use App\Simulation\ScenarioLoader;
use App\Simulation\SimulationEngine;
use DateTimeImmutable;

/**
 * SCRUM-37: every tick writes one reading per ON device per simulated minute, and the
 * dashboard's "Today's carbon" card sums the simulated day's readings.
 * Rule: a reading stamped HH:MM:00 stands for that minute, so kWh = SUM(watts) / 60000.
 */
final class EnergyReadingsTest extends DatabaseTestCase
{
    private DateTimeImmutable $now;
    /** @var array<string, string> */
    private array $states = [];

    protected function setUp(): void
    {
        $this->now = new DateTimeImmutable('2026-12-17 10:00:00.000');
        $this->pdo()->exec('DELETE FROM energy_readings');
        $this->pdo()->exec('UPDATE sim_state SET scenario_id = NULL'); // no scenario rows: readings come from the tick alone
        $this->engine()->reset();
        // two devices ON, every other device OFF
        $this->pdo()->exec("UPDATE devices SET state = 'OFF'");
        $this->pdo()->exec("UPDATE devices SET state = 'ON' WHERE name IN ('Server Rack', 'Network Switch')");
    }

    protected function tearDown(): void
    {
        $this->pdo()->exec("UPDATE devices SET state = 'ON'");
    }

    private function engine(): SimulationEngine
    {
        return new SimulationEngine(
            new SimulationRepository($this->pdo()),
            new ScenarioLoader(dirname(__DIR__, 2) . '/scenarios'),
            new NoRules(),
            fn (): DateTimeImmutable => $this->now,
        );
    }

    private function value(string $sql): string
    {
        return (string) $this->pdo()->query($sql)->fetchColumn();
    }

    private function rated(): int
    {
        return (int) $this->value("SELECT SUM(rated_watt) FROM devices WHERE state = 'ON'");
    }

    private function dashboard(): array
    {
        return (new DashboardService(new DashboardRepository($this->pdo()), new SettingsRepository($this->pdo())))
            ->build($this->now)['kpis']['today_carbon'];
    }

    public function testATickWritesOneReadingPerOnDevicePerMinute(): void
    {
        $engine = $this->engine();
        $engine->setSpeed(60);
        $engine->play();
        $this->now = $this->now->modify('+2 seconds 500 milliseconds'); // 150 simulated seconds: minutes 00:00, 00:01, 00:02
        $engine->tick();

        self::assertSame('6', $this->value('SELECT COUNT(*) FROM energy_readings')); // 2 ON devices x 3 minutes
        self::assertSame('3', $this->value('SELECT COUNT(DISTINCT sim_time) FROM energy_readings'));
        self::assertSame('0', $this->value(
            "SELECT COUNT(*) FROM energy_readings r JOIN devices d ON d.id = r.device_id WHERE d.state <> 'ON'"
        ));
    }

    public function testOffDevicesWriteNothing(): void
    {
        $this->pdo()->exec("UPDATE devices SET state = 'OFF'");
        $this->engine()->step(10);

        self::assertSame('0', $this->value('SELECT COUNT(*) FROM energy_readings'));
        self::assertSame(0.0, $this->dashboard()['kwh']);
    }

    public function testTodaysKwhAndCarbonMatchAHandCalculation(): void
    {
        $this->engine()->step(59); // minutes 00:00 to 00:59 = exactly one hour of readings
        $watts = $this->rated();
        $factor = (float) $this->value("SELECT setting_value FROM settings WHERE setting_key = 'carbon_factor_kg_per_kwh'");

        $card = $this->dashboard();

        self::assertSame(round($watts / 1000, 3), $card['kwh']); // watts x 60 min / 60000
        self::assertSame(round(round($watts / 1000, 3) * $factor, 2), $card['kg']);
    }

    public function testEachStepAddsItsMinutesWithoutGapsOrDuplicates(): void
    {
        $engine = $this->engine();
        $engine->step(10); // 00:10:00 -> minutes 0..10
        $engine->step(5);  // 00:15:00 -> minutes 11..15

        self::assertSame('16', $this->value('SELECT COUNT(DISTINCT sim_time) FROM energy_readings'));
        self::assertSame('32', $this->value('SELECT COUNT(*) FROM energy_readings'));
    }

    public function testAScenarioReadingIsTheWattsAndIsNotDoubled(): void
    {
        $this->pdo()->exec('UPDATE sim_state SET scenario_id = (SELECT id FROM scenarios ORDER BY id LIMIT 1)');
        $this->engine()->step(1); // 00:00 and 00:01; the scenario sets Server Rack to 1150 W at 00:00

        self::assertSame('1', $this->value(
            "SELECT COUNT(*) FROM energy_readings r JOIN devices d ON d.id = r.device_id WHERE d.name = 'Server Rack' AND r.sim_time = '2026-12-21 00:00:00'"
        ));
        self::assertSame('2300.00', $this->value(
            "SELECT SUM(r.watts) FROM energy_readings r JOIN devices d ON d.id = r.device_id WHERE d.name = 'Server Rack'"
        ));
    }

    public function testAnEarlierDaysReadingsAreNotCounted(): void
    {
        $this->pdo()->exec(
            "INSERT INTO energy_readings (device_id, watts, sim_time) SELECT id, 5000, '2026-12-20 23:59:00' FROM devices LIMIT 1"
        );
        $this->engine()->step(59);

        self::assertSame(round($this->rated() / 1000, 3), $this->dashboard()['kwh']);
    }

    public function testResetClearsTheDaysReadingsButKeepsEarlierDays(): void
    {
        $this->pdo()->exec(
            "INSERT INTO energy_readings (device_id, watts, sim_time) SELECT id, 5000, '2026-12-20 23:59:00' FROM devices LIMIT 1"
        );
        $engine = $this->engine();
        $engine->step(30);
        self::assertGreaterThan(0.0, $this->dashboard()['kwh']);

        $engine->reset();

        self::assertSame(0.0, $this->dashboard()['kwh']);
        self::assertSame('1', $this->value('SELECT COUNT(*) FROM energy_readings')); // yesterday's survives
        $engine->step(59); // replaying the same day gives the same total, not double
        self::assertSame(round($this->rated() / 1000, 3), $this->dashboard()['kwh']);
    }

    public function testTodayCardIgnoresLifetimeDeviceEnergy(): void
    {
        $this->pdo()->exec('UPDATE devices SET energy_kwh = 999');

        self::assertSame(0.0, $this->dashboard()['kwh']); // no readings yet today
    }

    public function testMoreThanOneChunkOfRowsIsWritten(): void
    {
        $this->pdo()->exec("UPDATE devices SET state = 'ON'");
        $devices = (int) $this->value('SELECT COUNT(*) FROM devices');
        $minutes = (int) ceil(1200 / $devices); // well over 2 chunks of 500 rows
        $this->engine()->step($minutes - 1);    // minutes 0..$minutes-1

        self::assertGreaterThan(1000, $devices * $minutes);
        self::assertSame((string) ($devices * $minutes), $this->value('SELECT COUNT(*) FROM energy_readings'));
        self::assertSame((string) $minutes, $this->value('SELECT COUNT(DISTINCT sim_time) FROM energy_readings'));
    }

    public function testRowsAreWrittenOutsideATransactionToo(): void
    {
        $written = (new SimulationRepository($this->pdo()))->logMinuteReadings('2026-12-21', 0, 599);

        self::assertSame(1200, $written); // 2 ON devices x 600 minutes: 3 chunks, own transaction
        self::assertSame('1200', $this->value('SELECT COUNT(*) FROM energy_readings'));
        self::assertFalse($this->pdo()->inTransaction());
    }
}
