<?php
declare(strict_types=1);

namespace Tests\Integration;

/** SCRUM-78: migration 004 adds savings_runs.by_rule to an older database, and is safe to run twice. */
final class Migration004Test extends DatabaseTestCase
{
    private function hasColumn(): bool
    {
        return (int) $this->pdo()->query(
            "SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'savings_runs' AND COLUMN_NAME = 'by_rule'"
        )->fetchColumn() === 1;
    }

    public function testAddsTheColumnToAnOlderDatabaseAndRunsTwice(): void
    {
        $this->pdo()->exec('ALTER TABLE savings_runs DROP COLUMN by_rule');
        self::assertFalse($this->hasColumn());

        $file = dirname(__DIR__, 2) . '/database/migrations/004_savings_by_rule.sql';
        self::runSqlFile($file);
        self::assertTrue($this->hasColumn());

        self::runSqlFile($file); // second run: no error, nothing changes
        self::assertTrue($this->hasColumn());
    }
}
