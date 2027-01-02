<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Models\User;
use App\Repositories\UserRepository;
use App\Services\EnergyFlowService;

/** The Energy flow card: it says whether the clock runs and where its solar figure comes from, and while the clock is paused a switched device shows at once. */
final class EnergyFlowPausedTest extends DatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $pdo = $this->pdo();
        $pdo->exec("UPDATE sim_state SET sim_time = '2026-12-21 12:00:30', running = 0 WHERE id = 1");
        $pdo->exec('UPDATE sites SET solar_kw = 5, battery_kwh = 0, exports_to_grid = 1 WHERE id = 1');
        $pdo->exec("DELETE FROM energy_readings WHERE sim_time BETWEEN '2026-12-21 00:00:00' AND '2026-12-21 23:59:59'");
        $pdo->exec("DELETE FROM site_energy_minutes WHERE minute_at BETWEEN '2026-12-21 00:00:00' AND '2026-12-21 23:59:59'");
        $pdo->exec("UPDATE devices SET state = 'OFF'");
        $pdo->exec("INSERT INTO site_energy_minutes (site_id, minute_at, solar_w, load_w, solar_used_w, charge_w, discharge_w, export_w, curtailed_w, import_w, soc_wh, peak)
                    VALUES (1, '2026-12-21 12:00:00', 1000, 0, 0, 0, 0, 1000, 0, 0, 0, 0)");
    }

    /** @return array<string, mixed> */
    private function today(): array
    {
        $row = $this->pdo()->query("SELECT u.email FROM sites s JOIN users u ON u.id = s.created_by WHERE s.id = 1")->fetchColumn();
        $owner = (new UserRepository($this->pdo()))->findByEmail((string) $row);
        self::assertInstanceOf(User::class, $owner);
        return EnergyFlowService::create($this->pdo())->today($owner);
    }

    public function testASwitchedDeviceShowsWhileTheClockIsPausedAndTheTotalsStay(): void
    {
        $before = $this->today();
        self::assertFalse($before['running']);
        self::assertSame(0.0, $before['sites'][0]['now']['load_kw']);
        self::assertSame(1.0, $before['sites'][0]['now']['export_kw']);

        $this->pdo()->exec("UPDATE devices SET state = 'ON', rated_watt = 1500 WHERE name = 'AC-301'");
        $after = $this->today();
        self::assertSame(1.5, $after['sites'][0]['now']['load_kw']);
        self::assertSame(1.0, $after['sites'][0]['now']['solar_used_kw']);
        self::assertSame(0.5, $after['sites'][0]['now']['import_kw']);
        self::assertSame(0.0, $after['sites'][0]['now']['export_kw']);
        self::assertSame($before['sites'][0]['totals'], $after['sites'][0]['totals']);
    }

    public function testWhileTheClockRunsTheRecordedMinuteIsShown(): void
    {
        $this->pdo()->exec('UPDATE sim_state SET running = 1 WHERE id = 1');
        $this->pdo()->exec("UPDATE devices SET state = 'ON', rated_watt = 1500 WHERE name = 'AC-301'");
        $today = $this->today();
        self::assertTrue($today['running']);
        self::assertSame(0.0, $today['sites'][0]['now']['load_kw']);
    }

    public function testTheSolarFigureSaysWhetherItIsEstimatedOrMeasured(): void
    {
        $basis = fn (): string => $this->today()['sites'][0]['now']['solar_basis'];
        $this->pdo()->exec('DELETE FROM site_solar_readings');
        self::assertSame('estimated', $basis(), 'no inverter');

        $add = $this->pdo()->prepare('INSERT INTO site_solar_readings (site_id, watts, recorded_at) VALUES (1, ?, ?)');
        $add->execute([1000, '2026-12-21 11:50:59']);
        self::assertSame('estimated', $basis(), 'a reading counts for 10 minutes');
        $add->execute([700, '2026-12-21 12:00:20']);
        self::assertSame('estimated', $basis(), 'this reading came after the minute was written from sunlight');
        $add->execute([1000, '2026-12-21 11:51:00']);
        self::assertSame('measured', $basis(), 'the minute was written from this reading');
    }
}
