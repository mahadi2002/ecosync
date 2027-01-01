<?php
declare(strict_types=1);

namespace App\Services;

use App\Exceptions\ConflictException;
use App\Exceptions\ForbiddenException;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Http\TextInput;
use App\Models\User;
use App\Repositories\SiteRepository;

/**
 * Sites, floors and units (SCRUM-110). A site is a Space (CR-002): only the User who created it sees and
 * manages it (rename, delete, its floors, units and rooms). The UIU campus site belongs to the UIU account.
 * The Super Admin and Admins manage accounts and never a Space. Anyone else gets 403 or, in lists, nothing.
 */
final class SiteService
{
    public const SITE_TYPES = ['HOME', 'FLAT', 'OFFICE_BUILDING', 'OFFICE_FLOOR', 'SOCIETY', 'CAMPUS', 'OTHER'];
    public const UNIT_TYPES = ['OFFICE', 'FLAT', 'SHOP', 'LAB', 'COMMON_AREA', 'OTHER'];
    private const MIN_SORT_ORDER = -20;
    private const MAX_SORT_ORDER = 300;

    private SiteRepository $sites;

    public function __construct(?SiteRepository $sites = null)
    {
        $this->sites = $sites ?? new SiteRepository();
    }

    /** True if the user owns the site, so may change it, its floors, units, rooms and devices (CR-002). */
    public static function canManage(User $user, ?int $siteCreatedBy): bool
    {
        return !$user->isAccountManager() && $siteCreatedBy !== null && $siteCreatedBy === $user->id;
    }

    /**
     * True if the user may switch the site's devices: its owner, somebody the owner let switch them (PlaceShareService), and
     * the public demo account in the UIU Space
     * (CR-001: the demo watches and switches the pilot floor; DeviceToggleService still keeps it off real devices).
     */
    public static function canSwitch(User $user, ?int $siteCreatedBy, bool $isDefault, int $siteId): bool
    {
        return self::canManage($user, $siteCreatedBy)
            || (!$user->isAccountManager() && in_array($siteId, $user->switches, true))
            || ($isDefault && DemoAccountService::isDemo($user));
    }

    /**
     * The viewer's Spaces with their floors and units, for the wizard and the dashboard headings.
     *
     * @return list<array<string, mixed>>
     */
    public function tree(User $viewer, ?SpaceScope $scope = null): array
    {
        $scope ??= $this->sites->scopeFor($viewer);
        $unitsByFloor = [];
        foreach ($this->sites->units() as $unit) {
            $unitsByFloor[$unit['floor_id']][] = $unit;
        }
        $floorsBySite = [];
        foreach ($this->sites->floors() as $floor) {
            $floorsBySite[$floor['site_id']][] = $floor + ['units' => $unitsByFloor[$floor['id']] ?? []];
        }
        $defaultId = $this->sites->defaultSiteId();
        $visible = array_values(array_filter($this->sites->sites(), static fn (array $site): bool => $scope->includes($site['id'])));
        return array_map(static fn (array $site): array => $site + [
            'is_default' => $site['id'] === $defaultId,
            'can_manage' => self::canManage($viewer, $site['created_by']),
            'floors' => $floorsBySite[$site['id']] ?? [],
        ], $visible);
    }

    /**
     * @param array<string, mixed> $input {name, type}
     * @return array<string, mixed>
     */
    public function createSite(array $input, User $actor): array
    {
        if (!$actor->isActive() || $actor->isAccountManager()) {
            throw new ForbiddenException();
        }
        $name = self::name($input, 'name', 'Site name', 100);
        $type = self::choice($input, 'type', self::SITE_TYPES, 'site type');
        $id = $this->sites->createSite($name, $type, $actor->id, self::typeLabel($input, $type, null));
        return $this->sites->findSite($id) ?? [];
    }

