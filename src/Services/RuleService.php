<?php
declare(strict_types=1);

namespace App\Services;

use App\Http\TextInput;
use App\Exceptions\ConflictException;
use App\Exceptions\ForbiddenException;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Models\User;
use App\Repositories\RuleRepository;

/**
 * FR-11: the UIU building's rules. CR-002: only the building operator, its owner, changes them.
 * Every other place has its own rules (PlaceRuleService).
 */
final class RuleService
{
    /** The only keys the rule engine runs (seed.sql). A rule with another key would never fire. */
    public const CONDITION_KEYS = ['CARBON_HIGH', 'ZONE_EMPTY', 'SOLAR_HIGH', 'ZONE_OCCUPIED', 'CARBON_NOT_HIGH', 'ZONE_OCCUPIED_AND_HOT',
        'SOLAR_SURPLUS', 'PEAK_OVER_LIMIT']; // CR-003
    public const ACTION_KEYS = ['PAUSE_EV_CHARGERS', 'RAISE_AC_SETPOINT_2C', 'LIGHTS_OFF', 'START_DEFERRED_LOADS', 'LIGHTS_ON_OCCUPIED',
        'RESUME_EV_CHARGERS', 'RESTORE_AC_SETPOINT', 'AC_ON_OCCUPIED', 'RUN_ON_SURPLUS_SOLAR', 'PAUSE_EV_AT_PEAK',
        'AC_OFF_EMPTY', 'AC_ON_RETURN'];

    /** These act on the rooms where the condition holds, so they need a condition about rooms. */
    private const ROOM_ACTIONS = ['LIGHTS_OFF', 'LIGHTS_ON_OCCUPIED', 'AC_ON_OCCUPIED', 'AC_OFF_EMPTY', 'AC_ON_RETURN', 'RUN_ON_SURPLUS_SOLAR', 'PAUSE_EV_AT_PEAK'];
    private const ROOM_CONDITIONS = ['ZONE_EMPTY', 'ZONE_OCCUPIED', 'ZONE_OCCUPIED_AND_HOT', 'SOLAR_SURPLUS', 'PEAK_OVER_LIMIT'];

    private RuleRepository $rules;

    public function __construct(?RuleRepository $rules = null)
    {
        $this->rules = $rules ?? new RuleRepository();
    }

    /** @return list<array<string, mixed>> */
    public function list(): array
    {
        return $this->rules->findAll();
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function create(array $input, User $actor): array
    {
        $this->requireOperator($actor);
        $v = self::validate($input);
        if ($this->rules->findByName($v['name']) !== null) {
            throw new ConflictException("A rule named \"{$v['name']}\" already exists.");
        }
        $id = $this->rules->create($v['name'], $v['condition_key'], $v['action_key'], $v['priority'], $v['grace_minutes'], $v['enabled'], $actor->id);

        return $this->rules->findById($id) ?? [];
    }

    /**
     * Full edit; fields not sent keep their current value.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function update(int $id, array $input, User $actor): array
    {
        $this->requireOperator($actor);
        $existing = $this->rules->findById($id) ?? throw new NotFoundException('Rule not found.');
        $v = self::validate($input + $existing);
        $same = $this->rules->findByName($v['name']);
        if ($same !== null && $same['id'] !== $id) {
            throw new ConflictException("A rule named \"{$v['name']}\" already exists.");
        }
        $this->rules->update($id, $v['name'], $v['condition_key'], $v['action_key'], $v['priority'], $v['grace_minutes'], $v['enabled']);

        return $this->rules->findById($id) ?? [];
    }

    /** @return array<string, mixed> */
    public function setEnabled(int $id, mixed $enabled, User $actor): array
    {
        return $this->update($id, ['enabled' => $enabled], $actor);
    }

    /** @return array<string, mixed> */
    public function setPriority(int $id, mixed $priority, User $actor): array
    {
        return $this->update($id, ['priority' => $priority], $actor);
    }

    private function requireOperator(User $actor): void
    {
        if (!$this->rules->scopeFor($actor)->isOperator()) {
            throw new ForbiddenException('Only the building operator (the owner of the UIU Space) can change rules.');
        }
    }

    /**
     * @param array<string, mixed> $input
     * @param list<string> $conditions the condition keys allowed here
     * @param list<string> $actions
     * @return array{name: string, condition_key: string, action_key: string, priority: int, grace_minutes: int, enabled: bool}
     */
    public static function validate(array $input, array $conditions = self::CONDITION_KEYS, array $actions = self::ACTION_KEYS): array
    {
        $name = trim(TextInput::get($input, 'name'));
        if ($name === '') {
            throw new ValidationException('Rule name is required.');
        }
        if (mb_strlen($name) > 100) {
            throw new ValidationException('Rule name must be 100 characters or fewer.');
        }
        $condition = TextInput::get($input, 'condition_key');
        if (!in_array($condition, $conditions, true)) {
            throw new ValidationException('Unknown condition. Allowed: ' . implode(', ', $conditions) . '.');
        }
        $action = TextInput::get($input, 'action_key');
        if (!in_array($action, $actions, true)) {
            throw new ValidationException('Unknown action. Allowed: ' . implode(', ', $actions) . '.');
        }
        $priority = self::intInRange($input['priority'] ?? null, 1, 100, 'Priority must be a whole number from 1 to 100.');
        $grace = self::intInRange($input['grace_minutes'] ?? 0, 0, 1440, 'Grace minutes must be a whole number from 0 to 1440.');
        $enabled = $input['enabled'] ?? true;
        if (!is_bool($enabled) && $enabled !== 0 && $enabled !== 1) {
            throw new ValidationException('Enabled must be true or false.');
        }

        return [
            'name' => $name, 'condition_key' => $condition, 'action_key' => $action,
            'priority' => $priority, 'grace_minutes' => $grace, 'enabled' => (bool) $enabled,
        ];
    }

    /** Refuses an action that would never do anything with this condition. For the rules people make themselves. */
    public static function assertWorks(string $condition, string $action): void
    {
        if (in_array($action, self::ROOM_ACTIONS, true) && !in_array($condition, self::ROOM_CONDITIONS, true)) {
            throw new ValidationException('This action needs a condition about a room, such as "a room is empty".');
        }
    }

    private static function intInRange(mixed $value, int $min, int $max, string $message): int
    {
        if (is_string($value) && preg_match('/^\d+$/', $value) === 1) {
            $value = (int) $value;
        }
        if (!is_int($value) || $value < $min || $value > $max) {
            throw new ValidationException($message);
        }

        return $value;
    }
}
