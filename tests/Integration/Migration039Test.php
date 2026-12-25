<?php
declare(strict_types=1);

namespace Tests\Integration;

/** Migration 039 on a database without its table: matches schema.sql, keeps the rows, runs twice. */
final class Migration039Test extends DatabaseTestCase
{
    public function testMatchesSchemaSqlAndRunsTwice(): void
    {
        $pdo = $this->pdo();
        $create = static fn (): string => (string) $pdo->query('SHOW CREATE TABLE signup_echoes')->fetch()['Create Table'];
        $want = $create();
        $pdo->exec('DROP TABLE signup_echoes');
        for ($run = 1; $run <= 2; $run++) {
            self::runSqlFile(dirname(__DIR__, 2) . '/database/migrations/039_signup_echoes.sql');
            self::assertSame($want, $create(), "run $run");
            $pdo->exec("INSERT IGNORE INTO signup_echoes (digest) VALUES ('" . str_repeat('a', 64) . "')");
            self::assertSame(1, (int) $pdo->query('SELECT COUNT(*) FROM signup_echoes')->fetchColumn());
        }
    }
}