    /**
     * Rename, and change the type if one is sent.
     *
     * @param array<string, mixed> $input {name, type?}
     * @return array<string, mixed>
     */
    public function updateSite(int $id, array $input, User $actor): array
    {
        $site = $this->managedSite($id, $actor);
        $name = self::name($input, 'name', 'Site name', 100);
        $type = array_key_exists('type', $input) ? self::choice($input, 'type', self::SITE_TYPES, 'site type') : $site['type'];
        $this->sites->updateSite($id, $name, $type, self::typeLabel($input, $type, $site['type_label']));
        return $this->sites->findSite($id) ?? [];
    }

    public function deleteSite(int $id, User $actor): void
    {
        $this->managedSite($id, $actor);
        if ($id === $this->sites->defaultSiteId()) {
            throw new ConflictException('The default site runs the scenarios, so it cannot be deleted.');
        }
        $floors = $this->sites->countFloors($id);
        $zones = $this->sites->countZonesInSite($id);
        if ($floors > 0 || $zones > 0) {
            throw new ConflictException("Cannot delete the site because it still has $floors floor(s) and $zones room(s).");
        }
        $this->sites->deleteSite($id);
    }

    /**
     * @param array<string, mixed> $input {site_id, label, sort_order?}
     * @return array<string, mixed>
     */
    public function createFloor(array $input, User $actor): array
    {
        $siteId = self::id($input, 'site_id');
        $this->managedSite($siteId, $actor, 'Site not found.', true);
        $label = self::name($input, 'label', 'Floor label', 50);
        $sortOrder = array_key_exists('sort_order', $input) && $input['sort_order'] !== null && $input['sort_order'] !== ''
            ? self::sortOrder($input['sort_order'])
            : $this->sites->nextSortOrder($siteId);
        if ($this->sites->floorLabelTaken($siteId, $label)) {
            throw new ConflictException("A floor called \"$label\" already exists on this site.");
        }
        $id = $this->sites->createFloor($siteId, $label, $sortOrder);
        return $this->sites->findFloor($id) ?? [];
    }

    /**
     * @param array<string, mixed> $input {label?, sort_order?}
     * @return array<string, mixed>
     */
    public function updateFloor(int $id, array $input, User $actor): array
    {
        $floor = $this->sites->findFloor($id) ?? throw new NotFoundException('Floor not found.');
        $this->managedSite($floor['site_id'], $actor, 'Floor not found.');
        $label = array_key_exists('label', $input) ? self::name($input, 'label', 'Floor label', 50) : $floor['label'];
        $sortOrder = array_key_exists('sort_order', $input) ? self::sortOrder($input['sort_order']) : $floor['sort_order'];
        if ($this->sites->floorLabelTaken($floor['site_id'], $label, $id)) {
            throw new ConflictException("A floor called \"$label\" already exists on this site.");
        }
        $this->sites->updateFloor($id, $label, $sortOrder);
        return $this->sites->findFloor($id) ?? [];
    }

    public function deleteFloor(int $id, User $actor): void
    {
        $floor = $this->sites->findFloor($id) ?? throw new NotFoundException('Floor not found.');
        $this->managedSite($floor['site_id'], $actor, 'Floor not found.');
        $units = $this->sites->countUnits($id);
        if ($units > 0) {
            throw new ConflictException("Cannot delete the floor because it still has $units unit(s).");
        }
        $this->sites->deleteFloor($id);
    }

    /**
     * @param array<string, mixed> $input {floor_id, name, type?}
     * @return array<string, mixed>
     */
    public function createUnit(array $input, User $actor): array
    {
        $floorId = self::id($input, 'floor_id');
        $floor = $this->sites->findFloor($floorId) ?? throw new ValidationException('Floor not found.');
        $this->managedSite($floor['site_id'], $actor, 'Floor not found.', true);
        $name = self::name($input, 'name', 'Unit name', 100);
        $type = array_key_exists('type', $input) ? self::choice($input, 'type', self::UNIT_TYPES, 'unit type') : 'OTHER';
        if ($this->sites->unitNameTaken($floorId, $name)) {
            throw new ConflictException("A unit called \"$name\" already exists on this floor.");
        }
        $id = $this->sites->createUnit($floorId, $name, $type);
        return $this->sites->findUnit($id) ?? [];
    }

