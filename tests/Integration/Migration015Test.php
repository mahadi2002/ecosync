<?php
declare(strict_types=1);

namespace Tests\Integration;

/**
 * SCRUM-122: migration 015 adds site_hours, devices.auto_off_after_hours, the answer columns on alerts,
 * the AFTER_HOURS change source and two settings; keeps all data; is safe to run twice; and keeps any
 * change source another migration added (so the order 014 and 015 run in does not matter).
 */
final class Migration015Test extends DatabaseTestCase
{
    private const FILE = '/database/migrations/015_after_hours.sql';

    private function columnType(string $table, string $column): ?string
    {
        $type = $this->pdo()->prepare(
            'SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?'
        );
        $type->execute([$table, $column]);
        $v = $type->fetchColumn();
        return $v === false ? null : (string) $v;
    }

    /** Takes the database back to how it was before 015, with $sources as the change sources. */
    private function downgrade(string $sources): void
    {
        $pdo = $this->pdo();
        $pdo->exec('DROP TABLE IF EXISTS site_hours');
        $pdo->exec('ALTER TABLE devices DROP COLUMN auto_off_after_hours');
        $pdo->exec('ALTER TABLE alerts DROP FOREIGN KEY fk_alerts_answered_by');
        $pdo->exec('ALTER TABLE alerts DROP INDEX idx_alerts_action, DROP COLUMN action_status, DROP COLUMN deadline,
                    DROP COLUMN keep_until, DROP COLUMN answered_by, DROP COLUMN answered_at');
        $pdo->exec('DELETE FROM device_state_log');
        $pdo->exec("ALTER TABLE device_state_log MODIFY COLUMN source ENUM($sources) NOT NULL");
        $pdo->exec("DELETE FROM settings WHERE setting_key IN ('working_days', 'after_hours_grace_minutes')");
    }

    public function testUpgradesAnOlderDatabaseAndRunsTwice(): void
    {
        $pdo = $this->pdo();
        $this->downgrade("'MANUAL', 'RULE', 'SCENARIO'");
        $pdo->exec("INSERT INTO device_state_log (device_id, from_state, to_state, source) VALUES (1, 'OFF', 'ON', 'MANUAL')");
        $pdo->exec("INSERT INTO alerts (device_id, type, severity, message) VALUES (1, 'AFTER_HOURS', 'INFO', 'old alert')");
        $pdo->exec("UPDATE settings SET setting_value = '08:00' WHERE setting_key = 'working_hours_start'");
        $devices = $pdo->query('SELECT id, name, state FROM devices ORDER BY id')->fetchAll();

        foreach ([1, 2] as $run) {
            self::runSqlFile(dirname(__DIR__, 2) . self::FILE);
            self::assertSame("enum('MANUAL','RULE','SCENARIO','AFTER_HOURS')", $this->columnType('device_state_log', 'source'), "run $run");
            self::assertSame("enum('PENDING','KEPT_ON','TURNED_OFF','AUTO_OFF','RESOLVED')", $this->columnType('alerts', 'action_status'), "run $run");
            self::assertSame('tinyint(1)', $this->columnType('devices', 'auto_off_after_hours'), "run $run");
            self::assertSame("set('MON','TUE','WED','THU','FRI','SAT','SUN')", $this->columnType('site_hours', 'work_days'), "run $run");
        }

        self::assertSame($devices, $pdo->query('SELECT id, name, state FROM devices ORDER BY id')->fetchAll(), 'devices kept');
        self::assertSame(['0'], array_map('strval', $pdo->query('SELECT DISTINCT auto_off_after_hours FROM devices')->fetchAll(\PDO::FETCH_COLUMN)), 'nothing is switched off on its own until marked');
        self::assertSame([['message' => 'old alert', 'action_status' => null]], $pdo->query("SELECT message, action_status FROM alerts WHERE type = 'AFTER_HOURS'")->fetchAll(), 'old alerts kept, not pending');
        self::assertSame('MANUAL', $pdo->query('SELECT source FROM device_state_log')->fetchColumn());
        $settings = $pdo->query("SELECT setting_key, setting_value FROM settings WHERE setting_key IN ('working_hours_start', 'working_days', 'after_hours_grace_minutes') ORDER BY setting_key")->fetchAll(\PDO::FETCH_KEY_PAIR);
        self::assertSame(['after_hours_grace_minutes' => '30', 'working_days' => 'MON,TUE,WED,THU,FRI,SAT,SUN', 'working_hours_start' => '08:00'], $settings, 'an existing setting is kept');
        $pdo->exec('DELETE FROM alerts');
        $pdo->exec('DELETE FROM device_state_log');
    }

    public function testKeepsAChangeSourceAnotherMigrationAdded(): void
    {
        // As if 014 (device schedules, SCRUM-121) ran first.
        $this->downgrade("'MANUAL', 'RULE', 'SCENARIO', 'SCHEDULE'");
        self::runSqlFile(dirname(__DIR__, 2) . self::FILE);
        self::assertSame("enum('MANUAL','RULE','SCENARIO','SCHEDULE','AFTER_HOURS')", $this->columnType('device_state_log', 'source'));
    }

    public function testSchemaSqlAndTheMigrationBuildTheSameSiteHoursTable(): void
    {
        $fromSchema = $this->pdo()->query('SHOW CREATE TABLE site_hours')->fetch()['Create Table'];
        $this->pdo()->exec('DROP TABLE site_hours');
        self::runSqlFile(dirname(__DIR__, 2) . self::FILE);
        self::assertSame($fromSchema, $this->pdo()->query('SHOW CREATE TABLE site_hours')->fetch()['Create Table']);
    }
}
