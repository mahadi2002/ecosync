<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Repositories\ZoneRepository;

/**
 * SCRUM-110: migration 012 puts every existing zone under the site "UIU campus", loses no zone,
 * device or reading, swaps the system-wide unique zone name for one per site, and is safe to run
 * twice. A fresh schema.sql + seed.sql gives the same shape.
 */
final class Migration012Test extends DatabaseTestCase
{
    private const FILE = '/database/migrations/012_sites_floors_units.sql';

    private function rowsOf(string $sql): int
    {
        return (int) $this->pdo()->query($sql)->fetchColumn();
    }

    private function hasIndex(string $table, string $index): bool
    {
        $stmt = $this->pdo()->prepare('SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = ?');
        $stmt->execute([$table, $index]);
        return (int) $stmt->fetchColumn() > 0;
    }

    /** @return array<string, string> zone name => "site / floor / unit" */
    private function placements(): array
    {
        $rows = $this->pdo()->query(
            'SELECT z.name, CONCAT(s.name, " / ", f.label, " / ", u.name) AS place
             FROM zones z JOIN units u ON u.id = z.unit_id JOIN floors f ON f.id = u.floor_id AND f.site_id = z.site_id
             JOIN sites s ON s.id = z.site_id ORDER BY z.name'
        )->fetchAll(\PDO::FETCH_KEY_PAIR);
        return array_map('strval', $rows);
    }

    /** Takes the database back to how it was before 012 (the schema of origin/main). */
    private function downgrade(): void
    {
        $pdo = $this->pdo();
        $pdo->exec('DROP TABLE IF EXISTS site_hours'); // SCRUM-122, added after 012: refers to sites
        $pdo->exec('ALTER TABLE zones DROP FOREIGN KEY fk_zones_unit_site');
        $pdo->exec('ALTER TABLE zones DROP FOREIGN KEY fk_zones_site');
        $pdo->exec('ALTER TABLE zones DROP INDEX idx_zones_unit_site');
        $pdo->exec('ALTER TABLE zones ADD UNIQUE KEY uk_zones_name (name)');
        $pdo->exec('ALTER TABLE zones DROP INDEX uk_zones_site_name');
        $pdo->exec('ALTER TABLE zones DROP COLUMN unit_id');
        $pdo->exec('ALTER TABLE zones DROP COLUMN site_id');
        $pdo->exec('DROP TABLE IF EXISTS site_solar_readings'); // SCRUM-124, added after 012: refers to sites
        $pdo->exec('DROP TABLE IF EXISTS site_energy_minutes'); // CR-003, added after 012: refers to sites
        $pdo->exec('DROP TABLE IF EXISTS place_members, place_invites'); // 051, added after 012: refer to sites
        $pdo->exec('ALTER TABLE rules DROP FOREIGN KEY fk_rules_site'); // 049, added after 012: refers to sites
        $pdo->exec('DROP TABLE units');
        $pdo->exec('DROP TABLE floors');
        $pdo->exec('DROP TABLE sites');
    }

    public function testAFreshInstallHasTheUiuZonesUnderUiuCampus(): void
    {
        self::assertSame('CAMPUS', $this->pdo()->query("SELECT type FROM sites WHERE name = 'UIU campus'")->fetchColumn());
        self::assertSame([
            'Faculty Office' => 'UIU campus / Floor 4 / Floor 4',
            'Lab 4' => 'UIU campus / Floor 4 / Floor 4',
            'Parking EV Bay' => 'UIU campus / Floor 0 / Floor 0',
            'Room 301' => 'UIU campus / Floor 3 / Floor 3',
            'Room 302' => 'UIU campus / Floor 3 / Floor 3',
        ], $this->placements());

        $room = array_column((new ZoneRepository($this->pdo()))->findAllWithDeviceCount(), null, 'name')['Room 301'];
        self::assertSame(3, $room['floor'], 'the old field stays');
        self::assertSame('UIU campus', $room['site_name']);
        self::assertSame('Floor 3', $room['floor_name']);
        self::assertSame('Floor 3', $room['unit_name']);
        self::assertIsInt($room['site_id']);
        self::assertIsInt($room['floor_id']);
        self::assertIsInt($room['unit_id']);
    }

    public function testAFreshInstallIsLeftAsItIsByTheMigration(): void
    {
        $before = [$this->rowsOf('SELECT COUNT(*) FROM sites'), $this->rowsOf('SELECT COUNT(*) FROM floors'), $this->rowsOf('SELECT COUNT(*) FROM units')];
        $places = $this->placements();

        self::runSqlFile(dirname(__DIR__, 2) . self::FILE);

        self::assertSame($before, [$this->rowsOf('SELECT COUNT(*) FROM sites'), $this->rowsOf('SELECT COUNT(*) FROM floors'), $this->rowsOf('SELECT COUNT(*) FROM units')]);
        self::assertSame($places, $this->placements());
    }

