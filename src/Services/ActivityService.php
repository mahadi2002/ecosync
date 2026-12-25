<?php
declare(strict_types=1);

namespace App\Services;

use App\Database;
use App\Exceptions\ValidationException;
use App\Repositories\ActivityRepository;
use App\Repositories\DeviceStateRepository;

/**
 * Live activity feed (FR-15).
 *
 * Cursor ("since"): the id of the last device_state_log row the client has seen,
 * as a plain decimal string. Ids are unique and only grow, so "id > since" never
 * repeats a row and never skips one, even when many rows share one second.
 * Treat it as opaque: send back next_since unchanged. No since = latest rows.
 * If more than `limit` rows are newer, the newest `limit` are returned and the
 * older ones in the gap are not delivered (next_since still jumps to the newest).
 *
 * Sources: device_state_log (toggles, rule decisions = source RULE with the
 * rule name and its reason, device schedules = source SCHEDULE, SCRUM-121, switch-offs when nobody answered an
 * after-hours alert = source AFTER_HOURS, SCRUM-122, and comfort rules = source COMFORT with the
 * reason, SCRUM-123). There is no separate rule-decision table in the schema.
 * energy_readings is left out on purpose: it has no real-time column to order or
 * cursor by (only sim_time, which can jump or replay), and one row per device per
 * tick would flood a feed. Totals are on the dashboard and savings endpoints.
 */
final class ActivityService
{
    public const DEFAULT_LIMIT = 50;
    public const MAX_LIMIT = 200;

    private ActivityRepository $repo;

    public function __construct(?ActivityRepository $repo = null)
    {
        $this->repo = $repo ?? new ActivityRepository(Database::connection());
    }

    /**
     * @param mixed $since raw query value (null = not sent)
     * @param mixed $limit raw query value (null = not sent)
     * @return array{items: list<array<string, mixed>>, next_since: ?string}
     */
    public function feed(mixed $since, mixed $limit): array
    {
        $after = $this->parseSince($since);
        $max = $this->parseLimit($limit);

        $items = [];
        foreach ($this->repo->stateChangesAfter($after ?? 0, $max) as $row) {
            $items[] = $this->item($row);
        }

        // Empty page: keep the client's cursor so the next poll continues from it.
        $next = $items !== [] ? (string) $items[0]['id'] : ($after !== null ? (string) $after : null);
        return ['items' => $items, 'next_since' => $next];
    }

    private function parseSince(mixed $since): ?int
    {
        if ($since === null || $since === '') {
            return null;
        }
        if (!is_string($since) || !preg_match('/^(0|[1-9][0-9]{0,18})$/', $since) || (int) $since < 0) {
            throw new ValidationException('since must be the next_since value from the last answer');
        }
        return (int) $since;
    }

    private function parseLimit(mixed $limit): int
    {
        if ($limit === null || $limit === '') {
            return self::DEFAULT_LIMIT;
        }
        if (!is_string($limit) || !preg_match('/^[0-9]{1,6}$/', $limit) || (int) $limit < 1) {
            throw new ValidationException('limit must be a whole number from 1 to ' . self::MAX_LIMIT);
        }
        return min((int) $limit, self::MAX_LIMIT);
    }

    /** What a rule did, up to its reason. A setpoint change keeps the state, and its reason says the rest. */
    private static function ruleDid(string $from, string $to): string
    {
        return match (true) {
            $from === $to => ' ',
            $to === 'OFF' => ' went off: ',
            $to === 'PAUSED' => ' was paused: ',
            $from === 'PAUSED' || $from === 'THROTTLED' => ' started again: ',
            $to === 'ON' => ' came on: ',
            default => ' was slowed down: ',
        };
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function item(array $row): array
    {
        $device = (string) $row['device_name'];
        $change = $row['from_state'] . ' to ' . $row['to_state'];
        $source = (string) $row['source'];

        if ($source === 'RULE') {
            $kind = 'rule';
            $rule = $row['rule_name'] !== null ? (string) $row['rule_name'] : 'a rule';
            // The reason is what the rule itself read when it acted; rows from before it was kept have none.
            $text = $row['reason'] !== null
                ? $device . self::ruleDid((string) $row['from_state'], (string) $row['to_state']) . "{$row['reason']} (rule: $rule)"
                : "Rule \"$rule\" changed $device: $change";
        } elseif ($source === 'SCHEDULE') {
            $kind = 'schedule';
            $text = "Schedule changed $device: $change";
        } elseif ($source === 'AFTER_HOURS') {
            $kind = 'after_hours';
            $text = "After hours: nobody answered, so $device was switched off";
        } elseif ($source === 'COMFORT') {
            $kind = 'comfort';
            $did = $row['to_state'] === 'ON' ? 'switched on' : 'switched off';
            $text = $row['reason'] !== null ? "Comfort: {$row['reason']}, so $device was $did" : "Comfort changed $device: $change";
        } elseif ($source === 'SCENARIO') {
            $kind = 'toggle';
            $text = "Scenario changed $device: $change";
        } elseif ($row['reason'] === DeviceStateRepository::HANDED_BACK) {
            $kind = 'hand_back';
            $text = ($row['user_name'] !== null ? (string) $row['user_name'] : 'Someone') . " gave $device back to the rules";
        } elseif ($row['reason'] === DeviceToggleService::EVERYONE_LEFT) {
            $kind = 'toggle';
            $text = "A caretaker said everyone has left, so $device was switched off";
        } else {
            $kind = 'toggle';
            $who = $row['user_name'] !== null ? (string) $row['user_name'] : 'Someone';
            $text = "$who changed $device: $change";
        }

        return [
            'kind' => $kind,
            'at' => (string) $row['created_at'],
            'sim_time' => $row['sim_time'] !== null ? (string) $row['sim_time'] : null,
            'simulated' => (int) $row['simulated'] === 1, // UIU's day can be reset; the other places follow the real time
            'text' => $text,
            'id' => (int) $row['id'],
            'device' => $device,
            'from' => (string) $row['from_state'],
            'to' => (string) $row['to_state'],
            'source' => $source,
            'user' => $row['user_name'] !== null ? (string) $row['user_name'] : null,
            'rule' => $row['rule_name'] !== null ? (string) $row['rule_name'] : null,
        ];
    }
}
