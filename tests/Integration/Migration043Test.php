<?php
declare(strict_types=1);

namespace Tests\Integration;

/** Migration 043 adds sites.solar_since, keeps all data, is safe to run twice and matches schema.sql. */
final class Migration043Test extends DatabaseTestCase
{
    private const FILE = '/database/migrations/043_solar_since.sql';

    /** @return list<array<string, mixed>> */
    private function column(): array
    {
        return $this->pdo()->query(
            "SELECT COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT, COLUMN_COMMENT, ORDINAL_POSITION FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'sites' AND COLUMN_NAME = 'solar_since'"
        )->fetchAll(\PDO::FETCH_ASSOC);
    }

    public function testUpgradesAnOlderDatabaseRunsTwiceAndAgreesWithTheSchema(): void
    {
        $pdo = $this->pdo();
        $fromSchema = $this->column();
        self::assertCount(1, $fromSchema);
        $sites = 'SELECT id, name, solar_kw, battery_kwh FROM sites ORDER BY id';
        $before = $pdo->query($sites)->fetchAll(\PDO::FETCH_ASSOC);
        $pdo->exec('ALTER TABLE sites DROP COLUMN solar_since');
        foreach ([1, 2] as $run) {
            self::runSqlFile(dirname(__DIR__, 2) . self::FILE);
            self::assertSame($fromSchema, $this->column(), "run $run");
        }
        self::assertSame($before, $pdo->query($sites)->fetchAll(\PDO::FETCH_ASSOC), 'no data lost');
        self::assertSame(0, (int) $pdo->query('SELECT COUNT(*) FROM sites WHERE solar_since IS NOT NULL')->fetchColumn(), 'places with solar keep their reports');
    }
}
