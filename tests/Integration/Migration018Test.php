<?php
declare(strict_types=1);

namespace Tests\Integration;

/** SCRUM-124: migration 018 adds the solar columns and tables, keeps all data, is safe to run twice and matches schema.sql. */
final class Migration018Test extends DatabaseTestCase
{
    /** @return array<string, string> column => type, for the solar columns of sites */
    private function columns(): array
    {
        $rows = $this->pdo()->query(
            "SELECT COLUMN_NAME, COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()
             AND TABLE_NAME = 'sites' AND COLUMN_NAME IN ('solar_kw', 'battery_kwh') ORDER BY COLUMN_NAME"
        )->fetchAll(\PDO::FETCH_KEY_PAIR);
        return array_map('strval', $rows);
    }

    /** @return list<string> "table.column type" for the two new tables */
    private function tables(): array
    {
        return $this->pdo()->query(
            "SELECT CONCAT(TABLE_NAME, '.', COLUMN_NAME, ' ', COLUMN_TYPE) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()
             AND TABLE_NAME IN ('site_solar_readings', 'solar_radiation_hours') ORDER BY TABLE_NAME, ORDINAL_POSITION"
        )->fetchAll(\PDO::FETCH_COLUMN);
    }

    private function downgrade(): void
    {
        $pdo = $this->pdo();
        $pdo->exec('DROP TABLE IF EXISTS site_solar_readings');
        $pdo->exec('DROP TABLE IF EXISTS solar_radiation_hours');
        $pdo->exec('ALTER TABLE sites DROP COLUMN solar_kw, DROP COLUMN battery_kwh');
    }

    public function testUpgradesAnOlderDatabaseRunsTwiceAndAgreesWithSchemaSql(): void
    {
        $fromSchema = [$this->columns(), $this->tables()];
        self::assertSame(['battery_kwh' => 'decimal(6,2)', 'solar_kw' => 'decimal(6,2)'], $fromSchema[0]);
        $before = $this->pdo()->query('SELECT id, name, type, type_label FROM sites ORDER BY id')->fetchAll();

        $this->downgrade();
        foreach ([1, 2] as $run) {
            self::runSqlFile(dirname(__DIR__, 2) . '/database/migrations/018_site_solar.sql');
            self::assertSame($fromSchema, [$this->columns(), $this->tables()], "run $run");
        }
        self::assertSame($before, $this->pdo()->query('SELECT id, name, type, type_label FROM sites ORDER BY id')->fetchAll(), 'no data lost');
        $last = $this->pdo()->query("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'sites' ORDER BY ORDINAL_POSITION DESC LIMIT 2")
            ->fetchAll(\PDO::FETCH_COLUMN);
        self::assertSame(['battery_kwh', 'solar_kw'], $last, 'added at the end, after type_label');
    }
}
