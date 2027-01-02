<?php
declare(strict_types=1);

namespace App\Services;

use App\Exceptions\ConflictException;
use App\Exceptions\ForbiddenException;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Models\User;
use App\Repositories\PlaceShareRepository;

/**
 * Sharing a place (CR-002): its owner invites people with a code, a link or a QR code. A member looks at the place or also
 * switches its devices. Everything else stays with the owner: rooms, rules, schedules, prices, keys, answers to alerts,
 * safety-critical devices and the sharing itself.
 */
final class PlaceShareService
{
    public const DAYS = 7;
    public const USES = [1, 5, 50];
    private const MAX_INVITES = 20;
    private const MAX_MEMBERS = 100;
    private const MAX_SHARED = 20;
    /** No I, L, O or U, which are misread; 12 of 32 letters are 60 random bits, far beyond what the limit on tries lets anyone guess. */
    private const LETTERS = '0123456789ABCDEFGHJKMNPQRSTVWXYZ';
    private const LENGTH = 12;
    /** One answer for a wrong, used, ended and withdrawn code, so a try tells nothing. */
    private const BAD_CODE = 'This code does not work. It may be mistyped, used up or too old. Ask for a new one.';

    public function __construct(private readonly PlaceShareRepository $shares, private readonly LoginThrottle $throttle)
    {
    }

    /** @return array{places: list<array<string, mixed>>, shared: list<array<string, mixed>>} */
    public function overview(User $user): array
    {
        return [
            'places' => array_map(fn (array $p): array => $p + ['members' => $this->shares->members($p['id']), 'invites' => $this->shares->invites($p['id'])], $this->shares->ownPlaces($user->id)),
            'shared' => $this->shares->sharedWith($user->id),
        ];
    }

    /**
     * @param array<string, mixed> $input {site_id, can_switch, uses}
     * @return array{code: string, days: int}
     */
    public function invite(User $user, array $input): array
    {
        $siteId = $this->ownPlace($user, $input['site_id'] ?? null);
        $canSwitch = self::flag($input['can_switch'] ?? null);
        $uses = $input['uses'] ?? 1;
        if (!in_array($uses, self::USES, true)) {
            throw new ValidationException('uses must be one of ' . implode(', ', self::USES));
        }
        if (count($this->shares->invites($siteId)) >= self::MAX_INVITES) {
            throw new ConflictException('This place has ' . self::MAX_INVITES . ' open invitations. Withdraw one first.');
        }
        $code = '';
        for ($i = 0; $i < self::LENGTH; $i++) {
            $code .= self::LETTERS[random_int(0, 31)];
        }
        $this->shares->addInvite($siteId, hash('sha256', $code), $canSwitch, $uses, self::DAYS);
        return ['code' => implode('-', str_split($code, 4)), 'days' => self::DAYS];
    }

    public function withdraw(User $user, mixed $siteId, int $inviteId): void
    {
        if (!$this->shares->removeInvite($this->ownPlace($user, $siteId), $inviteId)) {
            throw new NotFoundException('Invitation not found');
        }
    }

    /**
     * What the invitation is for, before the person says yes.
     *
     * @return array{place: string, owner: string, can_switch: bool, own: bool}
     */
    public function look(User $user, mixed $code, string $ip): array
    {
        $invite = $this->shares->findInvite($this->checked($user, $code, $ip)) ?? throw new NotFoundException(self::BAD_CODE);
        $this->throttle->clearInvite($user->id, $ip);
        return ['place' => $invite['place'], 'owner' => $invite['owner'], 'can_switch' => $invite['can_switch'], 'own' => $invite['owner_id'] === $user->id];
    }

    /** @return array{site_id: int, place: string} */
    public function join(User $user, mixed $code, string $ip): array
    {
        $hash = $this->checked($user, $code, $ip);
        if (count($this->shares->sharedWith($user->id)) >= self::MAX_SHARED) {
            throw new ConflictException('You are in ' . self::MAX_SHARED . ' shared places. Leave one first.');
        }
        $joined = $this->shares->join($hash, $user->id, self::MAX_MEMBERS) ?? throw new NotFoundException(self::BAD_CODE);
        $this->throttle->clearInvite($user->id, $ip);
        if ($joined['full']) {
            throw new ConflictException('This place has as many people as it can have.');
        }
        return ['site_id' => $joined['site_id'], 'place' => $joined['place']];
    }

    public function setCanSwitch(User $user, mixed $siteId, int $memberId, mixed $canSwitch): void
    {
        $site = $this->ownPlace($user, $siteId);
        $switch = self::flag($canSwitch);
        if (!$this->shares->setCanSwitch($site, $memberId, $switch)) {
            throw new NotFoundException('This person is not in your place');
        }
        if (!$switch) {
            $this->shares->withdrawInvites($site, true); // a code for several people would give the right back
            $this->shares->setCanSwitch($site, $memberId, false); // used in the moment between the two
        }
    }

    /** The owner removes somebody, or a member leaves ($memberId is their own). */
    public function remove(User $user, mixed $siteId, int $memberId): void
    {
        $site = $memberId === $user->id && is_int($siteId) ? $siteId : $this->ownPlace($user, $siteId);
        if (!$this->shares->removeMember($site, $memberId)) {
            throw new NotFoundException('This person is not in the place');
        }
        if ($memberId !== $user->id) {
            $this->shares->withdrawInvites($site, false); // they may still have a code for several people
            $this->shares->removeMember($site, $memberId); // or used it in the moment between the two
        }
    }

    /** Before looking at a shared place (Session::view). */
    public function assertShared(User $user, int $siteId): void
    {
        if (!in_array($siteId, array_column($this->shares->sharedWith($user->id), 'site_id'), true)) {
            throw new NotFoundException('This place is not shared with you');
        }
    }

    /** The hash of a code as people type it: any case, with or without the dashes. Counts the try. */
    private function checked(User $user, mixed $code, string $ip): string
    {
        $clean = is_string($code) && strlen($code) <= 60 ? strtr(strtoupper((string) preg_replace('/[\s-]+/', '', $code)), 'ILO', '110') : '';
        if (strlen($clean) !== self::LENGTH || strspn($clean, self::LETTERS) !== self::LENGTH) {
            throw new ValidationException('The code has ' . self::LENGTH . ' letters and numbers, such as 7KQ2-M4XR-9TBD.');
        }
        $this->throttle->attemptInvite($user->id, $ip);
        return hash('sha256', $clean);
    }

    private function ownPlace(User $user, mixed $siteId): int
    {
        if (!$user->isActive() || $user->isAccountManager()) {
            throw new ForbiddenException();
        }
        if (!is_int($siteId) || !in_array($siteId, array_column($this->shares->ownPlaces($user->id), 'id'), true)) {
            throw new NotFoundException('Place not found');
        }
        return $siteId;
    }

    private static function flag(mixed $value): bool
    {
        return is_bool($value) ? $value : throw new ValidationException('can_switch must be true or false');
    }
}
