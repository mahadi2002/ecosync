<?php
declare(strict_types=1);

namespace Tests\Integration;

/** CR-005: migration 025 adds sites.parked_for to an older database, and is safe to run twice. */
final class Migration025Test extends DatabaseTestCase
{
    private function columns(): int
    {
        return (int) $this->pdo()->query("SELECT COUNT(*) FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'sites' AND COLUMN_NAME = 'parked_for'")->fetchColumn();
    }

    public function testAddsTheColumnAndRunsTwice(): void
    {
        $this->pdo()->exec('ALTER TABLE sites DROP FOREIGN KEY fk_sites_parked_for, DROP KEY uk_sites_parked_for, DROP COLUMN parked_for');
        self::assertSame(0, $this->columns());
        for ($run = 1; $run <= 2; $run++) {
            self::runSqlFile(dirname(__DIR__, 2) . '/database/migrations/025_place_plan.sql');
            self::assertSame(1, $this->columns(), "run $run");
        }
    }
}
