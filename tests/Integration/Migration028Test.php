<?php
declare(strict_types=1);

namespace Tests\Integration;

/** Migration 028 on an older database: matches schema.sql, keeps the accounts and the audit trail, runs twice. */
final class Migration028Test extends DatabaseTestCase
{
    private function create(string $table): string
    {
        return (string) preg_replace('/ AUTO_INCREMENT=\d+/', '', (string) $this->pdo()->query("SHOW CREATE TABLE $table")->fetch(\PDO::FETCH_NUM)[1]);
    }

    public function testMatchesSchemaSqlAndRunsTwice(): void
    {
        $pdo = $this->pdo();
        $tables = ['users', 'announcements', 'account_events'];
        $want = array_map($this->create(...), $tables);
        $users = (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
        $pdo->exec('DELETE FROM account_events');
        $pdo->exec('DROP TABLE announcements');
        $pdo->exec('ALTER TABLE users DROP COLUMN announcement_seen_id, DROP COLUMN monthly_budget_bdt');
        $pdo->exec('ALTER TABLE account_events DROP COLUMN target_name');
        $pdo->exec("ALTER TABLE account_events MODIFY action ENUM('APPROVE', 'DEACTIVATE', 'REACTIVATE', 'PROMOTE_ADMIN', 'DEMOTE_ADMIN', 'REPORT_RESOLVE', 'REPORT_REOPEN', 'REPORT_REPLY') NOT NULL");
        $pdo->exec("INSERT INTO account_events (action) VALUES ('REPORT_REPLY')");
        for ($run = 1; $run <= 2; $run++) {
            self::runSqlFile(dirname(__DIR__, 2) . '/database/migrations/028_announcements_budget.sql');
            self::runSqlFile(dirname(__DIR__, 2) . '/database/migrations/029_delete_account.sql'); // one more action and a column
            self::runSqlFile(dirname(__DIR__, 2) . '/database/migrations/030_audit_fixes.sql'); // five more actions
            self::runSqlFile(dirname(__DIR__, 2) . '/database/migrations/034_audience_and_manager_mail.sql'); // whose bell shows a message
            self::assertSame($want, array_map($this->create(...), $tables), "run $run");
            self::assertSame($users, (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn());
            self::assertSame(['REPORT_REPLY'], $pdo->query('SELECT action FROM account_events')->fetchAll(\PDO::FETCH_COLUMN));
        }
        $pdo->exec('DELETE FROM account_events');
    }
}
