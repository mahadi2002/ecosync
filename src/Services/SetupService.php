<?php
declare(strict_types=1);

namespace App\Services;

use App\Database;
use App\Devices\ApplianceCatalogue;
use App\Devices\EnergyEstimate;
use App\Devices\RatedWatts;
use App\Exceptions\ForbiddenException;
use App\Exceptions\ValidationException;
use App\Http\TextInput;
use App\Models\User;
use App\Repositories\DeviceRepository;
use App\Repositories\SettingsRepository;
use App\Repositories\SiteRepository;
use App\Repositories\SolarRepository;
use App\Repositories\ZoneRepository;
use PDO;
use Throwable;

/**
 * The set-up wizard (SCRUM-112): one request describes a place (a home, a flat, an office floor,
 * an office building or a society), its floors, units, rooms and appliances. This class checks the
 * whole description first, then saves it through SiteService, ZoneService and DeviceService inside
 * one transaction, so a set-up that fails half way leaves no rows behind. The permission rules are
 * those services' own: any ACTIVE user creates a site and then manages it.
 *
 * A home or a flat sends its rooms only; it gets one floor and one unit, named after the place.
 * Every other type sends floors, each with units, each with rooms.
 *
 * Hours a day are used for the estimate only; the devices table keeps no hours.
 * SCRUM-124: an optional solar_kw (rooftop solar in kW) is saved on the new site.
 */
final class SetupService
{
    public const PLACE_TYPES = ['HOME', 'FLAT', 'OFFICE_BUILDING', 'OFFICE_FLOOR', 'SOCIETY', 'OTHER'];
    private const SINGLE_UNIT_TYPES = ['HOME', 'FLAT'];
    /** SCRUM-120: a home or flat is managed whole, or as just one room. */
    public const SCOPES = ['WHOLE', 'ROOM'];
    public const MAX_FLOORS = 50;
    public const MAX_UNITS_PER_FLOOR = 50;
    public const MAX_ROOMS_PER_UNIT = 30;
    public const MAX_APPLIANCES_PER_ROOM = 30;
    public const MAX_COUNT = 50;
    public const MAX_HOURS = 24;
    public const MAX_DEVICES = 500;
    /** Leaves room for " 50" when a count numbers the devices. */
    private const MAX_APPLIANCE_NAME = 90;
    private const SINGLE_FLOOR_LABEL = 'Main floor';
    private const DEFAULT_TARIFF = 8.0;

    private PDO $pdo;
    private SiteRepository $sites;
    private SiteService $siteService;
    private ZoneService $zoneService;
    private DeviceService $deviceService;
    private ApplianceCatalogue $catalogue;
    private SettingsRepository $settings;

    public function __construct(?PDO $pdo = null, ?ApplianceCatalogue $catalogue = null)
    {
        $this->pdo = $pdo ?? Database::connection();
        $this->catalogue = $catalogue ?? new ApplianceCatalogue();
        $this->sites = new SiteRepository($this->pdo);
        $this->siteService = new SiteService($this->sites);
        $this->zoneService = new ZoneService(new ZoneRepository($this->pdo));
        $this->deviceService = new DeviceService(new DeviceRepository($this->pdo), $this->catalogue);
        $this->settings = new SettingsRepository($this->pdo);
    }

    /**
     * True for an ACTIVE User (not an account manager, CR-002) who is not the demo account and has created no
     * site yet: the login page then opens the wizard.
     */
    public function needsSetup(User $user): bool
    {
        return $user->isActive()
            && !$user->isAccountManager()
            && !DemoAccountService::isDemo($user)
            && $this->sites->countSitesCreatedBy($user->id) === 0;
    }

