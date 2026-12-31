<?php
declare(strict_types=1);

namespace Tests\Integration;

/** Migration 049: each place's own rules and the suggestions. Keeps all data, is safe to run twice, matches schema.sql. */
final class Migration049Test extends DatabaseTestCase
{
    /** @return array<int, list<array<string, mixed>>> */
    private function shape(): array
    {
        return [
            $this->pdo()->query("SELECT TABLE_NAME, COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT, COLUMN_COMMENT, COLUMN_KEY FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ('rules','suggested_rules') ORDER BY TABLE_NAME, COLUMN_NAME")->fetchAll(\PDO::FETCH_ASSOC),
            $this->pdo()->query("SELECT TABLE_NAME, INDEX_NAME, SEQ_IN_INDEX, COLUMN_NAME, NON_UNIQUE FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ('rules','suggested_rules') ORDER BY 1, 2, 3")->fetchAll(\PDO::FETCH_ASSOC),
            $this->pdo()->query("SELECT CONSTRAINT_NAME, DELETE_RULE FROM information_schema.REFERENTIAL_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'rules' ORDER BY 1")->fetchAll(\PDO::FETCH_ASSOC),
        ];
    }

    public function testUpgradesAnOlderDatabase(): void
    {
        $fromSchema = $this->shape();
        $this->pdo()->exec('DELETE FROM sites WHERE id > 1');
        $this->pdo()->exec('DROP TABLE suggested_rules');
        $this->pdo()->exec('ALTER TABLE rules DROP FOREIGN KEY fk_rules_site, DROP FOREIGN KEY fk_rules_zone, DROP FOREIGN KEY fk_rules_device');
        $this->pdo()->exec('ALTER TABLE rules DROP INDEX uq_rules_scope_name, DROP INDEX idx_rules_site, DROP COLUMN name_scope, DROP COLUMN site_id, DROP COLUMN suggested_id, DROP COLUMN zone_id, DROP COLUMN target_category, DROP COLUMN target_device_id, DROP COLUMN from_time, DROP COLUMN to_time, ADD UNIQUE KEY uq_rules_name (name)');
        $this->pdo()->exec("UPDATE rules SET enabled = 0 WHERE id = 1");
        $this->pdo()->exec("INSERT INTO sites (name, type, auto_rules) VALUES ('With rules', 'HOME', 1), ('Without', 'HOME', 0)");
        $with = (int) $this->pdo()->lastInsertId();
        $rules = $this->pdo()->query('SELECT id, name, enabled FROM rules ORDER BY id')->fetchAll(\PDO::FETCH_ASSOC);

        self::runSqlFile(dirname(__DIR__, 2) . '/database/migrations/049_own_rules.sql');
        self::assertEquals($fromSchema, $this->shape());
        self::assertSame($rules, $this->pdo()->query('SELECT id, name, enabled FROM rules WHERE site_id IS NULL ORDER BY id')->fetchAll(\PDO::FETCH_ASSOC), 'the UIU building keeps its rules');
        $count = fn (int $site): int => (int) $this->pdo()->query("SELECT COUNT(*) FROM rules WHERE site_id = $site")->fetchColumn();
        self::assertSame([11, 0], [$count($with), $count($with + 1)], 'a place that ran the rules goes on with the ones that were on');
        self::assertSame(12, (int) $this->pdo()->query('SELECT COUNT(*) FROM suggested_rules')->fetchColumn());

        $this->pdo()->exec("DELETE FROM rules WHERE site_id = $with LIMIT 3");
        self::runSqlFile(dirname(__DIR__, 2) . '/database/migrations/049_own_rules.sql');
        self::assertSame(8, $count($with), 'a second run brings nothing back');
        self::assertEquals($fromSchema, $this->shape());
        $this->pdo()->exec('UPDATE rules SET enabled = 1 WHERE id = 1');
    }
}
