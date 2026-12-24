<?php
declare(strict_types=1);

namespace App\Services;

use App\Exceptions\ConflictException;
use App\Exceptions\ForbiddenException;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Models\User;
use App\Repositories\AccountEventRepository;
use App\Repositories\AnnouncementRepository;

/**
 * Announcements: the Super Admin and Admins tell everyone, only Users or only Admins something (maintenance, a new
 * feature). Plain text, shown in the bell for 1 to 30 days. An Admin removes their own; the Super Admin removes any.
 */
final class AnnouncementService
{
    public const MESSAGE_MAX = 300;
    public const DAYS_MAX = 30;
    /** At once, so the bell stays short. */
    public const ACTIVE_MAX = 5;
    public const AUDIENCES = ['EVERYONE', 'USERS', 'ADMINS'];

    public function __construct(private readonly AnnouncementRepository $announcements, private readonly ?AccountEventRepository $events = null)
    {
    }

    /** @return list<array<string, mixed>> what is shown now, with who wrote it and whether this manager may remove it */
    public function list(User $manager): array
    {
        self::requireManager($manager);
        return array_map(
            static fn (array $a): array => $a + ['can_remove' => self::mayRemove($manager, $a['created_by'])],
            $this->announcements->active(self::ACTIVE_MAX),
        );
    }

    /** @param array<string, mixed> $input {message, days, audience: EVERYONE | USERS (when left out) | ADMINS} */
    public function create(array $input, User $manager): int
    {
        self::requireManager($manager);
        $message = is_string($input['message'] ?? null) ? trim((string) preg_replace('/\s+/u', ' ', $input['message'])) : '';
        if ($message === '' || mb_strlen($message) > self::MESSAGE_MAX) {
            throw new ValidationException('Write an announcement of 1 to ' . self::MESSAGE_MAX . ' characters');
        }
        if (preg_match('/[\x00-\x1F\x7F]/', $message) === 1) {
            throw new ValidationException('The announcement contains a character that is not allowed');
        }
        $days = $input['days'] ?? null;
        if (!is_int($days) || $days < 1 || $days > self::DAYS_MAX) {
            throw new ValidationException('days must be a whole number from 1 to ' . self::DAYS_MAX);
        }
        $audience = $input['audience'] ?? 'USERS';
        if (!in_array($audience, self::AUDIENCES, true)) {
            throw new ValidationException('audience must be EVERYONE, USERS or ADMINS');
        }
        if (count($this->announcements->active(self::ACTIVE_MAX)) >= self::ACTIVE_MAX) {
            throw new ConflictException('There are ' . self::ACTIVE_MAX . ' announcements already. Remove one first');
        }
        $id = $this->announcements->create($message, $manager->id, $days, $audience);
        $this->events?->record($manager->id, null, 'ANNOUNCE');
        return $id;
    }

    public function delete(int $id, User $manager): void
    {
        self::requireManager($manager);
        foreach ($this->announcements->active(self::ACTIVE_MAX) as $a) {
            if ($a['id'] === $id) {
                if (!self::mayRemove($manager, $a['created_by'])) {
                    throw new ForbiddenException('Only the Super Admin can remove an announcement somebody else wrote');
                }
                $this->announcements->delete($id);
                $this->events?->record($manager->id, $a['created_by'], 'ANNOUNCE_REMOVE', null, null, 'to ' . strtolower($a['audience']) . ": {$a['message']}");
                return;
            }
        }
        throw new NotFoundException('There is no announcement with this id');
    }

    /** @return list<array{id: int, message: string, created_at: string, unread: bool}> for the bell: a User's, or a manager's without their own */
    public function forUser(User $user): array
    {
        $seen = $this->announcements->seenId($user->id);
        $mine = array_filter($this->announcements->active(self::ACTIVE_MAX), static fn (array $a): bool => $user->isAccountManager()
            ? $a['audience'] !== 'USERS' && $a['created_by'] !== $user->id
            : $a['audience'] !== 'ADMINS');
        return array_map(static fn (array $a): array => [
            'id' => $a['id'], 'message' => $a['message'], 'created_at' => $a['created_at'], 'unread' => $a['id'] > $seen,
        ], array_values($mine));
    }

    /** Only up to a real announcement: a made-up large id would hide every later one. */
    public function markSeen(User $user, mixed $upToId): void
    {
        $newest = $this->announcements->active(1)[0]['id'] ?? 0;
        if (is_int($upToId) && $upToId > 0) {
            $this->announcements->markSeen($user->id, min($upToId, $newest));
        }
    }

    private static function mayRemove(User $manager, ?int $authorId): bool
    {
        return $manager->isSuperAdmin() || $authorId === $manager->id;
    }

    private static function requireManager(User $user): void
    {
        if (!$user->isAccountManager()) {
            throw new ForbiddenException();
        }
    }
}
