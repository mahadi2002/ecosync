<?php
declare(strict_types=1);

namespace Tests\Integration;

/** SCRUM-120: migration 017 adds the site type OTHER and sites.type_label, keeps all data, and is safe to run twice. */
final class Migration017Test extends DatabaseTestCase
{
    private function columnType(string $column): ?string
    {
        $stmt = $this->pdo()->prepare(
            "SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'sites' AND COLUMN_NAME = ?"
        );
        $stmt->execute([$column]);
        $v = $stmt->fetchColumn();
        return $v === false ? null : (string) $v;
    }

    public function testUpgradesAnOlderDatabaseAndRunsTwice(): void
    {
        $pdo = $this->pdo();
        $pdo->exec('DELETE FROM sites WHERE id > 1');
        $pdo->exec('ALTER TABLE sites DROP COLUMN type_label');
        $pdo->exec("ALTER TABLE sites MODIFY COLUMN type ENUM('HOME', 'FLAT', 'OFFICE_BUILDING', 'OFFICE_FLOOR', 'SOCIETY', 'CAMPUS') NOT NULL");
        $before = $pdo->query('SELECT id, name, type FROM sites ORDER BY id')->fetchAll();

        foreach ([1, 2] as $run) {
            self::runSqlFile(dirname(__DIR__, 2) . '/database/migrations/017_site_type_other.sql');
            self::assertSame("enum('HOME','FLAT','OFFICE_BUILDING','OFFICE_FLOOR','SOCIETY','CAMPUS','OTHER')", $this->columnType('type'), "run $run");
            self::assertSame('varchar(50)', $this->columnType('type_label'), "run $run");
        }
        self::assertSame($before, $pdo->query('SELECT id, name, type FROM sites ORDER BY id')->fetchAll(), 'no data lost');
        $pdo->exec("INSERT INTO sites (name, type, type_label) VALUES ('Central Mosque', 'OTHER', 'Mosque')");
        $pdo->exec('DELETE FROM sites WHERE id > 1');
    }

    public function testSchemaSqlAndTheMigrationAgree(): void
    {
        $pdo = $this->pdo();
        $fromSchema = [$this->columnType('type'), $this->columnType('type_label')];
        $pdo->exec('DELETE FROM sites WHERE id > 1');
        $pdo->exec('ALTER TABLE sites DROP COLUMN type_label');
        $pdo->exec("ALTER TABLE sites MODIFY COLUMN type ENUM('HOME', 'FLAT', 'OFFICE_BUILDING', 'OFFICE_FLOOR', 'SOCIETY', 'CAMPUS') NOT NULL");
        self::runSqlFile(dirname(__DIR__, 2) . '/database/migrations/017_site_type_other.sql');
        self::assertSame($fromSchema, [$this->columnType('type'), $this->columnType('type_label')]);
    }
}
