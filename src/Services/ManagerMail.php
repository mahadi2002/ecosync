<?php
declare(strict_types=1);

namespace App\Services;

use App\Mail\Mailer;
use App\Mail\PhpMailer;
use App\Models\User;
use PDO;
use Throwable;

/**
 * Emails the Super Admin and Admins when an account opens, when one waits for them, and when somebody reports a problem,
 * so nobody waits for them to open the account panel. Only to a confirmed address, and only to a manager who has not switched it off (My account).
 * The bell counts everything, so after PER_HOUR of one kind in an hour the emails pause: nobody can flood an inbox by
 * signing up again and again. A mail that fails never stops the sign-up or the report.
 */
final class ManagerMail
{
    public const PER_HOUR = 10;

    public function __construct(private readonly PDO $pdo, private readonly Mailer $mailer)
    {
    }

    /** An account that no email can reach: only a manager can open it. */
    public function newSignup(User $user): void
    {
        if ($user->status !== User::PENDING) {
            return; // the first Super Admin
        }
        $this->tell('users', "New EcoSync account waiting: {$user->fullName}",
            "{$user->fullName} ({$user->email}) signed up and is waiting for approval.\n\nApprove or reject the account here:\n"
            . PhpMailer::appUrl() . '/users.html#approvals');
    }

    /** The person confirmed their email: nothing to do, only to know. */
    public function newAccount(User $user): void
    {
        $this->tell('users', "New EcoSync account: {$user->fullName}",
            "{$user->fullName} ({$user->email}) confirmed the email address and can use EcoSync now. There is nothing to do.\n\nSee the accounts here:\n"
            . PhpMailer::appUrl() . '/users.html#accounts');
    }

    /** The subject only: the message may hold private details, so it is read in the account panel. */
    public function newReport(User $from, string $subject): void
    {
        $subject = (string) preg_replace('/\s+/u', ' ', $subject); // a line of its own could pass for one of ours
        $subject = (string) preg_replace('~\S*(?:://|www\.)\S*~iu', '(link)', $subject); // EcoSync's own mail carries nobody else's link
        $this->tell('problem_reports', "EcoSync problem report: $subject",
            "{$from->fullName} ({$from->email}) reported a problem: $subject\n\nRead it and answer here:\n"
            . PhpMailer::appUrl() . '/users.html#reports');
    }

    /** @param 'users'|'problem_reports' $table where the new thing was just saved */
    private function tell(string $table, string $subject, string $text): void
    {
        try {
            $recent = (int) $this->pdo->query("SELECT COUNT(*) FROM $table WHERE created_at > NOW() - INTERVAL 1 HOUR")->fetchColumn();
            if ($recent > self::PER_HOUR) {
                return;
            }
            if ($recent === self::PER_HOUR) {
                $text .= "\n\nMany came in during the last hour, so the next ones are only counted in the bell for now.";
            }
            $text .= "\n\nYou get this email because you manage EcoSync accounts. Switch it off under My account:\n"
                . PhpMailer::appUrl() . "/account.html\n\nEcoSync\n";
            foreach (self::recipients($this->pdo) as $email) {
                $this->mailer->send($email, self::header($subject), $text);
            }
        } catch (Throwable $e) {
            error_log('EcoSync: the managers could not be emailed: ' . $e->getMessage());
        }
    }

    /** @return list<string> the managers who confirmed their address and want these emails */
    public static function recipients(PDO $pdo): array
    {
        return array_map(strval(...), $pdo->query("SELECT email FROM users WHERE role IN ('SUPER_ADMIN', 'ADMIN') AND status = 'ACTIVE'
            AND notify_email = 1 AND email_verified_at IS NOT NULL ORDER BY id LIMIT 20")->fetchAll(PDO::FETCH_COLUMN));
    }

    /** One line, and encoded when it is not plain ASCII, as a mail header must be. */
    private static function header(string $text): string
    {
        $line = mb_strimwidth(trim((string) preg_replace('/\s+/u', ' ', $text)), 0, 120, '...', 'UTF-8');
        return preg_match('/^[\x20-\x7E]*$/', $line) === 1 ? $line : mb_encode_mimeheader($line, 'UTF-8', 'B', "\r\n");
    }
}
