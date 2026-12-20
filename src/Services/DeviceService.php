<?php
declare(strict_types=1);

namespace App\Services;

use App\Devices\ApplianceCatalogue;
use App\Devices\DeviceCategories;
use App\Devices\RatedWatts;
use App\Http\TextInput;
use App\Exceptions\ConflictException;
use App\Exceptions\ForbiddenException;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Models\User;
use App\Repositories\DeviceRepository;

/**
 * Devices. SCRUM-112: devices follow the rules of their zone's site, as rooms do (ZoneService).
 * In the default site (UIU campus) any admin adds and edits devices and only the Super Admin deletes
 * them, as before. In any other site the site's creator and the Super Admin add, edit and delete them.
 * SCRUM-125: only the Super Admin moves a device into or out of the default site; a move between two
 * other sites needs the right to manage both.
 */
final class DeviceService
{
    private const ALLOWED_PRIORITIES = ['HIGH', 'LOW'];
    private const EV_RESTRICTED_STATES = ['THROTTLED', 'PAUSED'];

    private DeviceRepository $devices;
    private ?ApplianceCatalogue $catalogue;

    public function __construct(?DeviceRepository $devices = null, ?ApplianceCatalogue $catalogue = null)
    {
        $this->devices = $devices ?? new DeviceRepository();
        $this->catalogue = $catalogue;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function list(?int $zoneId = null): array
    {
        if ($zoneId !== null && !$this->devices->zoneExists($zoneId)) {
            throw new NotFoundException('Zone not found.');
        }

        return $this->devices->findAll($zoneId);
    }

    /**
     * SCRUM-111: appliance_key picks an entry of the appliance catalogue, which fills in the name,
     * category and typical watts that the request leaves out. An entry that is not safe to switch
     * off (a fridge, a medical device) makes the device safety-critical unless the Super Admin
     * says otherwise. Watts come from rated_watt (the label), or from amps as 220 x A.
     * A new device starts OFF, except a safety-critical one, which starts ON: a fridge added in the
     * set-up wizard is running already, and no rule may switch it off, so OFF would never be true.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function create(array $input, User $actor): array
    {
        $isSuperAdmin = $actor->isSuperAdmin();
        $appliance = $this->appliance($input);
        // Safer by default: a device whose catalogue entry may not be switched off starts safety-critical.
        $safeByDefault = $appliance !== null && !$appliance['auto_off_safe'] ? 1 : 0;

        if (!$isSuperAdmin && array_key_exists('safety_critical', $input) && (bool) $input['safety_critical'] && $safeByDefault === 0) {
            throw new ForbiddenException('Only Super Admin can set safety_critical.');
        }

        [$zoneId, $name, $category, $ratedWatt, $priority, $wattSource] = $this->validateInput($input, $appliance);

        $this->requireZoneAccess($zoneId, $actor, false);

        // Only the Super Admin can lower the default; anyone else gets the safer value.
        $safetyCritical = $isSuperAdmin && array_key_exists('safety_critical', $input)
            ? (int) (bool) $input['safety_critical']
            : $safeByDefault;

        $state = $safetyCritical === 1 ? 'ON' : 'OFF';
        $id = $this->devices->create($zoneId, $name, $category, $ratedWatt, $priority, $safetyCritical, $wattSource, $state);

        return $this->devices->findById($id) ?? [];
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function update(int $id, array $input, User $actor): array
    {
        $existing = $this->devices->findById($id);
        if ($existing === null) {
            throw new NotFoundException('Device not found.');
        }

        $isSuperAdmin = $actor->isSuperAdmin();

        [$zoneId, $name, $category, $ratedWatt, $priority, $wattSource] = $this->validateInput($input, null);

        // The site the device is in now and, when it moves, the site it moves to.
        $from = $this->requireZoneAccess((int) $existing['zone_id'], $actor, false);
        if ($zoneId !== (int) $existing['zone_id']) {
            $to = $this->requireZoneAccess($zoneId, $actor, false);
            // SCRUM-125: into or out of the default site (UIU campus) only the Super Admin moves a device.
            if ($from['site_id'] !== $to['site_id'] && ($from['is_default'] || $to['is_default']) && !$isSuperAdmin) {
                throw new ForbiddenException('Only the Super Admin can move a device into or out of UIU campus.');
            }
        }

        $previousCategory = strtoupper((string) ($existing['category'] ?? ''));
        $currentState = strtoupper((string) ($existing['state'] ?? ''));
        if (
            $previousCategory === 'EV_CHARGER'
            && $category !== 'EV_CHARGER'
            && in_array($currentState, self::EV_RESTRICTED_STATES, true)
        ) {
            throw new ConflictException(
                "Cannot change category from EV_CHARGER while device state is {$currentState}."
            );
        }

        if (array_key_exists('safety_critical', $input)) {
            $requestedSafety = (bool) $input['safety_critical'];
            $currentSafety = (bool) ($existing['safety_critical'] ?? false);
            if (!$isSuperAdmin && $requestedSafety !== $currentSafety) {
                throw new ForbiddenException('Only Super Admin can change safety_critical.');
            }
            $safetyCritical = $isSuperAdmin ? (int) $requestedSafety : (int) $currentSafety;
        } else {
            $safetyCritical = (int) (bool) ($existing['safety_critical'] ?? false);
        }

        $this->devices->update($id, $zoneId, $name, $category, $ratedWatt, $priority, $safetyCritical, $wattSource);

        return $this->devices->findById($id) ?? [];
    }

    /** $actor is null only for internal calls. */
    public function delete(int $id, ?User $actor = null): void
    {
        $existing = $this->devices->findById($id);
        if ($existing === null) {
            throw new NotFoundException('Device not found.');
        }
        if ($actor !== null) {
            $this->requireZoneAccess((int) $existing['zone_id'], $actor, true);
        }

        $this->devices->delete($id);
    }

    /**
     * Default site: any admin adds and edits, the Super Admin deletes. Another site: its creator and
     * the Super Admin (SiteService::canManage). A zone that does not exist is a 404.
     *
     * @return array{site_id: int, created_by: ?int, is_default: bool} the zone's site
     */
    private function requireZoneAccess(int $zoneId, User $actor, bool $deleting): array
    {
        $zone = $this->devices->zoneAccess($zoneId) ?? throw new NotFoundException('Selected room does not exist.');
        $allowed = $zone['is_default']
            ? (!$deleting || $actor->isSuperAdmin())
            : SiteService::canManage($actor, $zone['created_by']);
        if (!$allowed) {
            throw new ForbiddenException($zone['is_default']
                ? 'Only the Super Admin can delete devices.'
                : 'Only the Super Admin and the user who created this site can change its devices.');
        }
        return $zone;
    }

    /**
     * The catalogue entry named by appliance_key, or null when the request names none.
     *
     * @param array<string, mixed> $input
     * @return array{key: string, name: string, category: string, typical_watts: int, label_hint: string, auto_off_safe: bool}|null
     */
    private function appliance(array $input): ?array
    {
        $key = trim(TextInput::get($input, 'appliance_key'));
        if ($key === '') {
            return null;
        }
        $this->catalogue ??= new ApplianceCatalogue();
        return $this->catalogue->find($key) ?? throw new ValidationException('Unknown appliance_key.');
    }

    /**
     * @param array<string, mixed> $input
     * @param array{name: string, category: string, typical_watts: int}|null $appliance fills in what the request leaves out
     * @return array{0: int, 1: string, 2: string, 3: int, 4: string, 5: string} zone, name, category, watts, priority, watt source
     */
    private function validateInput(array $input, ?array $appliance): array
    {
        $rawZoneId = $input['zone_id'] ?? null;
        if (!is_int($rawZoneId) && !(is_string($rawZoneId) && ctype_digit($rawZoneId))) {
            throw new ValidationException('A valid zone_id is required.');
        }
        $zoneId = (int) $rawZoneId;
        if ($zoneId <= 0) {
            throw new ValidationException('A valid zone_id is required.');
        }

        $name = trim(TextInput::get($input, 'name'));
        if ($name === '' && $appliance !== null) {
            $name = $appliance['name'];
        }
        if ($name === '') {
            throw new ValidationException('Device name is required.');
        }
        if (mb_strlen($name) > 100) {
            throw new ValidationException('Device name must be 100 characters or fewer.');
        }

        $category = strtoupper(trim(TextInput::get($input, 'category')));
        if ($category === '' && $appliance !== null) {
            $category = $appliance['category'];
        }
        if (!DeviceCategories::isKnown($category)) {
            throw new ValidationException(
                'Invalid category. Allowed: ' . implode(', ', DeviceCategories::ALL) . '.'
            );
        }

        [$ratedWatt, $wattSource] = self::ratedWatt($input, $appliance);

        $priority = strtoupper(trim(TextInput::get($input, 'priority', 'LOW')));
        if (!in_array($priority, self::ALLOWED_PRIORITIES, true)) {
            throw new ValidationException('Invalid priority. Allowed: HIGH, LOW.');
        }

        return [$zoneId, $name, $category, $ratedWatt, $priority, $wattSource];
    }

    /**
     * rated_watt as printed on the label, or amps for a label that shows only A (220 x A, an
     * estimate), or else the catalogue entry's typical watts. Not both rated_watt and amps.
     *
     * @param array<string, mixed> $input
     * @param array{typical_watts: int}|null $appliance
     * @return array{0: int, 1: string} watts and watt_source
     */
    private static function ratedWatt(array $input, ?array $appliance): array
    {
        $given = static fn (string $key): bool => array_key_exists($key, $input) && $input[$key] !== null && $input[$key] !== '';
        if ($given('rated_watt') && $given('amps')) {
            throw new ValidationException('Give rated_watt or amps, not both.');
        }

        if ($given('amps')) {
            $rawAmps = $input['amps'];
            $amps = match (true) {
                is_int($rawAmps), is_float($rawAmps) => (float) $rawAmps,
                is_string($rawAmps) && preg_match('/^\d{1,3}(\.\d{1,3})?\z/', $rawAmps) === 1 => (float) $rawAmps,
                default => null,
            };
            $watts = $amps === null || !is_finite($amps) ? 0 : RatedWatts::fromAmps($amps);
            if ($watts < RatedWatts::MIN || $watts > RatedWatts::MAX) {
                throw new ValidationException('amps must be a number that gives 1 to 20000 W at 220 V (about 0.01 to 90.9 A).');
            }
            return [$watts, RatedWatts::AMPS_ESTIMATE];
        }

        if (!$given('rated_watt') && $appliance !== null) {
            return [$appliance['typical_watts'], RatedWatts::TYPICAL];
        }

        $rawWatt = $input['rated_watt'] ?? null;
        if (is_bool($rawWatt) || (!is_int($rawWatt) && !(is_string($rawWatt) && preg_match('/^\d+$/', $rawWatt)))) {
            throw new ValidationException('rated_watt must be a whole number from 1 to 20000.');
        }
        $ratedWatt = (int) $rawWatt;
        if ($ratedWatt < RatedWatts::MIN || $ratedWatt > RatedWatts::MAX) {
            throw new ValidationException('rated_watt must be a whole number from 1 to 20000.');
        }
        return [$ratedWatt, RatedWatts::LABEL];
    }
}
