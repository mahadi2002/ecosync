<?php
declare(strict_types=1);

namespace App\Services;

use App\Database;
use App\Energy\Prices;
use App\Exceptions\ConflictException;
use App\Exceptions\ForbiddenException;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Http\TextInput;
use App\Models\User;
use App\Repositories\PlacePlanRepository;
use App\Repositories\SiteRepository;
use Closure;
use PDO;
use Throwable;

/**
 * A place's plan (CR-005): one room, one home, one floor or a whole building. The owner changes it as the
 * need grows or shrinks. Going down never deletes: the rooms outside the new plan are set aside, switched off
 * and no longer counted, with their devices, schedules and history kept. Going up brings them back.
 *
 * The building builder fills a building floor by floor: how many rooms, which kind, and each room gets the
 * usual equipment of its kind (RoomKits). Everything is checked first and saved in one transaction.
 */
final class PlacePlanService
{
    /** Smallest first. */
    public const LEVELS = ['ROOM', 'HOME', 'FLOOR', 'BUILDING'];
    private const BUILDING_TYPES = ['OFFICE_BUILDING', 'SOCIETY', 'CAMPUS', 'OTHER'];
    public const MAX_FLOORS = 30;
    public const MAX_ROOMS_PER_FLOOR = 36;
    public const MAX_ROOMS = 400;

