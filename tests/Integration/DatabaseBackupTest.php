<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Services\DatabaseBackup;
use DateTimeImmutable;
use PDO;
use RuntimeException;

/** REPO-4: a dump and a restore give every table back, row for row, and only the script's own old files are deleted. */
final class DatabaseBackupTest extends DatabaseTestCase
{
    private string $folder;

    protected function setUp(): void
    {
        parent::setUp();
        $this->folder = sys_get_temp_dir() . '/ecosync-backup-test-' . bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        foreach (glob($this->folder . '/*') ?: [] as $file) {
            unlink($file);
        }
        if (is_dir($this->folder)) {
            rmdir($this->folder);
        }
    }

    private static function connect(): PDO
    {
        return new PDO(sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', getenv('TEST_DB_HOST'), getenv('TEST_DB_PORT'), getenv('TEST_DB_NAME')),
            (string) getenv('TEST_DB_USER'), (string) getenv('TEST_DB_PASS'), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    }

    /** @return array<string, string> table => "rows checksum" */
    private static function fingerprint(PDO $pdo): array
    {
        $out = [];
        foreach ($pdo->query("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() ORDER BY 1")->fetchAll(PDO::FETCH_COLUMN) as $t) {
            $out[$t] = $pdo->query("SELECT COUNT(*) FROM `$t`")->fetchColumn() . ' ' . $pdo->query("CHECKSUM TABLE `$t` EXTENDED")->fetchColumn(1)
                . ' ' . md5((string) preg_replace('/ AUTO_INCREMENT=\d+/', '', (string) $pdo->query("SHOW CREATE TABLE `$t`")->fetchColumn(1)));
        }
        return $out;
    }

    public function testADumpAndARestoreGiveTheSameDatabase(): void
    {
        $pdo = self::connect();
        $pdo->prepare('INSERT INTO settings (setting_key, setting_value, description) VALUES (?, ?, ?)')
            ->execute(['backup_test', "it's; \"a\" \\ test\n-- not a comment", "\u{09AC}\u{09BE}\u{0982}\u{09B2}\u{09BE} \u{1F50C}\0 end"]);
        $device = (int) $pdo->query('SELECT MIN(id) FROM devices')->fetchColumn();
        $pdo->exec("INSERT INTO energy_readings (device_id, watts, sim_time) SELECT $device, seq / 7, '2026-01-01 00:00:00' + INTERVAL seq SECOND FROM seq_1_to_20000"); // several INSERTs
        $before = self::fingerprint($pdo);

        $made = (new DatabaseBackup(self::connect(), $this->folder))->run(new DateTimeImmutable('2026-12-24 03:30:00'));
        self::assertSame($this->folder . '/ecosync-2026-12-24_033000.sql.gz', $made['file']);
        self::assertSame(count($before), $made['tables']);
        self::assertSame([], glob($this->folder . '/*.part'));

        $pdo->exec("DELETE FROM energy_readings; DELETE FROM settings; UPDATE devices SET name = CONCAT('x', id)");
        self::assertNotSame($before, self::fingerprint($pdo = self::connect()));
        $restore = self::connect();
        $restore->exec((string) gzdecode((string) file_get_contents($made['file'])));
        $restore = null;
        self::assertSame($before, self::fingerprint(self::connect()), 'rows, checksum and definition of every table');

        $pdo = self::connect();
        $pdo->exec("DELETE FROM energy_readings; DELETE FROM settings WHERE setting_key = 'backup_test'");
    }

    public function testOnlyItsOwnOldFilesAreDeleted(): void
    {
        mkdir($this->folder);
        $keep = ['ecosync-2026-12-10_033000.sql.gz', 'ecosync-2026-01-01.sql.gz', 'my-ecosync-2026-01-01_033000.sql.gz', 'photo.jpg', 'ecosync-2026-01-01_033000.sql.gz.bak'];
        $gone = ['ecosync-2026-12-09_033000.sql.gz', 'ecosync-2026-01-01_033000.sql.gz.part'];
        foreach ([...$keep, ...$gone] as $name) {
            touch("$this->folder/$name");
        }
        $made = (new DatabaseBackup(self::connect(), $this->folder))->run(new DateTimeImmutable('2026-12-24 03:30:00'));
        self::assertSame(2, $made['deleted']);
        self::assertEqualsCanonicalizing([...$keep, basename($made['file'])], array_values(array_diff(scandir($this->folder), ['.', '..'])));
    }

    public function testAnythingItCannotCopyStopsItAndDeletesNothing(): void
    {
        mkdir($this->folder);
        touch($this->folder . '/ecosync-2026-01-01_033000.sql.gz');
        $pdo = $this->pdo();
        $pdo->exec('CREATE TABLE backup_blob (b BLOB)');
        try {
            (new DatabaseBackup(self::connect(), $this->folder))->run(new DateTimeImmutable('2026-12-24 03:30:00'));
            self::fail('a column it cannot copy was accepted');
        } catch (RuntimeException $e) {
            self::assertStringContainsString('cannot copy', $e->getMessage());
        } finally {
            $pdo->exec('DROP TABLE backup_blob');
        }
        self::assertFileExists($this->folder . '/ecosync-2026-01-01_033000.sql.gz');
        self::assertFileDoesNotExist($this->folder . '/ecosync-2026-12-24_033000.sql.gz');
    }

    public function testNeverInsideTheWebFolder(): void
    {
        $this->expectExceptionMessage('inside a web folder');
        (new DatabaseBackup(self::connect(), dirname(__DIR__, 2) . '/public'))->run(new DateTimeImmutable());
    }
}