    /**
     * @param array<string, mixed> $input {name?, type?}
     * @return array<string, mixed>
     */
    public function updateUnit(int $id, array $input, User $actor): array
    {
        $unit = $this->sites->findUnit($id) ?? throw new NotFoundException('Unit not found.');
        $this->managedSite($unit['site_id'], $actor, 'Unit not found.');
        $name = array_key_exists('name', $input) ? self::name($input, 'name', 'Unit name', 100) : $unit['name'];
        $type = array_key_exists('type', $input) ? self::choice($input, 'type', self::UNIT_TYPES, 'unit type') : $unit['type'];
        if ($this->sites->unitNameTaken($unit['floor_id'], $name, $id)) {
            throw new ConflictException("A unit called \"$name\" already exists on this floor.");
        }
        $this->sites->updateUnit($id, $name, $type);
        return $this->sites->findUnit($id) ?? [];
    }

    public function deleteUnit(int $id, User $actor): void
    {
        $unit = $this->sites->findUnit($id) ?? throw new NotFoundException('Unit not found.');
        $this->managedSite($unit['site_id'], $actor, 'Unit not found.');
        if ($unit['zone_count'] > 0) {
            throw new ConflictException("Cannot delete the unit because it still has {$unit['zone_count']} room(s).");
        }
        $this->sites->deleteUnit($id);
    }

    /**
     * The site, if it exists and the actor may manage it. A site id sent in the body that does
     * not exist is a 400 ($asInput), one in the query string a 404. SEC-10: somebody else's gets the same answer as one
     * that does not exist, so nobody can count or probe the ids of other people.
     *
     * @return array{id: int, name: string, type: string, type_label: ?string, created_by: ?int, created_at: string}
     */
    private function managedSite(int $id, User $actor, string $missing = 'Site not found.', bool $asInput = false): array
    {
        $site = $this->sites->findSite($id);
        if ($site === null || !self::canManage($actor, $site['created_by'])) {
            throw $asInput ? new ValidationException($missing) : new NotFoundException($missing);
        }
        return $site;
    }

    /** @param array<string, mixed> $input */
    private static function name(array $input, string $key, string $label, int $max): string
    {
        $value = trim(TextInput::get($input, $key));
        if ($value === '') {
            throw new ValidationException("$label is required.");
        }
        if (mb_strlen($value) > $max) {
            throw new ValidationException("$label must be $max characters or fewer.");
        }
        return $value;
    }

    /**
     * @param array<string, mixed> $input
     * @param list<string> $allowed
     */
    private static function choice(array $input, string $key, array $allowed, string $label): string
    {
        $value = strtoupper(trim(TextInput::get($input, $key)));
        if (!in_array($value, $allowed, true)) {
            throw new ValidationException("Invalid $label. Allowed: " . implode(', ', $allowed) . '.');
        }
        return $value;
    }

    /** @param array<string, mixed> $input */
    private static function id(array $input, string $key): int
    {
        $raw = $input[$key] ?? null;
        $id = is_int($raw) || is_string($raw) ? filter_var($raw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) : false;
        if ($id === false) {
            throw new ValidationException("$key must be a positive number.");
        }
        return $id;
    }

    private static function sortOrder(mixed $raw): int
    {
        $value = is_int($raw) || is_string($raw) ? filter_var($raw, FILTER_VALIDATE_INT) : false;
        if ($value === false || $value < self::MIN_SORT_ORDER || $value > self::MAX_SORT_ORDER) {
            throw new ValidationException('sort_order must be a whole number from ' . self::MIN_SORT_ORDER . ' to ' . self::MAX_SORT_ORDER . '.');
        }
        return $value;
    }

    /**
     * SCRUM-120: a place of type OTHER needs the user's own word for it ("Mosque", 1 to 50 characters);
     * every other type has none. On an update without type_label the current one is kept.
     *
     * @param array<string, mixed> $input
     */
    public static function typeLabel(array $input, string $type, ?string $current): ?string
    {
        if ($type !== 'OTHER') {
            return null;
        }
        if (!array_key_exists('type_label', $input) && $current !== null) {
            return $current;
        }
        return self::name($input, 'type_label', 'The kind of place', 50);
    }
}