    private readonly PDO $pdo;
    private readonly PlacePlanRepository $plans;
    /** @var array<string, string>|null place type => its electricity price in words */
    private ?array $priceNotes = null;

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo ?? Database::connection();
        $this->plans = new PlacePlanRepository($this->pdo);
    }

    /**
     * What the page shows: the user's places with their level, floors, rooms and what is set aside.
     *
     * @return array{places: list<array<string, mixed>>, kits: list<array<string, mixed>>, limits: array<string, int>}
     */
    public function overview(User $user): array
    {
        self::requireOwnerAccount($user);
        return [
            'places' => array_map($this->describe(...), $this->plans->places($user->id)),
            'kits' => RoomKits::options(),
            'limits' => ['floors' => self::MAX_FLOORS, 'rooms_per_floor' => self::MAX_ROOMS_PER_FLOOR, 'rooms' => self::MAX_ROOMS],
        ];
    }

    /**
     * Changes the level. ROOM needs keep_room_id when the place has more than one room; HOME and FLOOR need
     * keep_floor_id when it has more than one floor.
     *
     * @param array<string, mixed> $input {site_id, level, keep_room_id?, keep_floor_id?}
     * @return array<string, mixed> the place after the change
     */
    public function change(array $input, User $user): array
    {
        self::requireOwnerAccount($user);
        $level = strtoupper(trim(TextInput::get($input, 'level')));
        if (!in_array($level, self::LEVELS, true)) {
            throw new ValidationException('Choose a plan: ' . implode(', ', self::LEVELS) . '.');
        }
        $id = $this->owned($input, $user)['id'];
        return $this->inTransaction(function () use ($id, $level, $input, $user): array {
            $this->plans->lockSite($id);
            $place = $this->place($id, $user);
            if ($place['is_default']) {
                throw new ConflictException('This building runs the scenarios, so it stays a building.');
            }
            $level === 'BUILDING' ? $this->bringBack($place, null) : $this->shrink($place, $level, $input, $user);
            $next = self::nextType($level, $place['type'], $this->plans->typeBefore($id));
            $this->plans->setType($id, $next['type'], $next['type_label']);
            $this->plans->dropParkedSiteIfEmpty($id);
            return $this->describe($this->place($id, $user));
        });
    }

    /**
     * Lets a place's rules run, or stops them all there (audit J-2). The UIU building's always run.
     *
     * @param array<string, mixed> $input {site_id, auto_rules}
     * @return array<string, mixed> the place after the change
     */
    public function setAutoRules(array $input, User $user): array
    {
        self::requireOwnerAccount($user);
        $on = $input['auto_rules'] ?? null;
        if (!is_bool($on)) {
            throw new ValidationException('auto_rules must be true or false.');
        }
        $place = $this->owned($input, $user);
        if ($place['is_default']) {
            throw new ConflictException('The energy rules always run in this building. Switch single rules on or off on the Rules page.');
        }
        if ($on) {
            PlaceRuleService::create($this->pdo)->addSuggestionsIfNone($place['id'], $user); // else nothing would run
        }
        $this->plans->setAutoRules($place['id'], $on);
        return $this->describe($this->place($place['id'], $user));
    }

    /**
     * Who updates the rooms by QR code: with a code only the caretakers who have it (a new code ends the passes of the old
     * one), with null everybody again.
     *
     * @param array<string, mixed> $input {site_id, caretaker_code: "6 digits" | null}
     * @return array<string, mixed> the place after the change
     */
    public function setCaretakerCode(array $input, User $user): array
    {
        self::requireOwnerAccount($user);
        $place = $this->owned($input, $user);
        $code = $input['caretaker_code'] ?? null;
        $this->plans->setCaretakerCode($place['id'], $code === null ? null : CaretakerPass::hash($code));
        return $this->describe($this->place($place['id'], $user));
    }

    /**
     * Adds floors full of equipped rooms to a building, or makes the building first (name, no site_id).
     * A room that already exists by name is left as it is, so sending the same floors twice adds nothing.
     *
     * @param array<string, mixed> $input {site_id | name, floors: [{label, rooms, first_number?, kind}], shared?}
     * @return array{place: array<string, mixed>, floors: int, rooms: int, devices: int, skipped: int}
     */
    public function build(array $input, User $user): array
    {
        self::requireOwnerAccount($user);
        $floors = self::floors($input);
        $shared = ($input['shared'] ?? false) === true;
        $isNew = !isset($input['site_id']);
        $name = $isNew ? self::text($input, 'name', 'The name of the building', 100) : '';
        $id = $isNew ? null : $this->owned($input, $user)['id'];

        return $this->inTransaction(function () use ($floors, $shared, $name, $id, $user): array {
            $id ??= (new SiteRepository($this->pdo))->createSite($name, 'OFFICE_BUILDING', $user->id);
            $this->plans->lockSite($id);
            $place = $this->place($id, $user);
            if (!in_array($place['type'], self::BUILDING_TYPES, true)) {
                throw new ConflictException('Change this place to a building first, then add floors.');
            }
            $names = [];
            foreach ($this->plans->rooms($id) as $room) {
                $names[mb_strtolower($room['name'])] = true;
            }
            $added = ['floors' => 0, 'rooms' => 0, 'devices' => 0, 'skipped' => 0];
            $devices = [];
            $sites = new SiteRepository($this->pdo);
            foreach ($floors as $floor) {
                $rooms = [];
                for ($i = 0; $i < $floor['rooms']; $i++) {
                    $rooms[] = ['Room ' . ($floor['first'] + $i), RoomKits::zoneType($floor['kind']), RoomKits::devices($floor['kind'])];
                }
                if ($shared) {
                    $rooms[] = [mb_substr($floor['label'], 0, 90) . ' corridor', 'COMMON', RoomKits::corridor()];
                }
                $floorId = $this->plans->floorId($id, $floor['label']);
                $order = $floor['order'] ?? ($floorId === null ? $sites->nextSortOrder($id) : $this->plans->floorOrder($floorId));
                if ($floorId === null) {
                    $floorId = $this->plans->addFloor($id, $floor['label'], $order);
                    $added['floors']++;
                }
                $unitId = $this->plans->unitId($floorId, $floor['label']) ?? $this->plans->addUnit($floorId, $id, $floor['label'], 'OTHER');
                foreach ($rooms as [$roomName, $type, $kit]) {
                    if (isset($names[mb_strtolower($roomName)])) {
                        $added['skipped']++;
                        continue;
                    }
                    $names[mb_strtolower($roomName)] = true;
                    $zoneId = $this->plans->addRoom($id, $unitId, $roomName, $order, $type);
                    $added['rooms']++;
                    foreach ($kit as $device) {
                        $devices[] = ['zone_id' => $zoneId] + $device;
                    }
                }
            }
            if ($this->plans->countRooms($user->id) > self::MAX_ROOMS) { // set-aside rooms count too; the throw undoes the insert
                throw new ConflictException('One account can have up to ' . self::MAX_ROOMS . ' rooms, set-aside rooms included.');
            }
            $this->plans->addDevices($devices);
            if ($this->plans->countDevices($user->id) > DeviceService::MAX_PER_ACCOUNT) {
                throw new ConflictException('One account can have up to ' . number_format(DeviceService::MAX_PER_ACCOUNT) . ' devices. Add fewer rooms, or choose rooms without devices.');
            }
            $added['devices'] = count($devices);
            return ['place' => $this->describe($this->place($id, $user))] + $added;
        });
    }

    /**
     * @param array{id: int, type: string, parked_id: ?int} $place
     * @param array<string, mixed> $input
     */
    private function shrink(array $place, string $level, array $input, User $user): void
    {
        $id = $place['id'];
        $floors = $this->plans->floors($id);
        $rooms = $this->plans->rooms($id);
        if ($floors === [] || ($level === 'ROOM' && $rooms === [])) {
            return; // nothing to choose from yet: only the type changes
        }
        $keepRoom = null;
        if ($level === 'ROOM') {
            $keepRoom = self::pick($rooms, $input, 'keep_room_id', 'room');
            $keepFloorId = $keepRoom['floor_id'] ?? throw new ConflictException('Put this room on a floor first.');
        } else {
            $keepFloorId = self::pick($floors, $input, 'keep_floor_id', 'floor')['id'];
        }
        $keepFloor = array_values(array_filter($floors, static fn (array $f): bool => $f['id'] === $keepFloorId))[0];

        $leaving = array_filter($floors, static fn (array $f): bool => $f['id'] !== $keepFloorId);
        $leavingRooms = $keepRoom === null ? [] : array_filter(
            $rooms,
            static fn (array $r): bool => $r['floor_id'] === $keepFloorId && $r['id'] !== $keepRoom['id']
        );
        if ($leaving !== [] || $leavingRooms !== []) {
            $parked = $this->plans->parkedSite($id);
            foreach ($leaving as $floor) {
                $this->plans->moveFloor($floor['id'], $floor['label'], $parked);
            }
            foreach ($leavingRooms as $room) {
                $this->plans->moveRoom($room['id'], $parked);
            }
            if ($this->plans->realDevices($parked) > 0) {
                throw new ConflictException('One of the rooms to set aside has a real, connected device. Remove that device first, so nothing is left running without you.');
            }
            $this->plans->switchAllOff($parked, $user->id);
        }
        if ($level !== 'ROOM') {
            $this->bringBack($this->place($id, $user), $keepFloor['label']); // from one room up to its home or floor
        }
    }

    /**
     * @param array{id: int, parked_id: ?int} $place
     * @param string|null $onlyFloor null: everything set aside
     */
    private function bringBack(array $place, ?string $onlyFloor): void
    {
        if ($place['parked_id'] === null) {
            return;
        }
        foreach ($this->plans->floors($place['parked_id']) as $floor) {
            if ($onlyFloor === null || $floor['label'] === $onlyFloor) {
                $this->plans->moveFloor($floor['id'], $floor['label'], $place['id']);
            }
        }
    }

    /**
     * With rooms set aside the place takes back what it was: a society or a mosque that grows back is one again. A kind
     * chosen meanwhile that fits the level stays.
     *
     * @param array{type: string, type_label: ?string}|null $was
     * @return array{type: string, type_label: ?string}
     */
    private static function nextType(string $level, string $type, ?array $was): array
    {
        return $was !== null && self::typeFor($level, $type) !== $type && self::typeFor($level, $was['type']) === $was['type'] ? $was : ['type' => self::typeFor($level, $type), 'type_label' => null];
    }

    /** A place keeps a type that already fits the level: a society stays a society. */
    private static function typeFor(string $level, string $type): string
    {
        return match ($level) {
            'ROOM', 'HOME' => $type === 'FLAT' ? 'FLAT' : 'HOME',
            'FLOOR' => 'OFFICE_FLOOR',
            default => in_array($type, self::BUILDING_TYPES, true) ? $type : 'OFFICE_BUILDING',
        };
    }

    /**
     * @param array{id: int, name: string, type: string, type_label: ?string, is_default: bool, auto_rules: bool, caretakers: bool, parked_id: ?int} $place
     * @return array<string, mixed>
     */
    private function describe(array $place): array
    {
        $rooms = $this->plans->rooms($place['id']);
        $prices = $this->priceNotes ??= Prices::notesByType($this->pdo);
        $aside = $place['parked_id'] === null ? [] : $this->plans->rooms($place['parked_id']);
        $was = $this->plans->typeBefore($place['id']);
        $level = match (true) {
            in_array($place['type'], self::BUILDING_TYPES, true) => 'BUILDING',
            $place['type'] === 'OFFICE_FLOOR' => 'FLOOR',
            default => count($rooms) === 1 ? 'ROOM' : 'HOME',
        };
        return [
            'id' => $place['id'],
            'name' => $place['name'],
            'type' => $place['type'],
            'level' => $level,
            'can_change' => !$place['is_default'],
            'prices' => array_combine(self::LEVELS, array_map(static fn (string $l): string => $prices[self::nextType($l, $place['type'], $was)['type']] ?? '', self::LEVELS)),
            'auto_rules' => $place['is_default'] || $place['auto_rules'],
            'caretakers' => $place['caretakers'],
            'floors' => $this->plans->floors($place['id']),
            'rooms' => $rooms,
            'devices' => array_sum(array_column($rooms, 'devices')),
            'set_aside' => ['rooms' => count($aside), 'devices' => array_sum(array_column($aside, 'devices')), 'names' => array_slice(array_column($aside, 'name'), 0, 6), 'safety' => array_merge(...array_column($aside, 'safety'))],
        ];
    }

    /**
     * @param array<string, mixed> $input
     * @return array{id: int, name: string, type: string, type_label: ?string, is_default: bool, auto_rules: bool, caretakers: bool, parked_id: ?int}
     */
    private function owned(array $input, User $user): array
    {
        $raw = $input['site_id'] ?? null;
        if (!is_int($raw) || $raw < 1) {
            throw new ValidationException('site_id must be a positive number.');
        }
        return $this->place($raw, $user);
    }

    /** @return array{id: int, name: string, type: string, type_label: ?string, is_default: bool, auto_rules: bool, caretakers: bool, parked_id: ?int} */
    private function place(int $id, User $user): array
    {
        foreach ($this->plans->places($user->id) as $place) {
            if ($place['id'] === $id) {
                return $place;
            }
        }
        throw new NotFoundException('Place not found.'); // someone else's place looks the same as none
    }

    /**
     * @template T of array{id: int}
     * @param list<T> $items
     * @param array<string, mixed> $input
     * @return T
     */
    private static function pick(array $items, array $input, string $key, string $what): array
    {
        if (count($items) === 1) {
            return $items[0];
        }
        foreach ($items as $item) {
            if ($item['id'] === ($input[$key] ?? null)) {
                return $item;
            }
        }
        throw new ValidationException("Choose the $what to keep.");
    }

    /**
     * @param array<string, mixed> $input
     * @return list<array{label: string, rooms: int, first: int, kind: string, order: ?int}>
     */
    private static function floors(array $input): array
    {
        $raw = $input['floors'] ?? null;
        if (!is_array($raw) || !array_is_list($raw) || $raw === [] || count($raw) > self::MAX_FLOORS) {
            throw new ValidationException('Send 1 to ' . self::MAX_FLOORS . ' floors.');
        }
        $floors = [];
        $labels = [];
        foreach ($raw as $i => $row) {
            $where = 'Floor row ' . ($i + 1);
            if (!is_array($row)) {
                throw new ValidationException("$where is not valid.");
            }
            $label = self::text($row, 'label', "$where: the name", 50);
            if (isset($labels[mb_strtolower($label)])) {
                throw new ValidationException("Two floors are called \"$label\".");
            }
            $labels[mb_strtolower($label)] = true;
            $kind = strtoupper(trim(TextInput::get($row, 'kind')));
            if (!RoomKits::exists($kind)) {
                throw new ValidationException("$label: choose what kind of rooms it has.");
            }
            $floors[] = [
                'label' => $label,
                'rooms' => self::whole($row, 'rooms', 0, self::MAX_ROOMS_PER_FLOOR, "$label: rooms"),
                'first' => self::whole($row, 'first_number', 0, 9999, "$label: first room number"),
                'kind' => $kind,
                'order' => self::order($label),
            ];
        }
        return $floors;
    }

    /** Where a floor called "Ground floor", "Floor 3" or "Basement" goes; null for any other name: on top. */
    private static function order(string $label): ?int
    {
        return match (true) {
            preg_match('/^basement/i', $label) === 1 => -1,
            preg_match('/^ground/i', $label) === 1 => 0,
            preg_match('/^floor (\d{1,2})$/i', $label, $m) === 1 => (int) $m[1],
            default => null,
        };
    }

    /** @param array<string, mixed> $row */
    private static function whole(array $row, string $key, int $min, int $max, string $what): int
    {
        $value = $row[$key] ?? null;
        if (!is_int($value) || $value < $min || $value > $max) {
            throw new ValidationException("$what must be a whole number from $min to $max.");
        }
        return $value;
    }

    /** @param array<string, mixed> $input */
    private static function text(array $input, string $key, string $what, int $max): string
    {
        $value = trim(TextInput::get($input, $key));
        if ($value === '' || mb_strlen($value) > $max) {
            throw new ValidationException("$what must be 1 to $max characters.");
        }
        return $value;
    }

    private static function requireOwnerAccount(User $user): void
    {
        if (!$user->isActive() || $user->isAccountManager() || DemoAccountService::isDemo($user)) {
            throw new ForbiddenException('This account has no place of its own.');
        }
    }

    /**
     * @template T
     * @param Closure(): T $work
     * @return T
     */
    private function inTransaction(Closure $work): mixed
    {
        $this->pdo->beginTransaction();
        try {
            $result = $work();
            $this->pdo->commit();
            return $result;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }
}
