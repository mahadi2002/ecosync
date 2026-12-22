<?php
declare(strict_types=1);

namespace Tests\Integration;

/** Migration 020 lets external_cache hold the outdoor air source AIR, keeps all data, is safe to run twice and matches schema.sql. */
final class Migration020Test extends DatabaseTestCase
{
    private const FILE = '/database/migrations/020_external_cache_air.sql';

    private function clause(): ?string
    {
        $v = $this->pdo()->query(
            "SELECT CHECK_CLAUSE FROM information_schema.CHECK_CONSTRAINTS
             WHERE CONSTRAINT_SCHEMA = DATABASE() AND CONSTRAINT_NAME = 'chk_external_cache_source'"
        )->fetchColumn();
        return $v === false ? null : (string) $v;
    }

    private function insertAir(): void
    {
        $this->pdo()->exec("INSERT INTO external_cache (source, payload, fetched_at, ok) VALUES ('AIR', '{\"us_aqi\": 150}', NOW(), 1)");
    }

    public function testUpgradesAnOlderDatabaseAndRunsTwice(): void
    {
        $pdo = $this->pdo();
        $pdo->exec('DELETE FROM external_cache');
        $pdo->exec("INSERT INTO external_cache (source, payload, fetched_at, ok) VALUES ('WEATHER', '{\"current\": {}}', '2026-12-17 12:00:00', 0)");
        $pdo->exec("ALTER TABLE external_cache DROP CONSTRAINT chk_external_cache_source, ADD CONSTRAINT chk_external_cache_source CHECK (source IN ('WEATHER', 'CARBON'))");
        try {
            $this->insertAir();
            self::fail('the old check should refuse AIR');
        } catch (\PDOException) {
            $this->addToAssertionCount(1);
        }

        foreach ([1, 2] as $run) {
            self::runSqlFile(dirname(__DIR__, 2) . self::FILE);
            self::assertStringContainsString("'AIR'", (string) $this->clause(), "run $run");
        }
        $this->insertAir();
        self::assertSame(['AIR', 'WEATHER'], $pdo->query('SELECT source FROM external_cache ORDER BY source')->fetchAll(\PDO::FETCH_COLUMN), 'no data lost');
        $pdo->exec("DELETE FROM external_cache");
        try {
            $pdo->exec("INSERT INTO external_cache (source, payload, fetched_at, ok) VALUES ('OTHER', '{}', NOW(), 1)");
            self::fail('an unknown source must still be refused');
        } catch (\PDOException) {
            $this->addToAssertionCount(1);
        }
    }

    public function testSchemaSqlAndTheMigrationAgree(): void
    {
        $fromSchema = $this->clause();
        $this->pdo()->exec("ALTER TABLE external_cache DROP CONSTRAINT chk_external_cache_source, ADD CONSTRAINT chk_external_cache_source CHECK (source IN ('WEATHER', 'CARBON'))");
        self::runSqlFile(dirname(__DIR__, 2) . self::FILE);
        self::assertSame($fromSchema, $this->clause());
    }
}
