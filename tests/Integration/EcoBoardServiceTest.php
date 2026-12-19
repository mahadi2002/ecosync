<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Repositories\DashboardRepository;
use App\Services\EcoBoardService;
use DateTimeImmutable;

/** SCRUM-39: the public Eco Board shows totals only and leaks nothing about zones, devices or users. */
final class EcoBoardServiceTest extends DatabaseTestCase
{
    private const KEYS = [
        'generated_at', 'active_load_kw', 'devices_on', 'devices_total', 'zones_occupied', 'zones_total',
        'carbon_intensity_g_per_kwh', 'saved_kwh', 'saved_co2_kg', 'saved_bdt', 'leaderboard',
    ];

    private function board(): array
    {
        return (new EcoBoardService(new DashboardRepository($this->pdo())))->build(new DateTimeImmutable('2026-12-17 10:00:00'));
    }

    protected function setUp(): void
    {
        $this->pdo()->exec('DELETE FROM savings_runs');
        $this->pdo()->exec('DELETE FROM external_cache');
        $this->pdo()->exec('UPDATE zones SET occupied = 0');
        // the rule tests can leave the seeded charger PAUSED; this test reads the seed state
        $this->pdo()->exec("UPDATE devices SET state = 'ON', override_until = NULL WHERE name = 'EV-Charger-1'");
        $this->pdo()->exec("DELETE FROM occupancy_log WHERE source = 'QR'");
    }

    public function testShapeHasExactlyTheAllowedKeys(): void
    {
        self::assertSame(self::KEYS, array_keys($this->board()));
    }

    public function testNumbersMatchSeedState(): void
    {
        $board = $this->board();
        self::assertSame('2026-12-17 10:00:00', $board['generated_at']);
        // Seed devices that are ON: 1500+240+2000+360+1200+160+150 W, plus EV-Charger-1 at 7000 W (rated).
        self::assertSame(12.61, $board['active_load_kw']);
        self::assertSame(8, $board['devices_on']);
        self::assertSame(13, $board['devices_total']);
        self::assertSame(0, $board['zones_occupied']);
        self::assertSame(5, $board['zones_total']);
        self::assertNull($board['carbon_intensity_g_per_kwh']);
        self::assertNull($board['saved_kwh']);
        self::assertNull($board['saved_co2_kg']);
        self::assertNull($board['saved_bdt']);
    }

    public function testOccupiedZonesCarbonAndLatestRunAreReported(): void
    {
        $this->pdo()->exec('UPDATE zones SET occupied = 1 WHERE id IN (1, 3)');
        // With a sim_state row, occupancy is read from occupancy_log at the simulated time (SCRUM-24/65).
        $this->pdo()->exec(
            "INSERT INTO occupancy_log (zone_id, occupied, source, sim_time)
             SELECT z.id, 1, 'QR', COALESCE((SELECT sim_time FROM sim_state WHERE id = 1), NOW())
             FROM zones z WHERE z.id IN (1, 3)"
        );
        $this->pdo()->exec(
            "INSERT INTO external_cache (source, payload, fetched_at, ok)
             VALUES ('CARBON', '{\"carbonIntensity\": 612.4, \"zone\": \"BD\"}', '2026-12-17 09:58:00', 1)"
        );
        $scenario = (int) $this->pdo()->query('SELECT id FROM scenarios ORDER BY id LIMIT 1')->fetchColumn();
        self::assertGreaterThan(0, $scenario);
        $this->pdo()->exec(
            "INSERT INTO savings_runs (scenario_id, baseline_kwh, automated_kwh, co2_saved_kg, bdt_saved, created_at) VALUES
             ($scenario, 50, 45, 2.75, 40, '2026-12-16 09:00:00'),
             ($scenario, 60.5, 48.25, 6.7375, 98, '2026-12-17 09:00:00')"
        );

        $board = $this->board();
        self::assertSame(2, $board['zones_occupied']);
        self::assertSame(612, $board['carbon_intensity_g_per_kwh']);
        self::assertSame(12.25, $board['saved_kwh']);
        self::assertSame(6.74, $board['saved_co2_kg']);
        self::assertSame(98.0, $board['saved_bdt']);
    }

    public function testNothingSensitiveInTheJson(): void
    {
        $this->pdo()->exec('UPDATE zones SET occupied = 1');
        $json = json_encode($this->board(), JSON_THROW_ON_ERROR);
        $tokens = $this->pdo()->query('SELECT qr_token FROM zones')->fetchAll(\PDO::FETCH_COLUMN);
        $secrets = [
            'qr_token', 'email', 'password_hash', 'password', 'token', 'user',
            'Room 301', 'AC-301', 'Server Rack',
            ...$this->pdo()->query('SELECT email FROM users')->fetchAll(\PDO::FETCH_COLUMN),
            ...$this->pdo()->query('SELECT password_hash FROM users')->fetchAll(\PDO::FETCH_COLUMN),
            ...$tokens,
        ];
        self::assertNotEmpty($tokens);
        foreach ($secrets as $secret) {
            self::assertStringNotContainsStringIgnoringCase((string) $secret, $json);
        }
    }
}
