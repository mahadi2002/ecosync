<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Mail\Mailer;
use App\Services\ServerCheck;
use DateTimeImmutable;
use PDOException;

/** REPO-12: the managers are told about each problem once a day, with nothing private in the mail. */
final class ServerCheckTest extends DatabaseTestCase
{
    private string $folder;
    /** @var object{mails: list<array{string, string, string}>}&Mailer */
    private object $mailer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->folder = sys_get_temp_dir() . '/ecosync-check-test-' . bin2hex(random_bytes(4));
        mkdir($this->folder);
        touch($this->folder . '/ecosync-2026-12-24_033000.sql.gz', strtotime('2026-12-24 03:30:00'));
        file_put_contents($this->folder . '/php-errors.log', "[23-Dec-2026 10:00:00 Asia/Dhaka] an old error\n");
        $this->mailer = new class implements Mailer {
            /** @var list<array{string, string, string}> */
            public array $mails = [];
            public bool $works = true;

            public function send(string $to, string $subject, string $text): bool
            {
                if ($this->works) {
                    $this->mails[] = [$to, $subject, $text];
                }
                return $this->works;
            }
        };
        $pdo = $this->pdo();
        $pdo->exec("DELETE FROM users WHERE email LIKE '%@check.example.com'");
        $pdo->exec("INSERT INTO users (full_name, email, password_hash, role, status, notify_email, email_verified_at) VALUES
            ('Wants It', 'wants@check.example.com', 'x', 'ADMIN', 'ACTIVE', 1, NOW()),
            ('Switched Off', 'off@check.example.com', 'x', 'ADMIN', 'ACTIVE', 0, NOW()),
            ('Not Confirmed', 'new@check.example.com', 'x', 'ADMIN', 'ACTIVE', 1, NULL),
            ('A User', 'user@check.example.com', 'x', 'USER', 'ACTIVE', 1, NOW())");
    }

    protected function tearDown(): void
    {
        $this->pdo()->exec("DELETE FROM users WHERE email LIKE '%@check.example.com'");
        array_map('unlink', glob($this->folder . '/*') ?: []);
        rmdir($this->folder);
    }

    private function check(string $time, bool $ticked = true, bool $dbWorks = true, float $free = 9e9): array
    {
        return (new ServerCheck(
            fn () => $dbWorks ? $this->pdo() : throw new PDOException("Access denied for user 'secret_name'"),
            $this->mailer, $this->folder . '/state.json', [$this->folder . '/php-errors.log'], $this->folder, $free,
        ))->run(new DateTimeImmutable($time), $ticked);
    }

    public function testAHealthyServerSendsNothingAndLooksEveryTenMinutes(): void
    {
        self::assertSame([], $this->check('2026-12-24 10:00:00'));
        self::assertSame([], $this->check('2026-12-24 10:05:00', free: 1.0), 'not looked yet');
        self::assertSame(['disk'], $this->check('2026-12-24 10:10:00', free: 1.0));
        self::assertSame(['wants@check.example.com'], array_column($this->mailer->mails, 0), 'only who confirmed and wants it');
    }

    public function testNewErrorsAreToldOnceADayWithoutTheirText(): void
    {
        $this->check('2026-12-24 10:00:00');
        file_put_contents($this->folder . '/php-errors.log', "[24-Dec-2026 10:01:00 Asia/Dhaka] PDOException: rahim@example.com\n#0 a line of its trace\n", FILE_APPEND);
        self::assertSame(['errors'], $this->check('2026-12-24 10:10:00'));
        self::assertStringContainsString('1 in php-errors.log', $this->mailer->mails[0][2]);
        self::assertStringNotContainsString('rahim', $this->mailer->mails[0][2]);
        file_put_contents($this->folder . '/php-errors.log', "[24-Dec-2026 11:00:00 Asia/Dhaka] another\n[24-Dec-2026 11:01:00 Asia/Dhaka] one more\n", FILE_APPEND);
        self::assertSame([], $this->check('2026-12-24 12:00:00'));
        self::assertSame(['errors'], $this->check('2026-12-25 00:00:00'));
        self::assertStringContainsString('2 in php-errors.log', $this->mailer->mails[1][2]);
        self::assertSame(['backup'], $this->check('2026-12-26 08:00:00'), 'no new error, but the backup of the 24th is old now');
    }

    public function testADatabaseThatIsDownIsToldToTheLastKnownManagers(): void
    {
        $this->check('2026-12-24 10:00:00');
        self::assertSame(['database'], $this->check('2026-12-24 10:10:00', dbWorks: false));
        self::assertSame('wants@check.example.com', $this->mailer->mails[0][0]);
        self::assertStringNotContainsString('secret_name', $this->mailer->mails[0][2]);
        self::assertSame([], $this->check('2026-12-24 10:20:00', dbWorks: false));
    }

    public function testAStoppedClockAndAMailThatFailedIsTriedAgain(): void
    {
        $this->check('2026-12-24 10:00:00');
        self::assertSame([], $this->check('2026-12-24 10:10:00', ticked: false));
        $this->mailer->works = false;
        self::assertSame([], $this->check('2026-12-24 10:20:00', ticked: false));
        $this->mailer->works = true;
        self::assertSame(['clock'], $this->check('2026-12-24 10:30:00', ticked: false));
    }

    public function testNoBackupAtAll(): void
    {
        unlink($this->folder . '/ecosync-2026-12-24_033000.sql.gz');
        self::assertSame(['backup'], $this->check('2026-12-24 10:00:00'));
    }
}
