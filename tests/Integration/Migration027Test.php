<?php
declare(strict_types=1);

namespace Tests\Integration;

/** Migration 027 on an older database: keeps the reports, marks none as new, and is safe to run twice. */
final class Migration027Test extends DatabaseTestCase
{
    public function testAddsTheColumnAndRunsTwice(): void
    {
        $pdo = $this->pdo();
        $pdo->exec('DELETE FROM account_events');
        $pdo->exec('DELETE FROM problem_reports');
        $pdo->exec('ALTER TABLE problem_reports DROP COLUMN owner_unread');
        $pdo->exec("INSERT INTO problem_reports (user_id, subject, message, status) SELECT MIN(id), 'Old', 'Answered before', 'RESOLVED' FROM users");
        for ($run = 1; $run <= 2; $run++) {
            self::runSqlFile(dirname(__DIR__, 2) . '/database/migrations/027_report_reply_notice.sql');
            self::assertSame(['Old:0'], $pdo->query("SELECT CONCAT(subject, ':', owner_unread) FROM problem_reports")->fetchAll(\PDO::FETCH_COLUMN), "run $run");
        }
        $pdo->exec('DELETE FROM problem_reports');
    }
}
