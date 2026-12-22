<?php
declare(strict_types=1);

namespace Tests\Integration;

/**
 * Migration 021 adds the USER role, turns ordinary accounts (ADMIN without the Super Admin flag) into Users once,
 * adds users.last_login_at, is safe to run twice and leaves the table as schema.sql makes it.
 */
final class Migration021Test extends DatabaseTestCase
{
    private const FILE = '/database/migrations/021_account_roles.sql';

    /** Puts the users table back as it was before migration 021, with two ordinary accounts. */
    private function oldUsersTable(): void
    {
        $pdo = $this->pdo();
        $pdo->exec("DELETE FROM users WHERE super_admin_flag IS NULL");
        $pdo->exec('ALTER TABLE users DROP CONSTRAINT chk_users_super_admin_flag');
        $pdo->exec('ALTER TABLE users DROP COLUMN last_login_at');
        $pdo->exec("ALTER TABLE users MODIFY COLUMN role ENUM('SUPER_ADMIN', 'ADMIN') NOT NULL DEFAULT 'ADMIN'");
        $pdo->exec("ALTER TABLE users ADD CONSTRAINT chk_users_super_admin_flag CHECK (
            (role = 'SUPER_ADMIN' AND super_admin_flag IS NOT NULL AND super_admin_flag = 1)
            OR (role = 'ADMIN' AND super_admin_flag IS NULL))");
        $pdo->exec("INSERT INTO users (full_name, email, password_hash, role, status) VALUES
            ('Old One', 'old1@m021.test', 'x', 'ADMIN', 'ACTIVE'),
            ('Old Two', 'old2@m021.test', 'x', 'ADMIN', 'PENDING')");
    }

    /** @return array<string, string> email => role */
    private function roles(): array
    {
        return $this->pdo()->query('SELECT email, role FROM users ORDER BY email')->fetchAll(\PDO::FETCH_KEY_PAIR);
    }

    /** @return array{string, ?string, string} role column type, its default, the check clause */
    private function shape(): array
    {
        $pdo = $this->pdo();
        $column = $pdo->query(
            "SELECT COLUMN_TYPE, COLUMN_DEFAULT FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'role'"
        )->fetch();
        $check = (string) $pdo->query(
            "SELECT CHECK_CLAUSE FROM information_schema.CHECK_CONSTRAINTS
             WHERE CONSTRAINT_SCHEMA = DATABASE() AND CONSTRAINT_NAME = 'chk_users_super_admin_flag'"
        )->fetchColumn();
        return [(string) $column['COLUMN_TYPE'], $column['COLUMN_DEFAULT'] === null ? null : (string) $column['COLUMN_DEFAULT'], $check];
    }

    private function lastLoginColumn(): ?string
    {
        $type = $this->pdo()->query(
            "SELECT COLUMN_TYPE FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'last_login_at'"
        )->fetchColumn();
        return $type === false ? null : (string) $type;
    }

    public function testConvertsOrdinaryAccountsOnceAndRunsTwice(): void
    {
        $fromSchema = $this->shape();
        $this->oldUsersTable();

        self::runSqlFile(dirname(__DIR__, 2) . self::FILE);
        self::assertSame([
            'old1@m021.test' => 'USER',
            'old2@m021.test' => 'USER',
            'superadmin@ecosync.local' => 'SUPER_ADMIN',
        ], $this->roles(), 'ordinary accounts become Users; the Super Admin stays');
        self::assertSame('datetime', $this->lastLoginColumn());

        // An Admin made after the first run must stay an Admin when the file runs again.
        $this->pdo()->exec("UPDATE users SET role = 'ADMIN' WHERE email = 'old1@m021.test'");
        self::runSqlFile(dirname(__DIR__, 2) . self::FILE);
        self::assertSame('ADMIN', $this->roles()['old1@m021.test'], 'the second run changes no account');
        self::assertSame('USER', $this->roles()['old2@m021.test']);
        self::assertSame($fromSchema, $this->shape(), 'the migrated table matches schema.sql');
        self::assertSame(3, (int) $this->pdo()->query('SELECT COUNT(*) FROM users')->fetchColumn(), 'no account lost');
    }

    public function testTheCheckStillAllowsOnlyOneSuperAdminShape(): void
    {
        $pdo = $this->pdo();
        $pdo->exec("INSERT INTO users (full_name, email, password_hash, status) VALUES ('Plain', 'plain@m021.test', 'x', 'PENDING')");
        self::assertSame('USER', $this->roles()['plain@m021.test'], 'a new account is a User unless told otherwise');
        foreach (["('Bad', 'bad1@m021.test', 'x', 'USER', 1, 'ACTIVE')", "('Bad', 'bad2@m021.test', 'x', 'SUPER_ADMIN', NULL, 'ACTIVE')"] as $row) {
            try {
                $pdo->exec("INSERT INTO users (full_name, email, password_hash, role, super_admin_flag, status) VALUES $row");
                self::fail("the check should refuse $row");
            } catch (\PDOException) {
                $this->addToAssertionCount(1);
            }
        }
    }
}
