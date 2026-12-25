<?php
declare(strict_types=1);

namespace Tests\Integration;

/** Migration 041 on a database without its column: matches schema.sql, keeps the rows, runs twice. */
final class Migration041Test extends DatabaseTestCase
{
    public function testMatchesSchemaSqlAndRunsTwice(): void
    {
        $pdo = $this->pdo();
        $create = static fn (): string => (string) preg_replace('/ AUTO_INCREMENT=\d+/', '', (string) $pdo->query('SHOW CREATE TABLE sites')->fetch()['Create Table']);
        $want = $create();
        $rows = (int) $pdo->query('SELECT COUNT(*) FROM sites')->fetchColumn();
        $pdo->exec('ALTER TABLE sites DROP COLUMN caretaker_code');
        for ($run = 1; $run <= 2; $run++) {
            self::runSqlFile(dirname(__DIR__, 2) . '/database/migrations/041_caretaker_check_in.sql');
            self::assertSame($want, $create(), "run $run");
            self::assertSame($rows, (int) $pdo->query('SELECT COUNT(*) FROM sites WHERE caretaker_code IS NULL')->fetchColumn());
        }
    }
}
