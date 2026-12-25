<?php
declare(strict_types=1);

namespace Tests\Integration;

/**
 * Migrations 022 (problem_reports) and 023 (account_events) add their tables to an older database, are safe to run
 * twice, keep the rows already there and make the same tables as schema.sql.
 */
final class Migration022And023Test extends DatabaseTestCase
{
    private const FILES = ['/database/migrations/022_problem_reports.sql', '/database/migrations/023_account_events.sql'];

    private function create(string $table): string
    {
        $row = $this->pdo()->query("SHOW CREATE TABLE $table")->fetch(\PDO::FETCH_NUM);
        return (string) preg_replace('/ AUTO_INCREMENT=\d+/', '', (string) $row[1]);
    }

    private function runBoth(): void
    {
        foreach (self::FILES as $file) {
            self::runSqlFile(dirname(__DIR__, 2) . $file);
        }
    }

    public function testAddsTheTablesRunsTwiceAndMatchesSchemaSql(): void
    {
        $pdo = $this->pdo();
        $fromSchema = [$this->create('problem_reports'), $this->create('account_events')];
        $pdo->exec('DROP TABLE account_events');
        $pdo->exec('DROP TABLE problem_reports');

        $this->runBoth();
        $user = (int) $pdo->query("SELECT id FROM users WHERE email = 'uiu@ecosync.local'")->fetchColumn();
        $pdo->exec("INSERT INTO problem_reports (user_id, subject, message) VALUES ($user, 'Cannot see my flat', 'Help')");
        $report = (int) $pdo->lastInsertId();
        $pdo->exec("INSERT INTO account_events (actor_user_id, target_user_id, action, report_id) VALUES (1, $user, 'REPORT_REPLY', $report)");

        $this->runBoth();
        self::assertSame(1, (int) $pdo->query('SELECT COUNT(*) FROM problem_reports')->fetchColumn(), 'the second run keeps the report');
        self::assertSame(1, (int) $pdo->query('SELECT COUNT(*) FROM account_events')->fetchColumn(), 'and the event');
        self::runSqlFile(dirname(__DIR__, 2) . '/database/migrations/027_report_reply_notice.sql'); // adds a column to 022's table
        self::runSqlFile(dirname(__DIR__, 2) . '/database/migrations/028_announcements_budget.sql'); // one more action for 023's
        self::runSqlFile(dirname(__DIR__, 2) . '/database/migrations/029_delete_account.sql'); // and another, with a column
        self::runSqlFile(dirname(__DIR__, 2) . '/database/migrations/030_audit_fixes.sql'); // and five more
        self::runSqlFile(dirname(__DIR__, 2) . '/database/migrations/035_account_security.sql'); // four more, and the details
        self::assertSame($fromSchema, [$this->create('problem_reports'), $this->create('account_events')]);
        $pdo->exec('DELETE FROM account_events');
        $pdo->exec('DELETE FROM problem_reports');
    }

    public function testAnUnknownActionIsRefused(): void
    {
        $this->expectException(\PDOException::class);
        $this->pdo()->exec("INSERT INTO account_events (actor_user_id, target_user_id, action) VALUES (1, 1, 'DELETE_EVERYTHING')");
    }
}
