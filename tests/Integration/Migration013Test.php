<?php
declare(strict_types=1);

namespace Tests\Integration;

/** SCRUM-111: migration 013 adds the household categories and devices.watt_source, keeps all data, and is safe to run twice. */
final class Migration013Test extends DatabaseTestCase
{
    private function columnType(string $table, string $column): ?string
    {
        $type = $this->pdo()->prepare(
            'SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?'
        );
        $type->execute([$table, $column]);
        $v = $type->fetchColumn();
        return $v === false ? null : (string) $v;
    }

    public function testUpgradesAnOlderDatabaseAndRunsTwice(): void
    {
        $pdo = $this->pdo();
        $pdo->exec('ALTER TABLE devices DROP COLUMN watt_source');
        $pdo->exec("ALTER TABLE devices MODIFY category ENUM('HVAC', 'LIGHTING', 'EV_CHARGER', 'IT_LOAD') NOT NULL");
        $before = $pdo->query('SELECT id, category, rated_watt FROM devices ORDER BY id')->fetchAll();

        $file = dirname(__DIR__, 2) . '/database/migrations/013_appliance_categories.sql';
        foreach ([1, 2] as $run) {
            self::runSqlFile($file);
            $category = (string) $this->columnType('devices', 'category');
            foreach (['HVAC', 'LIGHTING', 'EV_CHARGER', 'IT_LOAD', 'FAN', 'REFRIGERATION', 'ENTERTAINMENT', 'KITCHEN', 'WATER_PUMP', 'OTHER'] as $value) {
                self::assertStringContainsString("'$value'", $category, "run $run");
            }
            self::assertSame("enum('LABEL','AMPS_ESTIMATE','TYPICAL')", $this->columnType('devices', 'watt_source'), "run $run");
        }

        self::assertSame($before, $pdo->query('SELECT id, category, rated_watt FROM devices ORDER BY id')->fetchAll(), 'no data lost');
        self::assertSame(['LABEL'], $pdo->query('SELECT DISTINCT watt_source FROM devices')->fetchAll(\PDO::FETCH_COLUMN), 'old devices count as LABEL');
        $pdo->exec("INSERT INTO devices (zone_id, name, category, rated_watt, watt_source) VALUES (1, 'Test Fridge 013', 'REFRIGERATION', 110, 'AMPS_ESTIMATE')");
        $pdo->exec("DELETE FROM devices WHERE name = 'Test Fridge 013'");
    }

    public function testSchemaAndCodeAgreeOnTheCategories(): void
    {
        // schema.sql, not the live column: the test above set the column to 013's list (later
        // migrations such as 016, SCRUM-123, add more).
        $schema = (string) file_get_contents(dirname(__DIR__, 2) . '/database/schema.sql');
        self::assertSame(1, preg_match("/\\n\\s+category\\s+ENUM\\(([^)]*)\\)/", $schema, $column));
        preg_match_all("/'([A-Z_]+)'/", $column[1], $m);
        self::assertSame(\App\Devices\DeviceCategories::ALL, $m[1]);
    }
}
