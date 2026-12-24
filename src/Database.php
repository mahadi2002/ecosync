<?php
declare(strict_types=1);

namespace App;

use PDO;
use PDOException;
use Throwable;

/** One PDO connection per request. Only Repositories use it. */
final class Database
{
    private static ?PDO $pdo = null;

    public static function connection(): PDO
    {
        if (self::$pdo === null) {
            $dsn = sprintf(
                'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
                Env::get('DB_HOST', '127.0.0.1'),
                Env::get('DB_PORT', '3306'),
                Env::get('DB_NAME', 'ecosync')
            );
            self::$pdo = new PDO($dsn, Env::get('DB_USER', 'root'), Env::get('DB_PASS'), [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                // Real prepared statements: values never become part of the SQL text.
                PDO::ATTR_EMULATE_PREPARES => false,
            ]);
            // Same clock in MySQL and PHP, so NOW() and date() agree.
            self::$pdo->exec("SET time_zone = '" . date('P') . "'");
        }
        return self::$pdo;
    }
    /** A new connection in place of the one that broke: for a script that runs for days (bin/mqtt-bridge.php). */
    public static function reconnect(): PDO
    {
        self::$pdo = null;
        return self::connection();
    }

    /**
     * True when the server, not the statement, was the problem: connection lost or refused, server restarting, too
     * many connections, or a deadlock or lock wait. The same statement can work a moment later.
     */
    public static function isAway(Throwable $e): bool
    {
        return $e instanceof PDOException
            && in_array((int) ($e->errorInfo[1] ?? $e->getCode()), [1040, 1053, 1205, 1213, 1927, 2002, 2003, 2006, 2013], true);
    }
}
