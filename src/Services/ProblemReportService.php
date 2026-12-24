<?php
declare(strict_types=1);

namespace App\Services;

use App\Exceptions\ConflictException;
use App\Exceptions\ForbiddenException;
use App\Exceptions\NotFoundException;
use App\Exceptions\TooManyRequestsException;
use App\Exceptions\ValidationException;
use App\Models\User;
use App\Repositories\AccountEventRepository;
use App\Repositories\ProblemReportRepository;
use DateTimeImmutable;

/**
 * "Report a problem" (CR-002). A User (not the demo account) sends a short plain-text report; it never carries a
 * Space's contents. The Super Admin sees every report, an Admin the reports of User accounts. A manager marks a report
 * resolved or open again and may leave a reply the User reads under "Your reports". Each of those is written to the
 * audit trail (account_events). At most 5 reports per account per hour.
 */
final class ProblemReportService
{
    public const SUBJECT_MAX = 120;
    public const MESSAGE_MAX = 2000;
    public const PER_HOUR = 5;
    public const STATUSES = ['OPEN', 'RESOLVED'];

    public function __construct(
        private readonly ProblemReportRepository $reports,
        private readonly AccountEventRepository $events,
    ) {
    }

    /**
     * @param array<string, mixed> $input {subject, message}
     * @return array<string, mixed> the new report
     */
    public function create(array $input, User $user, ?DateTimeImmutable $now = null): array
    {
        if ($user->role !== User::USER || !$user->isActive()) {
            throw new ForbiddenException('Only a User account can report a problem here');
        }
        if (DemoAccountService::isDemo($user)) {
            throw new ForbiddenException('The demo account cannot send reports. Sign up to report a problem');
        }
        $subject = self::text($input, 'subject', 'Subject', self::SUBJECT_MAX);
        $message = self::text($input, 'message', 'Message', self::MESSAGE_MAX);
        $since = ($now ?? new DateTimeImmutable())->modify('-1 hour')->format('Y-m-d H:i:s');
        if ($this->reports->countSince($user->id, $since) >= self::PER_HOUR) {
            throw new TooManyRequestsException('You sent ' . self::PER_HOUR . ' reports in the last hour. Try again later', 3600);
        }
        return $this->reports->find($this->reports->create($user->id, $subject, $message)) ?? [];
    }

    /** @return list<array<string, mixed>> the User's own reports, newest first */
    public function mine(User $user): array
    {
        if ($user->role !== User::USER) {
            throw new ForbiddenException();
        }
        return array_map(self::forOwner(...), $this->reports->byUser($user->id));
    }

    public function markRead(User $user): void
    {
        if ($user->role !== User::USER) {
            throw new ForbiddenException();
        }
        $this->reports->markRead($user->id);
    }

    /**
     * What a manager sees: the Super Admin every report, an Admin those from User accounts.
     *
     * @return list<array<string, mixed>>
     */
    public function list(User $manager, mixed $status = null): array
    {
        if (!$manager->isAccountManager()) {
            throw new ForbiddenException();
        }
        if ($status !== null && $status !== '' && $status !== 'ALL' && !in_array($status, self::STATUSES, true)) {
            throw new ValidationException('status must be OPEN, RESOLVED or ALL');
        }
        $filter = in_array($status, self::STATUSES, true) ? (string) $status : null;
        return $this->reports->list($filter, !$manager->isSuperAdmin());
    }

    public function countOpen(User $manager): int
    {
        return $manager->isAccountManager() ? $this->reports->countOpen(!$manager->isSuperAdmin()) : 0;
    }

    /**
     * Changes the status and/or the reply. Asking for the status it already has changes nothing (a double click
     * is harmless) and records no event. A reply is saved only over the one the manager saw (seen_reply; left out: none),
     * so two managers who answer one report never replace each other's words unread.
     *
     * @param array<string, mixed> $input {status?: OPEN|RESOLVED, reply?: string, seen_reply?: string|null}
     * @return array<string, mixed> the report after the change
     */
    public function update(int $id, array $input, User $manager): array
    {
        if (!$manager->isAccountManager()) {
            throw new ForbiddenException();
        }
        $report = $this->reports->find($id) ?? throw new NotFoundException('There is no report with this id');
        if (!$manager->isSuperAdmin() && $report['user_role'] !== User::USER) {
            throw new NotFoundException('There is no report with this id'); // an Admin sees User accounts' reports only
        }
        if (!array_key_exists('status', $input) && !array_key_exists('reply', $input)) {
            throw new ValidationException('Send status, reply or both');
        }
        if (array_key_exists('reply', $input)) {
            $reply = self::text($input, 'reply', 'Reply', self::MESSAGE_MAX);
            if ($reply !== $report['reply']) {
                $seen = $input['seen_reply'] ?? null;
                if (!$this->reports->setReply($id, $reply, $manager->id, is_string($seen) ? $seen : null)) {
                    $who = ($this->reports->find($id) ?? $report)['replied_by'] ?? 'Another manager';
                    throw new ConflictException("$who has already answered this report. Press Refresh to read that answer first. Your text stays in the box");
                }
                $this->events->record($manager->id, $report['user_id'], 'REPORT_REPLY', $id);
            }
        }
        if (array_key_exists('status', $input)) {
            $status = $input['status'];
            if (!is_string($status) || !in_array($status, self::STATUSES, true)) {
                throw new ValidationException('status must be OPEN or RESOLVED');
            }
            if ($this->reports->setStatus($id, $status)) {
                $this->events->record($manager->id, $report['user_id'], $status === 'RESOLVED' ? 'REPORT_RESOLVE' : 'REPORT_REOPEN', $id);
            }
        }
        return $this->reports->find($id) ?? [];
    }

    /**
     * The owner's view: no internal fields.
     *
     * @param array<string, mixed> $r
     * @return array<string, mixed>
     */
    private static function forOwner(array $r): array
    {
        return array_intersect_key($r, array_flip(['id', 'subject', 'message', 'status', 'reply', 'replied_by', 'unread', 'created_at', 'updated_at']));
    }

    /** @param array<string, mixed> $input */
    private static function text(array $input, string $key, string $label, int $max): string
    {
        $raw = $input[$key] ?? null;
        $value = is_string($raw) ? trim(str_replace("\r\n", "\n", $raw)) : '';
        if ($value === '') {
            throw new ValidationException("$label is required");
        }
        if (mb_strlen($value) > $max) {
            throw new ValidationException("$label must be $max characters or fewer");
        }
        if (preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $value) === 1) {
            throw new ValidationException("$label contains a character that is not allowed");
        }
        return $value;
    }
}
