<?php
declare(strict_types=1);

namespace App\Mail;

use App\Env;
use Throwable;

/**
 * Sends through the server's own mail program (PHP mail(), which cPanel hosting provides).
 * MAIL_LOG=<file> in .env writes the messages to that file instead: for a developer's computer and tests.
 */
final class PhpMailer implements Mailer
{
    /** Names that can never receive mail: the seeded accounts use them. */
    private const NO_MAIL = '/\.(local|localhost|test|invalid|example)$/i';

    public function __construct(private readonly string $from, private readonly string $logFile = '')
    {
    }

    public static function fromEnv(): self
    {
        $host = (string) parse_url(self::appUrl(), PHP_URL_HOST);
        return new self(Env::get('MAIL_FROM') ?: "noreply@$host", self::logPath(Env::get('MAIL_LOG')));
    }

    /** A plain name lands in the repo folder. PHP works in the folder of the API file, so it used to land under public/, open to everybody. */
    public static function logPath(string $path): string
    {
        return $path === '' || preg_match('~^(/|\\\\|[A-Za-z]:)~', $path) === 1 ? $path : dirname(__DIR__, 2) . '/' . $path;
    }

    /** Where links in emails point. From configuration, never from the request's Host header, which anyone can forge. */
    public static function appUrl(): string
    {
        return rtrim(Env::get('APP_URL') ?: 'https://ecosync.mahadihasantanmay.com', '/');
    }

    /** Whether a message to this address leaves at all. It depends on the address and the settings only, never on an account. */
    public function canReach(string $to): bool
    {
        return $this->logFile !== '' || (preg_match(self::NO_MAIL, $to) !== 1 && filter_var($this->from, FILTER_VALIDATE_EMAIL) !== false);
    }

    /**
     * True when the mail program took the message. It never throws: a warning of mail() would otherwise become an
     * exception, and a page would answer 500 for something it had already done.
     */
    public function send(string $to, string $subject, string $text): bool
    {
        try {
            return $this->handOver($to, $subject, $text);
        } catch (Throwable $e) {
            error_log('EcoSync: an account email could not be sent: ' . $e->getMessage());
            return false;
        }
    }

    private function handOver(string $to, string $subject, string $text): bool
    {
        if (filter_var($to, FILTER_VALIDATE_EMAIL) === false) {
            return false;
        }
        if ($this->logFile !== '') {
            return file_put_contents($this->logFile, "To: $to\nSubject: $subject\n\n$text\n----\n", FILE_APPEND | LOCK_EX) !== false;
        }
        if (!$this->canReach($to)) {
            return false;
        }
        $sent = mail($to, $subject, str_replace("\n", "\r\n", $text), [
            'From' => "EcoSync <$this->from>",
            'MIME-Version' => '1.0',
            'Content-Type' => 'text/plain; charset=UTF-8',
            'Content-Transfer-Encoding' => '8bit',
            'Auto-Submitted' => 'auto-generated',
        ], '-f' . $this->from);
        if (!$sent) {
            error_log('EcoSync: an account email could not be handed to the mail program');
        }
        return $sent;
    }
}
