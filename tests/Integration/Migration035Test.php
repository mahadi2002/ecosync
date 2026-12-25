<?php
declare(strict_types=1);

namespace Tests\Integration;

/** Migration 035 on a database without its parts: matches schema.sql, keeps the rows, runs twice. */
final class Migration035Test extends DatabaseTestCase
{
    private const TABLES = "('users', 'account_events', 'account_tokens', 'recovery_codes', 'login_addresses')";

    public function testMatchesSchemaSqlKeepsTheRowsAndRunsTwice(): void
    {
        $pdo = $this->pdo();
        $shape = static fn (): array => [
            $pdo->query('SELECT TABLE_NAME, COLUMN_NAME, ORDINAL_POSITION, COLUMN_TYPE, COLLATION_NAME, IS_NULLABLE, COLUMN_DEFAULT, COLUMN_COMMENT
                FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ' . self::TABLES . ' ORDER BY TABLE_NAME, ORDINAL_POSITION')->fetchAll(),
            $pdo->query('SELECT TABLE_NAME, CONSTRAINT_NAME, DELETE_RULE FROM information_schema.REFERENTIAL_CONSTRAINTS
                WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME IN ' . self::TABLES . ' ORDER BY CONSTRAINT_NAME')->fetchAll(),
        ];
        $want = $shape();
        $pdo->exec('DROP TABLE recovery_codes, login_addresses');
        $pdo->exec('ALTER TABLE users DROP COLUMN session_version, DROP COLUMN totp_secret, DROP COLUMN totp_last_step');
        $pdo->exec('ALTER TABLE account_events DROP COLUMN detail');
        $pdo->exec("ALTER TABLE account_events MODIFY action ENUM('APPROVE', 'DEACTIVATE', 'REACTIVATE', 'PROMOTE_ADMIN', 'DEMOTE_ADMIN',
            'REPORT_RESOLVE', 'REPORT_REOPEN', 'REPORT_REPLY', 'RESET_LINK', 'DELETE', 'REJECT', 'ANNOUNCE', 'ANNOUNCE_REMOVE', 'SELF_CLOSE', 'SELF_DELETE') NOT NULL");
        $pdo->exec("ALTER TABLE account_tokens MODIFY purpose ENUM('RESET', 'VERIFY') NOT NULL");
        $pdo->exec("INSERT INTO account_events (target_name, action) VALUES ('Old Event', 'SELF_DELETE')");
        $users = (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
        for ($run = 1; $run <= 2; $run++) {
            self::runSqlFile(dirname(__DIR__, 2) . '/database/migrations/035_account_security.sql');
            self::assertSame($want, $shape(), "run $run");
            self::assertSame(['SELF_DELETE'], $pdo->query("SELECT action FROM account_events WHERE target_name = 'Old Event'")->fetchAll(\PDO::FETCH_COLUMN));
            self::assertSame($users, (int) $pdo->query('SELECT COUNT(*) FROM users WHERE session_version = 0 AND totp_secret IS NULL')->fetchColumn());
            $pdo->exec("INSERT INTO account_events (action, detail) VALUES ('RENAME', 'kept')");
        }
        // Running 030 again must not drop the actions that came later.
        self::runSqlFile(dirname(__DIR__, 2) . '/database/migrations/030_audit_fixes.sql');
        self::assertSame($want, $shape());
        self::assertSame(2, (int) $pdo->query("SELECT COUNT(*) FROM account_events WHERE action = 'RENAME'")->fetchColumn());
    }
}
