<?php
declare(strict_types=1);

namespace Tests\Integration;

/**
 * SCRUM-123: migration 016 adds climate_readings, zone_comfort, the HEATER category, the COMFORT source with
 * device_state_log.reason and four settings; keeps all data; is safe to run twice; and keeps categories and
 * sources other migrations added.
 */
final class Migration016Test extends DatabaseTestCase
{
    private const FILE = '/database/migrations/016_room_climate.sql';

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
        $pdo->exec('DROP TABLE climate_readings');
        $pdo->exec('DROP TABLE zone_comfort');
        $pdo->exec('DELETE FROM device_state_log');
        $pdo->exec('ALTER TABLE device_state_log DROP COLUMN reason');
        // As if 015 (SCRUM-122) ran first and added its own source: 016 must keep it.
        $pdo->exec("ALTER TABLE device_state_log MODIFY COLUMN source ENUM('MANUAL', 'RULE', 'SCENARIO', 'SCHEDULE', 'AFTER_HOURS') NOT NULL");
        $pdo->exec("ALTER TABLE devices MODIFY COLUMN category ENUM('HVAC', 'LIGHTING', 'EV_CHARGER', 'IT_LOAD', 'FAN', 'REFRIGERATION', 'ENTERTAINMENT', 'KITCHEN', 'WATER_PUMP', 'OTHER') NOT NULL");
        $pdo->exec("DELETE FROM settings WHERE setting_key IN ('comfort_hot_c', 'comfort_cold_c', 'co2_high_ppm', 'pm25_high')");
        $pdo->exec("INSERT INTO device_state_log (device_id, from_state, to_state, source) VALUES (1, 'OFF', 'ON', 'AFTER_HOURS')");
        $devices = $pdo->query('SELECT id, name, category FROM devices ORDER BY id')->fetchAll();

        foreach ([1, 2] as $run) {
            self::runSqlFile(dirname(__DIR__, 2) . self::FILE);
            self::assertSame("enum('MANUAL','RULE','SCENARIO','SCHEDULE','AFTER_HOURS','COMFORT')", $this->columnType('device_state_log', 'source'), "run $run");
            self::assertStringEndsWith(",'OTHER','HEATER')", (string) $this->columnType('devices', 'category'), "run $run");
            self::assertSame('varchar(255)', $this->columnType('device_state_log', 'reason'), "run $run");
            self::assertSame("enum('TEMPERATURE','CO2','PM25')", $this->columnType('climate_readings', 'metric'), "run $run");
            self::assertSame('decimal(4,1)', $this->columnType('zone_comfort', 'hot_c'), "run $run");
        }
        self::assertSame($devices, $pdo->query('SELECT id, name, category FROM devices ORDER BY id')->fetchAll(), 'devices kept');
        self::assertSame('AFTER_HOURS', $pdo->query('SELECT source FROM device_state_log')->fetchColumn(), 'a row of another source kept');
        $settings = $pdo->query("SELECT setting_key, setting_value FROM settings WHERE setting_key IN ('comfort_hot_c', 'comfort_cold_c', 'co2_high_ppm', 'pm25_high') ORDER BY setting_key")->fetchAll(\PDO::FETCH_KEY_PAIR);
        self::assertSame(['co2_high_ppm' => '1000', 'comfort_cold_c' => '18', 'comfort_hot_c' => '29', 'pm25_high' => '35'], $settings);
        $pdo->exec('DELETE FROM device_state_log');
    }

    public function testSchemaSqlAndTheMigrationBuildTheSameTables(): void
    {
        foreach (['climate_readings', 'zone_comfort'] as $table) {
            $fromSchema = $this->pdo()->query("SHOW CREATE TABLE $table")->fetch()['Create Table'];
            $this->pdo()->exec("DROP TABLE $table");
            self::runSqlFile(dirname(__DIR__, 2) . self::FILE);
            $strip = static fn (string $sql): string => (string) preg_replace('/ AUTO_INCREMENT=\d+/', '', $sql);
            self::assertSame($strip($fromSchema), $strip($this->pdo()->query("SHOW CREATE TABLE $table")->fetch()['Create Table']), $table);
        }
    }
}
