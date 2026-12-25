<?php
declare(strict_types=1);

// The nightly database backup on shared hosting (REPO-4, docs/deploy-cpanel.md, "Backups"). Run it from cron:
//   30 3 * * * php /home/<you>/ecosync-app/bin/backup-database.php >> /home/<you>/ecosync-app/backup.log 2>&1
// Writes ~/ecosync-backups/ecosync-<date>_<time>.sql.gz (another folder: BACKUP_DIR in .env), checks it, and deletes
// its own backups older than 14 days. The database settings come from .env; the password is never printed and never
// stands in a command. Ends with code 1 and mails the managers when the backup failed.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/../src/bootstrap.php';

use App\AppMode;
use App\Database;
use App\Env;
use App\Services\DatabaseBackup;
use App\Services\ServerCheck;

$seen = [];
try {
    $made = (new DatabaseBackup(Database::connection(), DatabaseBackup::defaultFolder(Env::get('BACKUP_DIR'), (string) getenv('HOME'))))
        ->run(new DateTimeImmutable());
    printf("%s backup ok: %s, %d tables, %d rows, %.1f MB, %d old deleted\n",
        date('c'), basename($made['file']), $made['tables'], $made['rows'], $made['bytes'] / 1048576, $made['deleted']);
} catch (Throwable $e) {
    fwrite(STDERR, date('c') . ' BACKUP FAILED: ' . $e->getMessage() . "\n");
    $seen = ['backup' => 'The nightly database backup failed. The reason is in backup.log.'];
}
try {
    // The clock's job runs every minute, so one that has stopped is noticed here. In live mode it does not run at all.
    ServerCheck::ofThisServer()->run(new DateTimeImmutable(), AppMode::isLive(), true, $seen);
} catch (Throwable $e) {
    fwrite(STDERR, date('c') . ' server check failed: ' . $e->getMessage() . "\n");
}
exit($seen === [] ? 0 : 1);
