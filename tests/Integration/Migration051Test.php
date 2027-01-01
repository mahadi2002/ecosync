<?php
declare(strict_types=1);

namespace Tests\Integration;

/** Migration 051 on an older database: matches schema.sql, keeps who is in a place, runs twice. */
final class Migration051Test extends DatabaseTestCase
{
    public function testMatchesSchemaSqlAndRunsTwice(): void
    {
        $pdo = $this->pdo();
        $tables = static fn (): array => array_map(static fn (string $t): string => (string) preg_replace('/ AUTO_INCREMENT=\d+/', '', (string) $pdo->query("SHOW CREATE TABLE $t")->fetch(\PDO::FETCH_NUM)[1]), ['place_members', 'place_invites']);
        $want = $tables();
        $pdo->exec('DROP TABLE place_members, place_invites');
        for ($run = 1; $run <= 2; $run++) {
            self::runSqlFile(dirname(__DIR__, 2) . '/database/migrations/051_share_place.sql');
            self::assertSame($want, $tables(), "run $run");
            $pdo->exec('INSERT IGNORE INTO place_members (site_id, user_id, can_switch) VALUES (1, 1, 1)');
        }
        self::assertSame(1, (int) $pdo->query('SELECT COUNT(*) FROM place_members')->fetchColumn(), 'the second run keeps what is there');
        $pdo->exec('DELETE FROM place_members');
    }
}
