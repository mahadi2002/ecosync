<?php
declare(strict_types=1);

namespace App\Services;

use App\Http\TextInput;
use App\Exceptions\ConflictException;
use App\Exceptions\ForbiddenException;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Models\User;
use App\Repositories\ZoneRepository;

/**
 * Zones (rooms). SCRUM-110: every zone sits in a unit of a site, and names are unique per site.
 * CR-002: a room is seen and managed only by the owner of its Space (SiteService::canManage); the UIU
 * campus rooms by the UIU account. A room sent with a floor number and no unit_id goes to that floor of its
 * owner's own place (site_id picks one when they own several), and the floor is made if it is missing. A move
 * between two Spaces needs the right to manage both.
 */
final class ZoneService
{
    /** Room types; the set-up wizard offers them too (SCRUM-112). */
    public const ALLOWED_TYPES = ['CLASSROOM', 'LAB', 'OFFICE', 'HOME_ROOM', 'EV_BAY', 'COMMON'];
    /** The fields of the edit form, for OpenedWith (S-9). */
    private const FORM_FIELDS = ['name', 'floor', 'type', 'description'];
    private const MAX_DESCRIPTION_LENGTH = 1000;

    private ZoneRepository $zones;

    public function __construct(?ZoneRepository $zones = null)
    {
        $this->zones = $zones ?? new ZoneRepository();
    }

    /**
     * SCRUM-129: with a $viewer, only the rooms of the viewer's Spaces (CR-002), each saying whether the
     * viewer may add devices to it or edit its devices (can_manage, the rule of DeviceService) and whether it
     * sits in the default site (site_is_default), so the device form lists only the rooms a device may go to.
     *
     * @return list<array<string, mixed>>
     */
    public function list(?User $viewer = null, ?SpaceScope $scope = null): array
    {
        $zones = $this->zones->findAllWithDeviceCount();
        if ($viewer === null) {
            return $zones;
        }
        $scope ??= $this->zones->scopeFor($viewer);
        $zones = array_values(array_filter($zones, static fn (array $z): bool => $scope->includes(is_int($z['site_id']) ? $z['site_id'] : null)));
        $sites = [];
        return array_map(function (array $zone) use ($viewer, &$sites): array {
            $siteId = is_int($zone['site_id']) ? $zone['site_id'] : null;
            if ($siteId !== null && !array_key_exists($siteId, $sites)) {
                $sites[$siteId] = $this->zones->siteAccess($siteId);
            }
            $site = $siteId === null ? null : $sites[$siteId];
            $zone['site_is_default'] = (bool) ($site['is_default'] ?? false);
            $zone['can_manage'] = $site !== null && SiteService::canManage($viewer, $site['created_by']);
            // Audit M1: the QR token marks the room occupied or empty without a login, so only the
            // owner of the Space gets it (not the demo account watching the UIU Space).
            if (!$zone['can_manage']) {
                $zone['qr_token'] = null;
            }
            return $zone;
        }, $zones);
    }

    /**
     * @param array<string, mixed> $input {name, type, description?, floor?, unit_id?, site_id?}; floor is
     *        needed only without unit_id. $actor is null only for internal calls.
     * @return array<string, mixed>
     */
    public function create(array $input, ?User $actor = null): array
    {
        [$name, $type, $description] = $this->validateInput($input);
        [$siteId, $unitId, $floor] = $this->placement($input, null, $actor);

        if ($this->zones->findByName($name, $siteId) !== null) {
            throw new ConflictException("A room named \"{$name}\" already exists.");
        }

        $qrToken = bin2hex(random_bytes(16));

        $id = $this->zones->create($name, $floor, $type, $description, $qrToken, $siteId, $unitId);

        return $this->zones->findById($id) ?? [];
    }