    /**
     * What the wizard needs before it starts.
     *
     * @return array{needs_setup: bool, can_save: bool, tariff_bdt_per_kwh: float, days_per_month: int, place_types: list<string>, unit_types: list<string>, room_types: list<string>, limits: array<string, int>}
     */
    public function options(User $user): array
    {
        return [
            'needs_setup' => $this->needsSetup($user),
            'can_save' => $user->isActive() && !$user->isAccountManager() && !DemoAccountService::isDemo($user),
            'tariff_bdt_per_kwh' => $this->tariff(),
            'days_per_month' => EnergyEstimate::DAYS_PER_MONTH,
            'place_types' => self::PLACE_TYPES,
            'scopes' => self::SCOPES,
            'unit_types' => SiteService::UNIT_TYPES,
            'room_types' => ZoneService::ALLOWED_TYPES,
            'limits' => [
                'floors' => self::MAX_FLOORS,
                'units_per_floor' => self::MAX_UNITS_PER_FLOOR,
                'rooms_per_unit' => self::MAX_ROOMS_PER_UNIT,
                'appliances_per_room' => self::MAX_APPLIANCES_PER_ROOM,
                'count' => self::MAX_COUNT,
                'hours' => self::MAX_HOURS,
                'devices' => self::MAX_DEVICES,
            ],
        ];
    }