    public function testUpgradesAnOlderDatabaseWithoutLosingDataAndRunsTwice(): void
    {
        $this->downgrade();
        $pdo = $this->pdo();
        // An extra room on a floor whose name is not a number, with readings and occupancy.
        $pdo->exec("INSERT INTO zones (name, floor, type, qr_token) VALUES ('Store', 'B1', 'OFFICE', REPEAT('b', 32))");
        $store = (int) $pdo->lastInsertId();
        $pdo->exec("INSERT INTO devices (zone_id, name, category, rated_watt) VALUES ($store, 'Store fan', 'HVAC', 60)");
        $pdo->exec("INSERT INTO energy_readings (device_id, watts, sim_time) SELECT id, 100, '2026-12-21 09:00:00' FROM devices");
        $pdo->exec("INSERT INTO occupancy_log (zone_id, occupied, source, sim_time) SELECT id, 1, 'SCENARIO', '2026-12-21 09:00:00' FROM zones");
        $devicesByZone = $pdo->query('SELECT name, zone_id FROM devices ORDER BY name')->fetchAll(\PDO::FETCH_KEY_PAIR);
        $counts = fn (): array => array_map(fn (string $t): int => $this->rowsOf("SELECT COUNT(*) FROM $t"),
            ['zones' => 'zones', 'devices' => 'devices', 'energy_readings' => 'energy_readings', 'occupancy_log' => 'occupancy_log']);
        $before = $counts();

        foreach ([1, 2] as $run) {
            self::runSqlFile(dirname(__DIR__, 2) . self::FILE);

            self::assertSame($before, $counts(), "run $run: nothing lost");
            self::assertSame($devicesByZone, $pdo->query('SELECT name, zone_id FROM devices ORDER BY name')->fetchAll(\PDO::FETCH_KEY_PAIR), "run $run");
            self::assertSame(1, $this->rowsOf('SELECT COUNT(*) FROM sites'), "run $run: one site");
            self::assertSame(0, $this->rowsOf('SELECT COUNT(*) FROM zones WHERE site_id IS NULL OR unit_id IS NULL'), "run $run: every zone placed");
            self::assertSame(4, $this->rowsOf('SELECT COUNT(*) FROM floors'), "run $run: floors 0, 3, 4 and B1");
            self::assertSame(4, $this->rowsOf('SELECT COUNT(*) FROM units'), "run $run: one unit per floor");
            self::assertTrue($this->hasIndex('zones', 'uk_zones_site_name'), "run $run");
            self::assertFalse($this->hasIndex('zones', 'uk_zones_name'), "run $run");
        }

        self::assertSame('UIU campus / Floor B1 / Floor B1', $this->placements()['Store']);
        self::assertSame('UIU campus / Floor 3 / Floor 3', $this->placements()['Room 301']);
        self::assertSame(0, $this->rowsOf("SELECT sort_order FROM floors WHERE label = 'Floor B1'"), 'text floors sort as 0');
        self::assertSame(4, $this->rowsOf("SELECT sort_order FROM floors WHERE label = 'Floor 4'"));
        self::assertSame('NO', $pdo->query("SELECT IS_NULLABLE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'zones' AND COLUMN_NAME = 'site_id'")->fetchColumn());

        // Names are now unique per site: a second site may reuse one, the same site may not.
        $pdo->exec("INSERT INTO sites (name, type) VALUES ('Second', 'HOME')");
        $second = (int) $pdo->lastInsertId();
        $pdo->exec("INSERT INTO zones (site_id, name, floor, type, qr_token) VALUES ($second, 'Room 301', '1', 'HOME_ROOM', REPEAT('c', 32))");
        try {
            $pdo->exec("INSERT INTO zones (site_id, name, floor, type, qr_token) VALUES ($second, 'Room 301', '1', 'HOME_ROOM', REPEAT('d', 32))");
            self::fail('a duplicate name in one site must be refused');
        } catch (\PDOException $e) {
            self::assertSame('23000', $e->errorInfo[0]);
        }
    }

    public function testOlderMigrationsStillRunOnTheNewSchema(): void
    {
        // The site recorder replays every migration on a fresh database: 006 inserts a zone with no site.
        // query + closeCursor, like the recorder, because some migrations' EXECUTE returns a result set.
        foreach (glob(dirname(__DIR__, 2) . '/database/migrations/*.sql') ?: [] as $file) {
            $sql = implode("\n", array_filter(explode("\n", (string) file_get_contents($file)),
                static fn (string $line): bool => !str_starts_with(ltrim($line), '--')));
            foreach (preg_split('/;\s*$/m', $sql) ?: [] as $statement) {
                if (trim($statement) !== '') {
                    $this->pdo()->query($statement)->closeCursor();
                }
            }
        }
        self::assertSame(1, $this->rowsOf("SELECT COUNT(*) FROM zones WHERE name = 'Parking EV Bay'"));
    }
}