    /**
     * @param array<string, mixed> $input as for create(); without unit_id the zone stays in its unit. opened_with
     *        holds the values the form was opened with: 409 when the room changed since (S-9)
     * @return array<string, mixed>
     */
    public function update(int $id, array $input, ?User $actor = null): array
    {
        $existing = $this->zones->findById($id);
        if ($existing === null) {
            throw new NotFoundException('Room not found.');
        }
        $this->requireSiteAccess((int) $existing['site_id'], $actor, 'Room not found.');
        OpenedWith::check($input, $existing, self::FORM_FIELDS, 'room'); // before placement(), which may add a floor

        [$name, $type, $description] = $this->validateInput($input);
        [$siteId, $unitId, $floor] = $this->placement($input, $existing, $actor);

        $sameName = $this->zones->findByName($name, $siteId);
        if ($sameName !== null && (int) $sameName['id'] !== $id) {
            throw new ConflictException("A room named \"{$name}\" already exists.");
        }

        $this->zones->whileLocked($id, function () use ($id, $input, $name, $floor, $type, $description, $siteId, $unitId): void {
            $now = $this->zones->findById($id) ?? throw new NotFoundException('Room not found.');
            OpenedWith::check($input, $now, self::FORM_FIELDS, 'room');
            $this->zones->update($id, $name, $floor, $type, $description, $siteId, $unitId);
        });

        return $this->zones->findById($id) ?? [];
    }

    /**
     * SEC-02: a new QR code for a room, for example after a photo of the old one went round. Only the owner of the
     * place; the printed code stops working at once.
     *
     * @return array{id: int, name: string, qr_token: string}
     */
    public function newQrCode(int $id, User $actor): array
    {
        $zone = $this->zones->findById($id) ?? throw new NotFoundException('Room not found.');
        $this->requireSiteAccess((int) $zone['site_id'], $actor, 'Room not found.');
        $token = bin2hex(random_bytes(16));
        if (!$this->zones->replaceQrToken($id, (int) $zone['site_id'], $token)) {
            throw new ConflictException('The room changed a moment ago. Refresh the page and try again.');
        }
        return ['id' => $id, 'name' => (string) $zone['name'], 'qr_token' => $token];
    }

    public function delete(int $id, ?User $actor = null): void
    {
        $existing = $this->zones->findById($id);
        if ($existing === null) {
            throw new NotFoundException('Room not found.');
        }
        $this->requireSiteAccess((int) $existing['site_id'], $actor, 'Room not found.');

        $deviceCount = $this->zones->countDevices($id);
        if ($deviceCount > 0) {
            throw new ConflictException(
                "Cannot delete room because it still has {$deviceCount} device(s)."
            );
        }

        $this->zones->delete($id);
    }

    /**
     * Site, unit and floor number for the zone.
     *  - unit_id sent: that unit; the floor number defaults to the floor's sort order. A unit of
     *    another site moves the room to that site (the owner of both, CR-002).
     *  - no unit_id, a new room: the floor number picks the floor of the owner's place.
     *  - no unit_id, an edit: the room keeps its unit unless the floor number changes; then it moves to that floor
     *    of the same place.
     *
     * @param array<string, mixed> $input
     * @param array<string, mixed>|null $existing the zone being edited, null on create
     * @return array{0: int, 1: ?int, 2: int} site id, unit id, floor number
     */
    private function placement(array $input, ?array $existing, ?User $actor): array
    {
        $rawUnit = $input['unit_id'] ?? null;
        $floorSent = array_key_exists('floor', $input) && $input['floor'] !== null && $input['floor'] !== '';

        if ($rawUnit !== null && $rawUnit !== '') {
            $unitId = is_int($rawUnit) || is_string($rawUnit) ? filter_var($rawUnit, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) : false;
            if ($unitId === false) {
                throw new ValidationException('unit_id must be a positive number.');
            }
            $unit = $this->zones->unitPlacement($unitId);
            if ($unit === null || !self::mayManage($unit['created_by'], $actor)) {
                throw new ValidationException('Unit not found.'); // somebody else's unit looks the same as none
            }
            $floor = $floorSent ? self::floor($input) : $unit['sort_order'];
            return [$unit['site_id'], $unit['unit_id'], $floor];
        }

        // The floor's name, as the room list shows it ("Main floor"), instead of its number.
        $newIn = $existing === null ? $this->siteForNewRoom($input['site_id'] ?? null, $actor) : null;
        $name = $input['floor'] ?? null;
        if ($floorSent && is_string($name) && preg_match('/^-?\d+$/', $name) !== 1) {
            $siteId = $existing !== null ? (int) $existing['site_id'] : ($newIn ?? $this->zones->defaultSiteId());
            $named = $siteId === null ? null : $this->zones->floorByName($siteId, trim($name));
            if ($named === null) {
                throw new ValidationException('There is no floor with this name. Use a floor of this place, or a number such as 0 or 3.');
            }
            $stays = $existing !== null && $existing['unit_id'] !== null && (int) $existing['floor'] === $named['floor'];
            return [$siteId, $stays ? (int) $existing['unit_id'] : $named['unit_id'], $named['floor']];
        }

        $defaultSite = $existing === null || ($this->zones->siteAccess((int) $existing['site_id'])['is_default'] ?? false);
        if ($existing !== null && !$defaultSite) {
            $floor = $floorSent ? self::floor($input) : (int) $existing['floor'];
            $siteId = (int) $existing['site_id'];
            if ($floor !== (int) $existing['floor']) {
                return [$siteId, $this->zones->unitForFloor($siteId, $floor), $floor];
            }
            return [$siteId, $existing['unit_id'] === null ? null : (int) $existing['unit_id'], $floor];
        }

        $floor = self::floor($input);
        if ($existing !== null && $existing['unit_id'] !== null && (int) $existing['floor'] === $floor) {
            return [(int) $existing['site_id'], (int) $existing['unit_id'], $floor];
        }
        if ($existing === null) {
            if ($newIn !== null) {
                return [$newIn, $this->zones->unitForFloor($newIn, $floor), $floor];
            }
        }
        $place = $this->zones->defaultUnitForFloor($floor);
        return [$place['site_id'], $place['unit_id'], $floor];
    }


