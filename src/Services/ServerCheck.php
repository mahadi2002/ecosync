<?php
declare(strict_types=1);

namespace App\Services;

use App\Database;
use App\Env;
use App\Mail\Mailer;
use App\Mail\PhpMailer;
use Closure;
use DateTimeImmutable;
use PDO;
use RuntimeException;
use Throwable;

/**
 * Tells the managers by email when the server has a problem (REPO-12), with no outside service. The cron jobs call it:
 * bin/sim-tick.php every minute (it looks every EVERY_MINUTES) and bin/backup-database.php once a night, so each job
 * also notices when the other has stopped. Each problem is mailed at most once a day. A mail says what kind of problem
 * it is and where to look, never what stands in a log, because a log can hold personal data.
 *
 * It cannot see a server that is down, or a host that runs no cron job at all: then nothing here runs.
 *
 * What was seen and told is kept in a file, because the database can be the thing that is broken. The managers'
 * addresses are kept there too, for that case only; the file is outside the web folder and readable by its owner only.
 */
final class ServerCheck
{
    public const EVERY_MINUTES = 10;
    public const CLOCK_MINUTES = 15;
    public const BACKUP_HOURS = 26;
    public const DISK_BYTES = 500 * 1024 * 1024;

    /**
     * @param Closure(): PDO $database
     * @param list<string> $logs the PHP error logs to watch
     */
    public function __construct(
        private readonly Closure $database,
        private readonly Mailer $mailer,
        private readonly string $stateFile,
        private readonly array $logs,
        private readonly string $backupFolder,
        private readonly float $diskFree,
    ) {
    }

    /** The check of this installation: its logs, its backup folder, and a small file in var/ next to public/. */
    public static function ofThisServer(): self
    {
        $app = dirname(__DIR__, 2);
        try {
            $backups = DatabaseBackup::defaultFolder(Env::get('BACKUP_DIR'), (string) getenv('HOME'));
        } catch (RuntimeException) {
            $backups = ''; // no home folder known: there is no backup either
        }
        return new self(Database::connection(...), PhpMailer::fromEnv(), "$app/var/server-check.json",
            ["$app/php-errors.log", "$app/sim-tick-errors.log"], $backups, (float) (@disk_free_space($app) ?: PHP_INT_MAX));
    }

    /**
     * @param bool $clockTicked the caller has just moved the clock (or found it paused) without an error
     * @param bool $now look now, not only every EVERY_MINUTES
     * @param array<string, string> $seen problems the caller has met itself: problem => one sentence for the mail
     * @return list<string> the problems mailed in this call
     */
    public function run(DateTimeImmutable $time, bool $clockTicked, bool $now = false, array $seen = []): array
    {
        $file = $this->open();
        if ($file === null) {
            fwrite(STDERR, $time->format('c') . " the server check cannot write its file: is the disk or the quota full?\n");
            return [];
        }
        try {
            $state = json_decode((string) stream_get_contents($file), true);
            $state = is_array($state) ? $state : [];
            $at = $time->getTimestamp();
            $state['clock'] = $clockTicked ? $at : ($state['clock'] ?? $at);
            $told = [];
            if ($now || $at - ($state['checked'] ?? 0) >= self::EVERY_MINUTES * 60) {
                $state['checked'] = $at;
                $told = $this->tell($seen + $this->problems($state, $at), $state, $time->format('Y-m-d'));
            }
            rewind($file);
            ftruncate($file, 0);
            fwrite($file, (string) json_encode($state));
            return $told;
        } finally {
            fclose($file);
        }
    }

    /** @return resource|null the state file, locked: two cron jobs may look at the same time */
    private function open()
    {
        $folder = dirname($this->stateFile);
        if (!is_dir($folder) && !@mkdir($folder, 0700, true)) {
            return null;
        }
        $old = umask(0077);
        $file = @fopen($this->stateFile, 'c+');
        umask($old);
        return $file !== false && flock($file, LOCK_EX) ? $file : null;
    }

