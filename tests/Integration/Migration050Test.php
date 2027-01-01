<?php
declare(strict_types=1);

namespace Tests\Integration;

/** Migration 050 on an older database: matches schema.sql, keeps the accounts, runs twice. */
final class Migration050Test extends DatabaseTestCase
{
    public function testMatchesSchemaSqlAndRunsTwice(): void
    {
        $pdo = $this->pdo();
        $table = static fn (): string => (string) preg_replace('/ AUTO_INCREMENT=\d+/', '', (string) $pdo->query('SHOW CREATE TABLE users')->fetch(\PDO::FETCH_NUM)[1]);
        $want = $table();
        $users = $pdo->query('SELECT id, email, monthly_budget_bdt FROM users ORDER BY id')->fetchAll(\PDO::FETCH_ASSOC);
        $pdo->exec('ALTER TABLE users DROP COLUMN budget_alert_month, DROP COLUMN budget_alert_level, DROP COLUMN budget_alert_seen');
        for ($run = 1; $run <= 2; $run++) {
            self::runSqlFile(dirname(__DIR__, 2) . '/database/migrations/050_budget_alerts.sql');
            self::assertSame($want, $table(), "run $run");
            self::assertSame($users, $pdo->query('SELECT id, email, monthly_budget_bdt FROM users ORDER BY id')->fetchAll(\PDO::FETCH_ASSOC));
            $pdo->exec("UPDATE users SET budget_alert_level = 80 WHERE email = 'uiu@ecosync.local'");
        }
        self::assertSame(80, (int) $pdo->query("SELECT budget_alert_level FROM users WHERE email = 'uiu@ecosync.local'")->fetchColumn(), 'the second run keeps what is there');
        $pdo->exec('UPDATE users SET budget_alert_level = 0');
    }
}
