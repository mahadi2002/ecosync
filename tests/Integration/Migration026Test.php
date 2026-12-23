<?php
declare(strict_types=1);

namespace Tests\Integration;

/** CR-006: migration 026 on an older database: user names for existing accounts, and safe to run twice. */
final class Migration026Test extends DatabaseTestCase
{
    public function testAddsTheColumnsNamesExistingAccountsAndRunsTwice(): void
    {
        $pdo = $this->pdo();
        $pdo->exec('DROP TABLE account_tokens');
        $pdo->exec('ALTER TABLE users DROP KEY uk_users_username, DROP COLUMN username, DROP COLUMN email_verified_at');
        $pdo->exec("INSERT INTO users (full_name, email, password_hash) VALUES ('A', 'same.name@one.test', 'x'), ('B', 'same.name@two.test', 'x'), ('C', 'x+y@three.test', 'x')");
        for ($run = 1; $run <= 2; $run++) {
            self::runSqlFile(dirname(__DIR__, 2) . '/database/migrations/026_account_recovery.sql');
            $names = $pdo->query("SELECT username FROM users WHERE full_name IN ('A', 'B', 'C') ORDER BY full_name")->fetchAll(\PDO::FETCH_COLUMN);
            self::assertSame(['same.name', null, null], $names, "run $run");
            self::assertSame(0, (int) $pdo->query('SELECT COUNT(*) FROM account_tokens')->fetchColumn());
        }
        $pdo->exec("DELETE FROM users WHERE full_name IN ('A', 'B', 'C')");
    }
}