    /**
     * Checks and saves the whole wizard in one transaction.
     *
     * @param array<string, mixed> $input {type, name, rooms: [...]} for a home or flat, {type, name, floors: [...]} otherwise
     * @return array{site: array<string, mixed>, floors: int, units: int, rooms: int, devices: int, estimate: array<string, float|int>}
     */
    public function save(array $input, User $actor): array
    {
        if (!$actor->isActive() || $actor->isAccountManager() || DemoAccountService::isDemo($actor)) {
            throw new ForbiddenException('This account cannot save a place.');
        }
        $plan = $this->plan($input);
        $solarKw = SolarService::amount($input['solar_kw'] ?? null, 'Rooftop solar (kW)', SolarService::MAX_KW); // SCRUM-124

        $counts = ['floors' => 0, 'units' => 0, 'rooms' => 0, 'devices' => 0];
        $dailyKwh = 0.0;
        $this->pdo->beginTransaction();
        try {
            $site = $this->siteService->createSite(['name' => $plan['name'], 'type' => $plan['type'], 'type_label' => $plan['type_label']], $actor);
            if ($solarKw !== null) {
                (new SolarRepository($this->pdo))->setSolar($site['id'], $solarKw, null);
                $site['solar_kw'] = $solarKw;
            }
            foreach ($plan['floors'] as $floor) {
                $savedFloor = $this->siteService->createFloor(['site_id' => $site['id'], 'label' => $floor['label']], $actor);
                $counts['floors']++;
                foreach ($floor['units'] as $unit) {
                    $savedUnit = $this->siteService->createUnit(['floor_id' => $savedFloor['id'], 'name' => $unit['name'], 'type' => $unit['type']], $actor);
                    $counts['units']++;
                    foreach ($unit['rooms'] as $room) {
                        $zone = $this->zoneService->create(['name' => $room['name'], 'type' => $room['type'], 'unit_id' => $savedUnit['id']], $actor);
                        $counts['rooms']++;
                        foreach ($room['devices'] as $device) {
                            $saved = $this->deviceService->create(['zone_id' => $zone['id']] + $device['input'], $actor);
                            $counts['devices']++;
                            $dailyKwh += EnergyEstimate::dailyKwh((int) $saved['rated_watt'], $device['hours']);
                        }
                    }
                }
            }
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        return ['site' => $site] + $counts + ['estimate' => EnergyEstimate::summary($dailyKwh, $this->tariff())];
    }

    /**
     * The checked set-up: every name trimmed and in range, room names unique in the site, and each
     * appliance row turned into the devices to create, numbered when there are several.
     *
     * @param array<string, mixed> $input
     * @return array{name: string, type: string, type_label: ?string, floors: list<array{label: string, units: list<array{name: string, type: string, rooms: list<array{name: string, type: string, devices: list<array{input: array<string, mixed>, hours: float}>}>}>}>}
     */
    public function plan(array $input): array
    {
        $type = strtoupper(trim(TextInput::get($input, 'type')));
        if (!in_array($type, self::PLACE_TYPES, true)) {
            throw new ValidationException('Choose the type of place: ' . implode(', ', self::PLACE_TYPES) . '.');
        }
        $name = self::text($input, 'name', 'The name of the place', 100);
        $typeLabel = $type === 'OTHER' ? self::text($input, 'type_label', 'The kind of place', 50) : null;
        $budget = self::MAX_DEVICES;

        if (in_array($type, self::SINGLE_UNIT_TYPES, true)) {
            if (array_key_exists('floors', $input)) {
                throw new ValidationException('A home or a flat sends its rooms, not floors.');
            }
            $scope = strtoupper(trim(TextInput::get($input, 'scope', 'WHOLE')));
            if (!in_array($scope, self::SCOPES, true)) {
                throw new ValidationException('Choose the whole home or one room.');
            }
            if ($scope === 'ROOM' && is_array($input['rooms'] ?? null) && count($input['rooms']) !== 1) {
                throw new ValidationException('One room means exactly one room. Choose the whole home to add more.');
            }
            $unitType = $type === 'FLAT' ? 'FLAT' : 'OTHER';
            // One room: exactly one site, floor, unit and room (SCRUM-120).
            $rooms = $this->rooms($input, $name, $budget, $scope === 'ROOM' ? 1 : self::MAX_ROOMS_PER_UNIT);
            $floors = [['label' => self::SINGLE_FLOOR_LABEL, 'units' => [['name' => $name, 'type' => $unitType, 'rooms' => $rooms]]]];
        } else {
            if (array_key_exists('rooms', $input)) {
                throw new ValidationException('Add the rooms inside the units of each floor.');
            }
            $maxFloors = $type === 'OFFICE_FLOOR' ? 1 : self::MAX_FLOORS;
            $floors = [];
            $labels = [];
            foreach (self::list($input, 'floors', 'floor', 1, $maxFloors) as $f => $rawFloor) {
                $where = 'Floor ' . ($f + 1);
                $floor = self::object($rawFloor, $where);
                $label = self::text($floor, 'label', "$where: the label", 50);
                $key = mb_strtolower($label);
                if (isset($labels[$key])) {
                    throw new ValidationException("Two floors are called \"$label\". Give each floor its own label.");
                }
                $labels[$key] = true;
                $units = [];
                $unitNames = [];
                foreach (self::list($floor, 'units', "unit on $label", 1, self::MAX_UNITS_PER_FLOOR) as $u => $rawUnit) {
                    $unitWhere = "$label, unit " . ($u + 1);
                    $unit = self::object($rawUnit, $unitWhere);
                    $unitName = self::text($unit, 'name', "$unitWhere: the name", 100);
                    $unitKey = mb_strtolower($unitName);
                    if (isset($unitNames[$unitKey])) {
                        throw new ValidationException("$label has two units called \"$unitName\".");
                    }
                    $unitNames[$unitKey] = true;
                    $unitType = array_key_exists('type', $unit) ? strtoupper(trim(TextInput::get($unit, 'type'))) : 'OTHER';
                    if (!in_array($unitType, SiteService::UNIT_TYPES, true)) {
                        throw new ValidationException("$label, $unitName: choose a unit type (" . implode(', ', SiteService::UNIT_TYPES) . ').');
                    }
                    $units[] = ['name' => $unitName, 'type' => $unitType, 'rooms' => $this->rooms($unit, "$label, $unitName", $budget)];
                }
                $floors[] = ['label' => $label, 'units' => $units];
            }
        }

        return ['name' => $name, 'type' => $type, 'type_label' => $typeLabel, 'floors' => self::uniqueRoomNames($floors)];
    }

    /**
     * @param array<string, mixed> $parent
     * @return list<array{name: string, type: string, devices: list<array{input: array<string, mixed>, hours: float}>}>
     */
    private function rooms(array $parent, string $where, int &$budget, int $maxRooms = self::MAX_ROOMS_PER_UNIT): array
    {
        $rooms = [];
        $names = [];
        foreach (self::list($parent, 'rooms', "room in $where", 1, $maxRooms) as $r => $rawRoom) {
            $roomWhere = "$where, room " . ($r + 1);
            $room = self::object($rawRoom, $roomWhere);
            $name = self::text($room, 'name', "$roomWhere: the name", 100);
            $key = mb_strtolower($name);
            if (isset($names[$key])) {
                throw new ValidationException("$where has two rooms called \"$name\". Give each room its own name.");
            }
            $names[$key] = true;
            $type = strtoupper(trim(TextInput::get($room, 'type', 'HOME_ROOM')));
            if (!in_array($type, ZoneService::ALLOWED_TYPES, true)) {
                throw new ValidationException("$where, $name: choose a room type (" . implode(', ', ZoneService::ALLOWED_TYPES) . ').');
            }
            $rooms[] = ['name' => $name, 'type' => $type, 'devices' => $this->devices($room, "$where, $name", $budget)];
        }
        return $rooms;
    }

    /**
     * Each appliance row becomes `count` devices. When a room has more than one device with the
     * same name they are numbered: "Ceiling fan 1", "Ceiling fan 2".
     *
     * @param array<string, mixed> $room
     * @return list<array{input: array<string, mixed>, hours: float}>
     */
    private function devices(array $room, string $where, int &$budget): array
    {
        if (!array_key_exists('appliances', $room) || $room['appliances'] === null) {
            return [];
        }
        $rows = [];
        $perName = [];
        foreach (self::list($room, 'appliances', "appliance in $where", 0, self::MAX_APPLIANCES_PER_ROOM) as $a => $rawRow) {
            $rowWhere = "$where, appliance " . ($a + 1);
            $row = self::object($rawRow, $rowWhere);
            $key = trim(TextInput::get($row, 'appliance_key'));
            $entry = $this->catalogue->find($key) ?? throw new ValidationException("$rowWhere: choose an appliance from the list.");
            $name = trim(TextInput::get($row, 'name'));
            $name = $name === '' ? $entry['name'] : $name;
            if (mb_strlen($name) > self::MAX_APPLIANCE_NAME) {
                throw new ValidationException("$rowWhere: the name must be " . self::MAX_APPLIANCE_NAME . ' characters or fewer.');
            }
            $count = self::whole($row, 'count', 1, self::MAX_COUNT, "$where, $name: how many");
            $hours = self::hours($row, "$where, $name");
            $budget -= $count;
            if ($budget < 0) {
                throw new ValidationException('A set-up can add up to ' . self::MAX_DEVICES . ' appliances. Save this place in parts.');
            }
            $input = ['appliance_key' => $key, 'name' => $name];
            foreach (['rated_watt', 'amps'] as $field) {
                if (array_key_exists($field, $row) && $row[$field] !== null && $row[$field] !== '') {
                    $input[$field] = $row[$field];
                }
            }
            if (isset($input['rated_watt'], $input['amps'])) {
                throw new ValidationException("$where, $name: give watts or amps, not both.");
            }
            self::checkPower($input, "$where, $name");
            $rows[] = ['name' => $name, 'count' => $count, 'hours' => $hours, 'input' => $input];
            $nameKey = mb_strtolower($name);
            $perName[$nameKey] = ($perName[$nameKey] ?? 0) + $count;
        }

        $devices = [];
        $numbers = [];
        foreach ($rows as $row) {
            $nameKey = mb_strtolower($row['name']);
            for ($i = 0; $i < $row['count']; $i++) {
                $input = $row['input'];
                if ($perName[$nameKey] > 1) {
                    $numbers[$nameKey] = ($numbers[$nameKey] ?? 0) + 1;
                    $input['name'] = $row['name'] . ' ' . $numbers[$nameKey];
                }
                $devices[] = ['input' => $input, 'hours' => $row['hours']];
            }
        }
        return $devices;
    }

    /**
     * Room names must be unique in a site. A name used in more than one unit gets the unit's name
     * after it, "Bedroom (Flat 2A)", and the floor's too when two floors have units of that name.
     *
     * @param list<array{label: string, units: list<array{name: string, type: string, rooms: list<array{name: string, type: string, devices: list<array{input: array<string, mixed>, hours: float}>}>}>}> $floors
     * @return list<array{label: string, units: list<array{name: string, type: string, rooms: list<array{name: string, type: string, devices: list<array{input: array<string, mixed>, hours: float}>}>}>}>
     */
    private static function uniqueRoomNames(array $floors): array
    {
        $uses = [];
        $unitUses = [];
        foreach ($floors as $floor) {
            foreach ($floor['units'] as $unit) {
                $unitUses[mb_strtolower($unit['name'])] = ($unitUses[mb_strtolower($unit['name'])] ?? 0) + 1;
                foreach ($unit['rooms'] as $room) {
                    $uses[mb_strtolower($room['name'])] = ($uses[mb_strtolower($room['name'])] ?? 0) + 1;
                }
            }
        }
        foreach ($floors as &$floor) {
            foreach ($floor['units'] as &$unit) {
                $place = $unitUses[mb_strtolower($unit['name'])] > 1 ? "{$floor['label']}, {$unit['name']}" : $unit['name'];
                foreach ($unit['rooms'] as &$room) {
                    if ($uses[mb_strtolower($room['name'])] > 1) {
                        $suffix = " ($place)";
                        $room['name'] = mb_substr(mb_substr($room['name'], 0, max(1, 100 - mb_strlen($suffix))) . $suffix, 0, 100);
                    }
                }
                unset($room);
            }
            unset($unit);
        }
        unset($floor);
        return $floors;
    }

    private function tariff(): float
    {
        $value = $this->settings->all()['tariff_bdt_per_kwh'] ?? null;
        return is_numeric($value) && (float) $value >= 0 ? (float) $value : self::DEFAULT_TARIFF;
    }

    /** @param array<string, mixed> $input */
    private static function text(array $input, string $key, string $label, int $max): string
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
     * @return list<mixed>
     */
    private static function list(array $input, string $key, string $what, int $min, int $max): array
    {
        $value = $input[$key] ?? [];
        if (!is_array($value) || !array_is_list($value)) {
            throw new ValidationException("$key must be a list.");
        }
        if (count($value) < $min) {
            throw new ValidationException("Add at least one $what.");
        }
        if (count($value) > $max) {
            // SCRUM-129: "Add only one floor." and "Add up to 30 appliances in Bedroom.", not "Add up to 1 of each floor."
            throw new ValidationException($max === 1 ? "Add only one $what." : 'Add up to ' . $max . ' ' . (string) preg_replace('/^(\w+)/', '$1s', $what) . '.');
        }
        return $value;
    }

    /** @return array<string, mixed> */
    private static function object(mixed $value, string $where): array
    {
        if (!is_array($value) || ($value !== [] && array_is_list($value))) {
            throw new ValidationException("$where must be an object.");
        }
        return $value;
    }

    /** @param array<string, mixed> $input */
    private static function whole(array $input, string $key, int $min, int $max, string $label): int
    {
        $raw = $input[$key] ?? $min;
        $value = is_int($raw) || (is_string($raw) && preg_match('/^\d{1,6}\z/', $raw) === 1) ? (int) $raw : null;
        if ($value === null || $value < $min || $value > $max) {
            throw new ValidationException("$label must be a whole number from $min to $max.");
        }
        return $value;
    }

    /**
     * Watts from the label (a whole number from 1 to 20000) or amps that give that range at 220 V.
     * DeviceService checks them again; checking here first means nothing is written when one is wrong.
     *
     * @param array<string, mixed> $input
     */
    private static function checkPower(array $input, string $where): void
    {
        if (array_key_exists('rated_watt', $input)) {
            $raw = $input['rated_watt'];
            $watts = is_int($raw) || (is_string($raw) && preg_match('/^\d{1,5}\z/', $raw) === 1) ? (int) $raw : 0;
            if ($watts < RatedWatts::MIN || $watts > RatedWatts::MAX) {
                throw new ValidationException("$where: watts must be a whole number from " . RatedWatts::MIN . ' to ' . RatedWatts::MAX . '.');
            }
        }
        if (array_key_exists('amps', $input)) {
            $raw = $input['amps'];
            $amps = match (true) {
                is_int($raw), is_float($raw) => (float) $raw,
                is_string($raw) && preg_match('/^\d{1,3}(\.\d{1,3})?\z/', $raw) === 1 => (float) $raw,
                default => null,
            };
            $watts = $amps === null || !is_finite($amps) ? 0 : RatedWatts::fromAmps($amps);
            if ($watts < RatedWatts::MIN || $watts > RatedWatts::MAX) {
                throw new ValidationException("$where: amps must give 1 to 20000 W at 220 V (about 0.01 to 90.9 A).");
            }
        }
    }

    /** @param array<string, mixed> $row */
    private static function hours(array $row, string $where): float
    {
        $raw = $row['hours'] ?? null;
        $value = match (true) {
            is_int($raw), is_float($raw) => (float) $raw,
            is_string($raw) && preg_match('/^\d{1,2}(\.\d{1,2})?\z/', $raw) === 1 => (float) $raw,
            default => null,
        };
        if ($value === null || !is_finite($value) || $value < 0 || $value > self::MAX_HOURS) {
            throw new ValidationException("$where: hours a day must be a number from 0 to " . self::MAX_HOURS . '.');
        }
        return $value;
    }
}
