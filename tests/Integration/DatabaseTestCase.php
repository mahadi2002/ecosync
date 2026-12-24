<?php
declare(strict_types=1);

namespace Tests\Integration;

use PDO;
use PDOException;
use PHPUnit\Framework\TestCase;

/**
 * Base for tests that need MySQL/MariaDB. Each test class starts from a fresh
 * schema.sql + seed.sql in the TEST database (phpunit.xml, default ecosync_test).
 * Without a reachable test database the tests are skipped, unless TEST_DB_REQUIRED=1.
 */
abstract class DatabaseTestCase extends TestCase
{
    protected static ?PDO $pdo = null;

    public static function setUpBeforeClass(): void
    {
        $name = (string) getenv('TEST_DB_NAME');
        if ($name === '' || $name === 'ecosync') {
            self::fail('TEST_DB_NAME must be a separate test database, not "ecosync"');
        }
        try {
            self::$pdo = new PDO(
                sprintf('mysql:host=%s;port=%s;charset=utf8mb4', getenv('TEST_DB_HOST'), getenv('TEST_DB_PORT')),
                (string) getenv('TEST_DB_USER'),
                (string) getenv('TEST_DB_PASS'),
                [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES => false,
                ]
            );
        } catch (PDOException $e) {
            self::$pdo = null;
            if (getenv('TEST_DB_REQUIRED') === '1') {
                self::fail('Test database not reachable: ' . $e->getMessage());
            }
            self::markTestSkipped('No test database (' . $e->getMessage() . '). See tests/README.md');
        }
        $quoted = '`' . str_replace('`', '``', $name) . '`';
        self::$pdo->exec("DROP DATABASE IF EXISTS $quoted");
        self::$pdo->exec("CREATE DATABASE $quoted CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        self::$pdo->exec("USE $quoted");
        self::$pdo->exec("SET time_zone = '" . date('P') . "'");
        $root = dirname(__DIR__, 2);
        self::runSqlFile($root . '/database/schema.sql');
        self::runSqlFile($root . '/database/seed.sql');
    }

    public static function tearDownAfterClass(): void
    {
        self::$pdo = null;
    }

    protected function pdo(): PDO
    {
        if (self::$pdo === null) {
            self::markTestSkipped('No test database');
        }
        return self::$pdo;
    }

    /** Adds the readings up per hour again, as the app does when it writes them: for tests that insert or delete readings themselves. */
    protected function rollUpReadings(): void
    {
        $this->pdo()->exec('DELETE FROM device_energy_hours');
        $hours = new \App\Repositories\EnergyHoursRepository($this->pdo());
        foreach ($this->pdo()->query("SELECT DISTINCT DATE_FORMAT(sim_time, '%Y-%m-%d %H:00:00') FROM energy_readings")->fetchAll(PDO::FETCH_COLUMN) as $hour) {
            $hours->rollUp((string) $hour, (string) $hour);
        }
    }

    /** Runs a .sql file one statement at a time. Statements end with ";" at the end of a line. */
    protected static function runSqlFile(string $file): void
    {
        $lines = array_filter(
            explode("\n", str_replace("\r\n", "\n", (string) file_get_contents($file))),
            static fn (string $line): bool => !str_starts_with(ltrim($line), '--')
        );
        foreach (preg_split('/;\s*$/m', implode("\n", $lines)) ?: [] as $statement) {
            if (trim($statement) !== '') {
                self::$pdo->exec($statement);
            }
        }
    }
}
