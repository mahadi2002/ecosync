<?php
declare(strict_types=1);

namespace Tests\Integration;

use PHPUnit\Framework\TestCase;

/** REPO-12: when the database is down, the minute job still runs the server check, which mails the managers. */
final class SimTickWithoutDatabaseTest extends TestCase
{
    public function testTheJobReportsTheDatabaseInsteadOfDying(): void
    {
        $folder = sys_get_temp_dir() . '/ecosync-tick-test-' . bin2hex(random_bytes(4));
        mkdir($folder);
        file_put_contents("$folder/.env", "APP_MODE=simulation\nDB_HOST=127.0.0.1\nDB_PORT=1\nDB_NAME=none\nDB_USER=none\nDB_PASS=none\nMAIL_LOG=$folder/mail.log\nBACKUP_DIR=$folder\n");
        file_put_contents("$folder/prepend.php", '<?php require ' . var_export(dirname(__DIR__, 2) . '/src/Env.php', true) . "; App\\Env::load(__DIR__ . '/.env');");
        $state = dirname(__DIR__, 2) . '/var/server-check.json'; // the real check of this folder keeps its own notes
        $before = is_file($state) ? (string) file_get_contents($state) : null;
        $job = proc_open([PHP_BINARY, ...(php_ini_loaded_file() ? ['-c', php_ini_loaded_file()] : []), '-d', "auto_prepend_file=$folder/prepend.php", dirname(__DIR__, 2) . '/bin/sim-tick.php'],
            [1 => ['file', "$folder/out", 'w'], 2 => ['file', "$folder/err", 'w']], $pipes);
        self::assertIsResource($job);
        $exit = proc_close($job);
        if ($before !== null) {
            file_put_contents($state, $before);
        } elseif (is_file($state)) {
            unlink($state);
        }
        $said = file_get_contents("$folder/out") . file_get_contents("$folder/err");
        array_map(unlink(...), array_filter([...(glob("$folder/*") ?: []), "$folder/.env"], is_file(...)));
        rmdir($folder);

        if (str_contains($said, 'still running')) {
            self::markTestSkipped('bin/sim-tick.php of this folder is running at this moment.');
        }
        self::assertStringNotContainsString('Uncaught', $said);
        self::assertStringContainsString('the database cannot be reached', $said);
        self::assertSame(1, $exit);
    }
}
