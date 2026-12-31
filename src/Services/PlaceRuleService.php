<?php
declare(strict_types=1);

namespace App\Services;

use App\Devices\DeviceCategories;
use App\Exceptions\ConflictException;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Models\User;
use App\Repositories\PlaceRuleRepository;
use PDO;

/**
 * The rules of a user's own places: they add what the Admins suggest, make their own, change, pause and remove them.
 * The Admins keep the list of suggestions, and never see which rules anybody uses (CR-002).
 */
final class PlaceRuleService
{
    public const MOST_RULES = 30;
    /** On top of the UIU building's keys: a rule that only follows the clock, and one that switches any device. */
    public const CONDITION_KEYS = [...RuleService::CONDITION_KEYS, 'ALWAYS'];
    public const ACTION_KEYS = [...RuleService::ACTION_KEYS, 'TURN_OFF', 'TURN_ON'];
    /** Never switched on with nobody asking: a stove, an iron or a heater may start a fire. */
    private const NEVER_ON = ['KITCHEN', 'HEATER', 'OTHER'];
    private const NEVER_OFF = ['REFRIGERATION'];

    public function __construct(private readonly PlaceRuleRepository $rules)
    {
    }

    public static function create(PDO $pdo): self
    {
        return new self(new PlaceRuleRepository($pdo));
    }

    /** @return array{places: list<array<string, mixed>>, suggestions: list<array<string, mixed>>} */
    public function overview(User $user): array
    {
        return [
            'places' => array_map(fn (array $p): array => $p + [
                'rules' => $this->rules->ofPlace($p['id']),
                'rooms' => $this->rules->rooms($p['id']),
                'devices' => $this->rules->devices($p['id']),
            ], $this->rules->places($user->id)),
            'suggestions' => $this->rules->suggestions(),
        ];
    }

    /**
     * A suggestion ({site_id, suggested_id}) or a rule of their own ({site_id, name, condition_key, ...}).
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed> the new rule
     */
    public function add(array $input, User $user): array
    {
        $place = $this->place($input['site_id'] ?? null, $user);
        $has = $this->rules->ofPlace($place['id']);
        if (count($has) >= self::MOST_RULES) {
            throw new ConflictException('A place can have at most ' . self::MOST_RULES . ' rules. Remove one first.');
        }
        $suggestedId = $input['suggested_id'] ?? null;
        if ($suggestedId !== null) {
            $found = array_values(array_filter($this->rules->suggestions(), static fn (array $s): bool => $s['id'] === $suggestedId));
            $values = ($found[0] ?? throw new NotFoundException('This suggestion is not offered any more.')) + ['enabled' => true];
        } else {
            $values = $this->validate($input, $place['id']);
        }
        self::assertNameIsFree($values['name'], null, $has);
        $id = $this->rules->add($place['id'], $user->id, $suggestedId === null ? null : (int) $suggestedId, $values);
        if ($has === []) {
            $this->rules->letRun($place['id']); // the first rule: that is the owner's yes to rules in this place
        }
        return $this->owned($id, $user);
    }

    /** Every suggestion at once, for a place that lets the rules run and has none yet. */
    public function addSuggestionsIfNone(int $siteId, User $user): void
    {
        if ($this->rules->ofPlace($siteId) !== []) {
            return;
        }
        foreach ($this->rules->suggestions() as $s) {
            $this->rules->add($siteId, $user->id, $s['id'], $s + ['enabled' => true]);
        }
    }

