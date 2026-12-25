<?php
declare(strict_types=1);

namespace App\Services;

use DateTimeImmutable;
use PDO;
use RuntimeException;

/**
 * The nightly database backup on shared hosting (REPO-4), written by PHP itself: a cPanel plan may have neither
 * mysqldump nor exec(), and this way no password ever stands in a process list. One consistent snapshot of every table
 * goes into a gzip file that phpMyAdmin, cPanel's Backup page or the mysql program can import. The file is read back
 * and compared with what was written before it gets its name. Then this script's own files older than KEEP_DAYS go;
 * nothing else in the folder is ever touched.
 */
final class DatabaseBackup
{
    public const KEEP_DAYS = 14;
    /** The names this class gives its files, and the only names it deletes. */
    public const NAME = '/^ecosync-(\d{4}-\d{2}-\d{2})_\d{6}\.sql\.gz(\.part)?$/D';
    private const INSERT_BYTES = 500_000; // well under MySQL's smallest usual max_allowed_packet
    /** Types whose text form is not exact, or not text at all. The schema has none; a new one must be thought about here. */
    private const NOT_EXACT = "'float','double','bit','binary','varbinary','tinyblob','blob','mediumblob','longblob','geometry'";

    public function __construct(private readonly PDO $pdo, private readonly string $folder)
    {
    }

    /** ~/ecosync-backups, or BACKUP_DIR from .env. */
    public static function defaultFolder(string $configured, string $home): string
    {
        if ($configured !== '') {
            return rtrim($configured, '/\\');
        }
        if ($home === '') {
            throw new RuntimeException('The home folder is not known: set BACKUP_DIR in .env');
        }
        return rtrim($home, '/\\') . '/ecosync-backups';
    }

    /** @return array{file: string, tables: int, rows: int, bytes: int, deleted: int} */
    public function run(DateTimeImmutable $now): array
    {
        $this->prepareFolder();
        $file = $this->folder . '/ecosync-' . $now->format('Y-m-d_His') . '.sql.gz';
        [$tables, $rows, $hash] = $this->write("$file.part");
        self::verify("$file.part", $hash);
        if (!rename("$file.part", $file)) {
            throw new RuntimeException('The finished backup could not be given its name');
        }
        return ['file' => $file, 'tables' => $tables, 'rows' => $rows, 'bytes' => (int) filesize($file), 'deleted' => $this->deleteOld($now)];
    }

    /** When the newest finished backup in the folder was made, null without one. */
    public static function newest(string $folder): ?int
    {
        $times = [];
        foreach (is_dir($folder) ? (scandir($folder) ?: []) : [] as $name) {
            if (preg_match(self::NAME, $name) === 1 && !str_ends_with($name, '.part')) {
                $times[] = (int) filemtime("$folder/$name");
            }
        }
        return $times === [] ? null : max($times);
    }

    private function prepareFolder(): void
    {
        if (!is_dir($this->folder) && !@mkdir($this->folder, 0700, true)) {
            throw new RuntimeException('The backup folder could not be made');
        }
        $real = str_replace('\\', '/', (string) realpath($this->folder)) . '/';
        $public = str_replace('\\', '/', (string) realpath(dirname(__DIR__, 2) . '/public')) . '/';
        if (str_starts_with($real, $public) || preg_match('~/(public_html|www|htdocs)/~', $real) === 1) {
            throw new RuntimeException('The backup folder is inside a web folder, where anyone could download it');
        }
        if (!is_writable($this->folder)) {
            throw new RuntimeException('The backup folder cannot be written');
        }
    }