    /**
     * The place a new room goes to when only its floor is known: the one asked for, else the owner's own. Null is the
     * default site (the UIU campus), for its owner and for internal calls.
     */
    private function siteForNewRoom(mixed $asked, ?User $actor): ?int
    {
        $default = $this->zones->defaultSiteId();
        if ($asked !== null && $asked !== '') {
            $siteId = is_int($asked) || is_string($asked) ? filter_var($asked, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) : false;
            if ($siteId === false) {
                throw new ValidationException('site_id must be a positive number.');
            }
            $this->requireSiteAccess($siteId, $actor, 'Place not found.');
            return $siteId === $default ? null : $siteId;
        }
        if ($actor === null) {
            return null;
        }
        $own = $actor->isAccountManager() ? [] : $this->zones->ownedSiteIds($actor->id);
        if ($own === []) {
            throw new ForbiddenException('Set up your own place first, then add rooms to it.');
        }
        return in_array($default, $own, true) ? null : $own[0];
    }

    /** SEC-10: a room or place of somebody else gets the answer of one that does not exist ($missing), so ids tell nothing. */
    private function requireSiteAccess(int $siteId, ?User $actor, string $missing): void
    {
        $site = $this->zones->siteAccess($siteId);
        if (!self::mayManage($site['created_by'] ?? null, $actor)) {
            throw new NotFoundException($missing);
        }
    }

    /** Only the owner of the place (CR-002). No actor means an internal call. */
    private static function mayManage(?int $createdBy, ?User $actor): bool
    {
        return $actor === null || SiteService::canManage($actor, $createdBy);
    }

    /** @param array<string, mixed> $input */
    private static function floor(array $input): int
    {
        $rawFloor = $input['floor'] ?? null;
        if (is_bool($rawFloor) || (!is_int($rawFloor) && !(is_string($rawFloor) && preg_match('/^-?\d+$/', $rawFloor)))) {
            throw new ValidationException('Floor must be a whole number or the name of a floor.');
        }
        return (int) $rawFloor;
    }

    /**
     * @param array<string, mixed> $input
     * @return array{0: string, 1: string, 2: string}
     */
    private function validateInput(array $input): array
    {
        $name = trim(TextInput::get($input, 'name'));
        if ($name === '') {
            throw new ValidationException('Room name is required.');
        }
        if (mb_strlen($name) > 100) {
            throw new ValidationException('Room name must be 100 characters or fewer.');
        }

        $type = strtoupper(trim(TextInput::get($input, 'type')));
        if (!in_array($type, self::ALLOWED_TYPES, true)) {
            throw new ValidationException(
                'Invalid room type. Allowed: ' . implode(', ', self::ALLOWED_TYPES) . '.'
            );
        }

        $description = trim(TextInput::get($input, 'description'));
        if (mb_strlen($description) > self::MAX_DESCRIPTION_LENGTH) {
            throw new ValidationException(
                'Description must be ' . self::MAX_DESCRIPTION_LENGTH . ' characters or fewer.'
            );
        }

        return [$name, $type, $description];
    }
}