    /**
     * Fields not sent keep their value.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function change(int $id, array $input, User $user): array
    {
        $rule = $this->owned($id, $user);
        $values = $this->validate($input + $rule, $rule['site_id']);
        self::assertNameIsFree($values['name'], $id, $this->rules->ofPlace($rule['site_id']));
        $this->rules->save($id, $values);
        return $this->owned($id, $user);
    }

    public function remove(int $id, User $user): void
    {
        $this->rules->remove($this->owned($id, $user)['id']);
    }

    /** @return list<array<string, mixed>> for the Admins: also those not offered now */
    public function suggestions(): array
    {
        return $this->rules->suggestions(false);
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function saveSuggestion(?int $id, array $input): array
    {
        $all = $this->rules->suggestions(false);
        if ($id !== null) {
            $input += $this->suggestion($id);
        }
        $offered = $input['offered'] ?? true;
        if (!is_bool($offered)) {
            throw new ValidationException('offered must be true or false.');
        }
        $values = RuleService::validate(['enabled' => $offered] + $input);
        RuleService::assertWorks($values['condition_key'], $values['action_key']);
        self::assertNameIsFree($values['name'], $id, $all);
        return $this->suggestion($this->rules->saveSuggestion($id, $values));
    }

    public function removeSuggestion(int $id): void
    {
        if (!$this->rules->removeSuggestion($id)) {
            throw new NotFoundException('Suggestion not found.');
        }
    }

    /** @return array<string, mixed> */
    private function suggestion(int $id): array
    {
        foreach ($this->rules->suggestions(false) as $s) {
            if ($s['id'] === $id) {
                return $s;
            }
        }
        throw new NotFoundException('Suggestion not found.');
    }

    /** @return array{id: int, name: string, rules_on: bool} */
    private function place(mixed $siteId, User $user): array
    {
        foreach ($this->rules->places($user->id) as $place) {
            if ($place['id'] === $siteId) {
                return $place;
            }
        }
        throw new NotFoundException('Place not found'); // somebody else's looks the same as none
    }

    /** @return array<string, mixed> */
    private function owned(int $id, User $user): array
    {
        return $this->rules->find($id, $user->id) ?? throw new NotFoundException('Rule not found.');
    }

    /** @param list<array<string, mixed>> $others */
    private static function assertNameIsFree(string $name, ?int $id, array $others): void
    {
        foreach ($others as $other) {
            if ($other['id'] !== $id && mb_strtolower((string) $other['name']) === mb_strtolower($name)) {
                throw new ConflictException("A rule named \"$name\" already exists.");
            }
        }
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed> the columns of PlaceRuleRepository::save()
     */
    private function validate(array $input, int $siteId): array
    {
        $v = RuleService::validate($input, self::CONDITION_KEYS, self::ACTION_KEYS);
        RuleService::assertWorks($v['condition_key'], $v['action_key']);

        $zoneId = $input['zone_id'] ?? null;
        if ($zoneId !== null && !in_array($zoneId, array_column($this->rules->rooms($siteId), 'id'), true)) {
            throw new ValidationException('Choose a room of this place.');
        }

        $category = null;
        $deviceId = null;
        if (in_array($v['action_key'], ['TURN_OFF', 'TURN_ON'], true)) {
            $deviceId = $input['target_device_id'] ?? null;
            $category = $deviceId === null ? ($input['target_category'] ?? null) : null;
            $kind = $category;
            if ($deviceId !== null) {
                $device = array_values(array_filter($this->rules->devices($siteId), static fn (array $d): bool => $d['id'] === $deviceId))[0]
                    ?? throw new ValidationException('Choose a device of this place.');
                if ($device['safety_critical'] && $v['action_key'] === 'TURN_OFF') {
                    throw new ValidationException("{$device['name']} is safety-critical, so no rule may switch it off.");
                }
                $kind = $device['category'];
                $zoneId = null; // the device says which room
            }
            if (!is_string($kind) || !DeviceCategories::isKnown($kind)) {
                throw new ValidationException('Choose what the rule switches.');
            }
            if ($v['action_key'] === 'TURN_ON' && in_array($kind, self::NEVER_ON, true)) {
                throw new ValidationException('For safety, a rule never switches on kitchen appliances, heaters or unknown devices.');
            }
            if ($v['action_key'] === 'TURN_OFF' && in_array($kind, self::NEVER_OFF, true)) {
                throw new ValidationException('A rule never switches off a fridge or freezer, so food stays safe.');
            }
        }

        $from = self::time($input['from_time'] ?? null);
        $to = self::time($input['to_time'] ?? null);
        if (($from === null) !== ($to === null) || ($from !== null && $from === $to)) {
            throw new ValidationException('Choose both times, and two different ones, or none.');
        }
        if ($v['condition_key'] === 'ALWAYS' && $from === null) {
            throw new ValidationException('A rule that follows the clock needs a start and an end time.');
        }
        if ($v['condition_key'] !== 'ZONE_EMPTY') {
            $v['grace_minutes'] = 0; // only an empty room is measured in minutes
        }
        return $v + ['zone_id' => $zoneId, 'target_category' => $category, 'target_device_id' => $deviceId, 'from_time' => $from, 'to_time' => $to];
    }

    private static function time(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (!is_string($value) || preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $value) !== 1) {
            throw new ValidationException('Times are written as 22:00.');
        }
        return $value;
    }
}
