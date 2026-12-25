<?php
declare(strict_types=1);

namespace Tests\Integration;

/** Migration 040 on a database with one clock: matches schema.sql, keeps UIU's clock, runs twice, and the old code goes on. */
final class Migration040Test extends DatabaseTestCase
{
    public function testMatchesSchemaSqlKeepsTheFirstClockAndRunsTwice(): void
    {
        $pdo = $this->pdo();
        $create = static fn (): string => (string) $pdo->query('SHOW CREATE TABLE sim_state')->fetch()['Create Table'];
        $want = $create();
        $pdo->exec('DELETE FROM sim_state WHERE id = 2');
        $pdo->exec('ALTER TABLE sim_state DROP COLUMN started_at, DROP CONSTRAINT chk_sim_state_clock, ADD CONSTRAINT chk_sim_state_single CHECK (id = 1)');
        $pdo->exec("UPDATE sim_state SET sim_time = '2026-12-21 11:30:00', speed = 60, running = 1, last_tick_real = '2026-12-25 12:00:00.500'");
        $first = 'SELECT id, scenario_id, sim_time, speed, running, last_tick_real FROM sim_state WHERE id = 1';
        $before = $pdo->query($first)->fetch();

        for ($run = 1; $run <= 2; $run++) {
            self::runSqlFile(dirname(__DIR__, 2) . '/database/migrations/040_two_clocks.sql');
            // The constraints of an altered table come in another order than those of a new one.
            self::assertEqualsCanonicalizing(self::lines($want), self::lines($create()), "run $run");
            self::assertSame($before, $pdo->query($first)->fetch());
            $second = $pdo->query('SELECT * FROM sim_state WHERE id = 2')->fetch();
            self::assertSame([null, 1, 1], [$second['scenario_id'], (int) $second['speed'], (int) $second['running']]);
            if ($run === 1) {
                self::assertNull($second['started_at'], 'the first tick hands the other places over');
                $pdo->exec("UPDATE sim_state SET started_at = '2027-01-05 05:00:00', sim_time = '2027-01-05 05:00:00' WHERE id = 2");
            } else {
                self::assertSame(['2027-01-05 05:00:00', '2027-01-05 05:00:00'], [$second['started_at'], $second['sim_time']], 'a second run changes nothing');
            }
        }
        // What the code before the migration does with the table.
        $pdo->exec("UPDATE sim_state SET scenario_id = 1, sim_time = '2026-12-21 12:00:00', speed = 10, running = 0, last_tick_real = NULL WHERE id = 1");
        self::assertSame('2026-12-21 12:00:00', $pdo->query('SELECT sim_time FROM sim_state WHERE id = 1')->fetchColumn());
        $this->expectException(\PDOException::class);
        $pdo->exec("INSERT INTO sim_state (id, sim_time) VALUES (3, '2026-12-21 00:00:00')");
    }

    /** @return list<string> */
    private static function lines(string $sql): array
    {
        return array_map(static fn (string $l): string => rtrim(trim($l), ','), explode("\n", $sql));
    }
}