    /** @return array{0: int, 1: int, 2: string} tables, rows and the SHA-256 of the uncompressed text */
    private function write(string $file): array
    {
        $old = umask(0077); // the file holds names, emails and password hashes: the owner only
        $gz = @gzopen($file, 'wb6');
        umask($old);
        if ($gz === false) {
            throw new RuntimeException('The backup file could not be opened');
        }
        $hash = hash_init('sha256');
        $put = static function (string $text) use ($gz, $hash): void {
            if (gzwrite($gz, $text) !== strlen($text)) {
                throw new RuntimeException('The backup could not be written: is the disk or the quota full?');
            }
            hash_update($hash, $text);
        };
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->pdo->setAttribute(PDO::ATTR_STRINGIFY_FETCHES, true); // decimals and big numbers exactly as stored
        $this->pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, true);
        $this->pdo->exec("SET SESSION sql_mode = '', time_zone = '+00:00'");
        $this->pdo->exec('SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ');
        $this->pdo->exec('START TRANSACTION WITH CONSISTENT SNAPSHOT, READ ONLY');
        try {
            $tables = $this->tables();
            $put("-- EcoSync database backup\nSET NAMES utf8mb4;\nSET time_zone = '+00:00';\nSET sql_mode = 'NO_AUTO_VALUE_ON_ZERO';\nSET FOREIGN_KEY_CHECKS = 0;\nSET UNIQUE_CHECKS = 0;\n");
            $rows = 0;
            foreach ($tables as $table) {
                $rows += $this->table($table, $put);
            }
            $put("\nSET UNIQUE_CHECKS = 1;\nSET FOREIGN_KEY_CHECKS = 1;\n-- complete: " . count($tables) . " tables, $rows rows\n");
        } finally {
            $this->pdo->exec('ROLLBACK');
            $closed = gzclose($gz);
        }
        if (!$closed) {
            throw new RuntimeException('The backup could not be finished: is the disk or the quota full?');
        }
        return [count($tables), $rows, hash_final($hash)];
    }

    /** @return list<string> every table; refuses a database with something this copy would leave out */
    private function tables(): array
    {
        $left = (int) $this->pdo->query("SELECT
            (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE <> 'BASE TABLE')
            + (SELECT COUNT(*) FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = DATABASE())
            + (SELECT COUNT(*) FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA = DATABASE())
            + (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()
               AND (DATA_TYPE IN (" . self::NOT_EXACT . ") OR EXTRA LIKE '%GENERATED%'))")->fetchColumn();
        if ($left > 0) {
            throw new RuntimeException('The database has a view, trigger, routine or column type this backup cannot copy');
        }
        $tables = $this->pdo->query("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() ORDER BY TABLE_NAME")
            ->fetchAll(PDO::FETCH_COLUMN);
        if ($tables === []) {
            throw new RuntimeException('The database has no tables');
        }
        return array_map(strval(...), $tables);
    }

    /** @param \Closure(string): void $put */
    private function table(string $table, \Closure $put): int
    {
        $name = '`' . str_replace('`', '``', $table) . '`';
        $create = $this->pdo->query("SHOW CREATE TABLE $name")->fetch(PDO::FETCH_NUM);
        $expected = (int) $this->pdo->query("SELECT COUNT(*) FROM $name")->fetchColumn();
        $put("\nDROP TABLE IF EXISTS $name;\n{$create[1]};\n");
        $buffered = defined('Pdo\Mysql::ATTR_USE_BUFFERED_QUERY') ? constant('Pdo\Mysql::ATTR_USE_BUFFERED_QUERY') : PDO::MYSQL_ATTR_USE_BUFFERED_QUERY;
        $this->pdo->setAttribute($buffered, false); // one row at a time: the readings do not fit in memory
        try {
            $select = $this->pdo->query("SELECT * FROM $name");
            $rows = 0;
            $values = '';
            while (($row = $select->fetch(PDO::FETCH_NUM)) !== false) {
                $rows++;
                $values .= ($values === '' ? '(' : ",\n(")
                    . implode(',', array_map(fn ($v): string => $v === null ? 'NULL' : $this->pdo->quote((string) $v), $row)) . ')';
                if (strlen($values) > self::INSERT_BYTES) {
                    $put("INSERT INTO $name VALUES\n$values;\n");
                    $values = '';
                }
            }
            $select->closeCursor();
        } finally {
            $this->pdo->setAttribute($buffered, true);
        }
        if ($values !== '') {
            $put("INSERT INTO $name VALUES\n$values;\n");
        }
        if ($rows !== $expected) {
            throw new RuntimeException("The table $table gave $rows of its $expected rows");
        }
        return $rows;
    }

    /** Reads the file back from the disk: the same text, to the last line. */
    private static function verify(string $file, string $hash): void
    {
        $gz = gzopen($file, 'rb');
        $read = hash_init('sha256');
        while ($gz !== false && !gzeof($gz)) {
            $part = gzread($gz, 1 << 20);
            if ($part === false || $part === '') {
                break;
            }
            hash_update($read, $part);
        }
        if ($gz !== false) {
            gzclose($gz);
        }
        if (hash_final($read) !== $hash) {
            throw new RuntimeException('The backup file is not complete');
        }
    }

    /** Only after a good new backup, and only by the date in this class's own file names. */
    private function deleteOld(DateTimeImmutable $now): int
    {
        $oldest = $now->modify('-' . self::KEEP_DAYS . ' days')->format('Y-m-d');
        $deleted = 0;
        foreach (scandir($this->folder) ?: [] as $name) {
            $path = "$this->folder/$name";
            if (preg_match(self::NAME, $name, $m) === 1 && $m[1] < $oldest && is_file($path) && !is_link($path) && unlink($path)) {
                $deleted++;
            }
        }
        return $deleted;
    }
}
