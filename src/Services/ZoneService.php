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
 * Rooms of the default site (UIU campus) keep the rules they always had: any admin adds and edits
 * them, only the Super Admin deletes them, and a room sent with a floor number and no unit_id goes
 * to that floor's unit. Rooms of any other site are managed by the site's creator and the Super
 * Admin (SiteService::canManage). SCRUM-125: only the Super Admin moves a room into or out of the
 * default site; a move between two other sites needs the right to manage both.
 */
final class ZoneService
{
    /** Room types; the set-up wizard offers them too (SCRUM-112). */
    public const ALLOWED_TYPES = ['CLASSROOM', 'LAB', 'OFFICE', 'HOME_ROOM', 'EV_BAY'];
    private const MAX_DESCRIPTION_LENGTH = 1000;

    private ZoneRepository $zones;

    public function __construct(?ZoneRepository $zones = null)
    {
        $this->zones = $zones ?? new ZoneRepository();
    }

    /**
     * SCRUM-129: with a $viewer, each room also says whether the viewer may add devices to it or edit
     * its devices (can_manage, the rule of DeviceService) and whether it sits in the default site
     * (site_is_default; only the Super Admin moves a device into or out of that site), so the device
     * form lists only the rooms a device may go to.
     *
     * @return list<array<string, mixed>>
     */
    public function list(?User $viewer = null): array
    {
        $zones = $this->zones->findAllWithDeviceCount();
        if ($viewer === null) {
            return $zones;
        }
        $sites = [];
        return array_map(function (array $zone) use ($viewer, &$sites): array {
            $siteId = is_int($zone['site_id']) ? $zone['site_id'] : null;
            if ($siteId !== null && !array_key_exists($siteId, $sites)) {
                $sites[$siteId] = $this->zones->siteAccess($siteId);
            }
            $site = $siteId === null ? null : $sites[$siteId];
            $zone['site_is_default'] = (bool) ($site['is_default'] ?? false);
            $zone['can_manage'] = $viewer->isSuperAdmin()
                || ($site !== null && ($site['is_default'] || SiteService::canManage($viewer, $site['created_by'])));
            // Audit M1: the QR token marks the room occupied or empty without a login, so only the
            // Super Admin and the place's creator get it (the pilot floor's codes are the Super Admin's).
            if (!$viewer->isSuperAdmin() && ($site === null || !SiteService::canManage($viewer, $site['created_by']))) {
                $zone['qr_token'] = null;
            }
            return $zone;
        }, $zones);
    }

    /**
     * @param array<string, mixed> $input {name, type, description?, floor?, unit_id?}; floor is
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
     * @param array<string, mixed> $input as for create(); without unit_id the zone stays in its unit
     * @return array<string, mixed>
     */
    public function update(int $id, array $input, ?User $actor = null): array
    {
        $existing = $this->zones->findById($id);
        if ($existing === null) {
            throw new NotFoundException('Zone not found.');
        }
        $this->requireSiteAccess((int) $existing['site_id'], $actor, false);

        [$name, $type, $description] = $this->validateInput($input);
        [$siteId, $unitId, $floor] = $this->placement($input, $existing, $actor);

        $sameName = $this->zones->findByName($name, $siteId);
        if ($sameName !== null && (int) $sameName['id'] !== $id) {
            throw new ConflictException("A room named \"{$name}\" already exists.");
        }

        $this->zones->update($id, $name, $floor, $type, $description, $siteId, $unitId);

        return $this->zones->findById($id) ?? [];
    }

    public function delete(int $id, ?User $actor = null): void
    {
        $existing = $this->zones->findById($id);
        if ($existing === null) {
            throw new NotFoundException('Zone not found.');
        }
        $this->requireSiteAccess((int) $existing['site_id'], $actor, true);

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
     *    another site moves the room to that site (SCRUM-125: see checkMove()).
     *  - no unit_id, a zone of another site being edited: it stays in its unit.
     *  - otherwise (the old way): the floor number picks the unit "Floor N" of the default site.
     *    An edit that keeps the floor number keeps the zone's unit.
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
            $unit = $this->zones->unitPlacement($unitId) ?? throw new ValidationException('Unit not found.');
            $this->checkAccess($unit['created_by'], $unit['is_default'], $actor, false);
            if ($existing !== null && $unit['site_id'] !== (int) $existing['site_id']) {
                $this->checkMove((int) $existing['site_id'], $unit['is_default'], $actor);
            }
            $floor = $floorSent ? self::floor($input) : $unit['sort_order'];
            return [$unit['site_id'], $unit['unit_id'], $floor];
        }

        $defaultSite = $existing === null || ($this->zones->siteAccess((int) $existing['site_id'])['is_default'] ?? false);
        if ($existing !== null && !$defaultSite) {
            $floor = $floorSent ? self::floor($input) : (int) $existing['floor'];
            return [(int) $existing['site_id'], $existing['unit_id'] === null ? null : (int) $existing['unit_id'], $floor];
        }

        $floor = self::floor($input);
        if ($existing !== null && $existing['unit_id'] !== null && (int) $existing['floor'] === $floor) {
            return [(int) $existing['site_id'], (int) $existing['unit_id'], $floor];
        }
        $place = $this->zones->defaultUnitForFloor($floor);
        return [$place['site_id'], $place['unit_id'], $floor];
    }

    /**
     * SCRUM-125: a room that moves to another site. Into or out of the default site (UIU campus):
     * the Super Admin only, so an Operator cannot take a campus room into a place of their own.
     * Between two other sites: whoever may manage both, which update() and checkAccess() have
     * already checked. No actor means an internal call.
     */
    private function checkMove(int $fromSiteId, bool $toDefault, ?User $actor): void
    {
        if ($actor === null || $actor->isSuperAdmin()) {
            return;
        }
        $fromDefault = $this->zones->siteAccess($fromSiteId)['is_default'] ?? false;
        if ($fromDefault || $toDefault) {
            throw new ForbiddenException('Only the Super Admin can move a room into or out of UIU campus.');
        }
    }

    private function requireSiteAccess(int $siteId, ?User $actor, bool $deleting): void
    {
        $site = $this->zones->siteAccess($siteId);
        $this->checkAccess($site['created_by'] ?? null, $site['is_default'] ?? false, $actor, $deleting);
    }

    /**
     * Default site: as before SCRUM-110 (any admin edits, the Super Admin deletes). Other sites:
     * the site's creator and the Super Admin. No actor means an internal call.
     */
    private function checkAccess(?int $createdBy, bool $isDefault, ?User $actor, bool $deleting): void
    {
        if ($actor === null) {
            return;
        }
        $allowed = $isDefault ? (!$deleting || $actor->isSuperAdmin()) : SiteService::canManage($actor, $createdBy);
        if (!$allowed) {
            throw new ForbiddenException($isDefault
                ? 'Only the Super Admin can delete rooms.'
                : 'Only the Super Admin and the user who created this site can change its rooms.');
        }
    }

    /** @param array<string, mixed> $input */
    private static function floor(array $input): int
    {
        $rawFloor = $input['floor'] ?? null;
        if (is_bool($rawFloor) || (!is_int($rawFloor) && !(is_string($rawFloor) && preg_match('/^-?\d+$/', $rawFloor)))) {
            throw new ValidationException('Floor must be an integer.');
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
                'Invalid zone type. Allowed: ' . implode(', ', self::ALLOWED_TYPES) . '.'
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
