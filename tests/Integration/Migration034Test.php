<?php
declare(strict_types=1);

namespace Tests\Integration;

/** Migration 034 on a database without its columns: matches schema.sql, keeps old announcements for Users, runs twice. */
final class Migration034Test extends DatabaseTestCase
{
    public function testMatchesSchemaSqlKeepsTheRowsAndRunsTwice(): void
    {
        $pdo = $this->pdo();
        $columns = static fn (): array => $pdo->query("SELECT TABLE_NAME, COLUMN_NAME, ORDINAL_POSITION, COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT, COLUMN_COMMENT
            FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ('users', 'announcements')
            ORDER BY TABLE_NAME, ORDINAL_POSITION")->fetchAll();
        $want = $columns();
        $pdo->exec('ALTER TABLE announcements DROP COLUMN audience');
        $pdo->exec('ALTER TABLE users DROP COLUMN notify_email');
        $pdo->exec("INSERT INTO announcements (message, ends_at) VALUES ('old one', NOW() + INTERVAL 1 DAY)");
        $users = (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
        for ($run = 1; $run <= 2; $run++) {
            self::runSqlFile(dirname(__DIR__, 2) . '/database/migrations/034_audience_and_manager_mail.sql');
            self::assertSame($want, $columns(), "run $run");
            self::assertSame(['USERS'], $pdo->query("SELECT audience FROM announcements WHERE message = 'old one'")->fetchAll(\PDO::FETCH_COLUMN));
            self::assertSame($users, (int) $pdo->query('SELECT COUNT(*) FROM users WHERE notify_email = 1')->fetchColumn());
        }
        $pdo->exec("DELETE FROM announcements WHERE message = 'old one'");
    }
}
