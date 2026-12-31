<?php
declare(strict_types=1);

namespace Tests\Integration;

/** Migration 047 adds savings_runs.careful, keeps all data, is safe to run twice and matches schema.sql. */
final class Migration047Test extends DatabaseTestCase
{
    /** @return list<array<string, mixed>> */
    private function columns(): array
    {
        return $this->pdo()->query("SELECT TABLE_NAME, COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT, COLUMN_COMMENT, COLUMN_KEY FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ('savings_runs') ORDER BY TABLE_NAME, COLUMN_NAME")->fetchAll(\PDO::FETCH_ASSOC);
    }

    public function testUpgradesAnOlderDatabaseRunsTwiceAndAgreesWithTheSchema(): void
    {
        $fromSchema = $this->columns();
        $devices = $this->pdo()->query('SELECT id, name, state FROM devices ORDER BY id')->fetchAll(\PDO::FETCH_ASSOC);
        $this->pdo()->exec('ALTER TABLE savings_runs DROP COLUMN careful');
        self::assertNotSame($fromSchema, $this->columns());
        foreach ([1, 2] as $run) {
            self::runSqlFile(dirname(__DIR__, 2) . '/database/migrations/047_careful_people.sql');
            self::assertSame($fromSchema, $this->columns(), "run $run");
        }
        self::assertSame($devices, $this->pdo()->query('SELECT id, name, state FROM devices ORDER BY id')->fetchAll(\PDO::FETCH_ASSOC), 'no data lost');
    }
}