    /**
     * @param array<string, mixed> $state
     * @return array<string, string> problem => one sentence for the mail
     */
    private function problems(array &$state, int $at): array
    {
        $found = [];
        try {
            $state['to'] = ManagerMail::recipients(($this->database)());
        } catch (Throwable) {
            $found['database'] = 'The app cannot reach its database, so nobody can sign in. Look at MySQL Databases in cPanel and at the DB_ lines of .env.';
        }
        if ($at - $state['clock'] > self::CLOCK_MINUTES * 60) {
            $found['clock'] = 'The job that moves the building clock (bin/sim-tick.php) has not worked for more than ' . self::CLOCK_MINUTES
                . ' minutes. Look at Cron Jobs in cPanel and at sim-tick-errors.log.';
        }
        $backup = DatabaseBackup::newest($this->backupFolder);
        if ($backup === null) {
            $found['backup'] = 'There is no database backup yet. Add the nightly job bin/backup-database.php to Cron Jobs in cPanel.';
        } elseif ($at - $backup > self::BACKUP_HOURS * 3600) {
            $found['backup'] = 'The last good database backup is ' . intdiv($at - $backup, 3600) . ' hours old. Look at backup.log and at Cron Jobs in cPanel.';
        }
        if ($this->diskFree < self::DISK_BYTES) {
            $found['disk'] = 'The disk has less than ' . intdiv(self::DISK_BYTES, 1024 * 1024) . ' MB free. Look at Disk Usage in cPanel.';
        }
        $errors = [];
        foreach ($this->logs as $log) {
            $count = $this->newErrors($log, $state);
            if ($count > 0) {
                $errors[] = "$count in " . basename($log);
            }
        }
        if ($errors !== []) {
            $found['errors'] = 'New errors in the logs since the last mail about them: ' . implode(', ', $errors) . '. Open the file in File Manager in cPanel.';
        }
        return $found;
    }

    /** @param array<string, mixed> $state */
    private function newErrors(string $log, array &$state): int
    {
        clearstatcache(true, $log);
        $size = is_file($log) ? (int) filesize($log) : 0;
        $from = $state['log'][basename($log)] ?? null;
        if ($from === null) {
            $state['log'][basename($log)] = $size; // what was there before the first look is not new
            return 0;
        }
        if ($size < $from) {
            $from = 0; // the file was emptied
            $state['log'][basename($log)] = 0;
        }
        // Entries start with "[24-Dec-2026 10:00:00 Asia/Dhaka]" or, from the cron jobs, "2026-12-24T10:00:00+06:00".
        $text = $size > $from ? (string) file_get_contents($log, false, null, $from, 1_000_000) : '';
        return (int) preg_match_all('/^(\[\d{2}-\w{3}-\d{4} |\d{4}-\d{2}-\d{2}T\d{2}:)/m', $text);
    }

    /**
     * @param array<string, string> $problems
     * @param array<string, mixed> $state
     * @return list<string>
     */
    private function tell(array $problems, array &$state, string $today): array
    {
        $new = array_filter($problems, static fn (string $key): bool => ($state['told'][$key] ?? '') !== $today, ARRAY_FILTER_USE_KEY);
        if ($new === []) {
            return [];
        }
        $text = "The EcoSync server check found:\n\n- " . implode("\n- ", $new)
            . "\n\nEach problem is mailed once a day while it lasts.\n\nYou get this email because you manage EcoSync accounts. Switch it off under My account:\n"
            . PhpMailer::appUrl() . "/account.html\n\nEcoSync\n";
        $sent = false;
        foreach ($state['to'] ?? [] as $email) {
            $sent = $this->mailer->send((string) $email, 'EcoSync server check: ' . implode(', ', array_keys($new)), $text) || $sent;
        }
        if (!$sent) {
            return []; // nobody to tell, or the mail program refused: the next look tries again
        }
        foreach (array_keys($new) as $key) {
            $state['told'][$key] = $today;
        }
        if (isset($new['errors'])) {
            foreach ($this->logs as $log) {
                clearstatcache(true, $log);
                $state['log'][basename($log)] = is_file($log) ? (int) filesize($log) : 0;
            }
        }
        return array_keys($new);
    }
}
