<?php
declare(strict_types=1);

namespace Tests\Integration;

/** Migration 024 widens the reading indexes and adds the room type COMMON, and is safe to run twice. */
final class Migration024Test extends DatabaseTestCase
{
    private function index(string $name): string
    {
        $stmt = $this->pdo()->prepare(
            "SELECT GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX) FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'energy_readings' AND INDEX_NAME = ?"
        );
        $stmt->execute([$name]);
        return (string) $stmt->fetchColumn();
    }

    private function roomTypes(): string
    {
        return (string) $this->pdo()->query(
            "SELECT COLUMN_TYPE FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'zones' AND COLUMN_NAME = 'type'"
        )->fetchColumn();
    }

    public function testUpgradesAnOlderDatabaseAndRunsTwice(): void
    {
        $this->pdo()->exec('ALTER TABLE energy_readings DROP KEY idx_readings_device_time, DROP KEY idx_readings_time,
            ADD KEY idx_readings_device_time (device_id, sim_time), ADD KEY idx_readings_time (sim_time)');
        $this->pdo()->exec("ALTER TABLE zones MODIFY COLUMN type ENUM('CLASSROOM', 'LAB', 'OFFICE', 'HOME_ROOM', 'EV_BAY') NOT NULL");

        for ($run = 1; $run <= 2; $run++) {
            self::runSqlFile(dirname(__DIR__, 2) . '/database/migrations/024_building_scale.sql');
            self::assertSame('device_id,sim_time,watts', $this->index('idx_readings_device_time'), "run $run");
            self::assertSame('sim_time,device_id,watts', $this->index('idx_readings_time'), "run $run");
            self::assertStringContainsString("'COMMON'", $this->roomTypes(), "run $run");
        }
    }
}
