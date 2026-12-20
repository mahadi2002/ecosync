<?php
declare(strict_types=1);

namespace App\Services;

use App\Devices\DeviceCategories;
use App\Exceptions\ConflictException;

/**
 * The only place that decides whether a device may change state (NFR-03, NFR-04).
 * THROTTLED and PAUSED exist for EV chargers only. A schedule (SCRUM-121) and a comfort rule (SCRUM-123)
 * only switch ON and OFF. AFTER_HOURS (SCRUM-122, nobody answered an after-hours alert) only switches a
 * device off. A refused change is logged to the
 * PHP error log, which is how NFR-04 is measured. No database access.
 */
final class DeviceStateMachine
{
    private const STATES = ['ON', 'OFF', 'THROTTLED', 'PAUSED'];
    private const SOURCES = ['MANUAL', 'RULE', 'SCENARIO', 'SCHEDULE', 'AFTER_HOURS', 'COMFORT'];

    /** Allowed transitions: "from>to" => sources that may make them. */
    private const TRANSITIONS = [
        'OFF>ON' => ['MANUAL', 'RULE', 'SCHEDULE', 'COMFORT'],
        'ON>OFF' => ['MANUAL', 'RULE', 'SCHEDULE', 'AFTER_HOURS', 'COMFORT'],
        'ON>THROTTLED' => ['RULE'],
        'ON>PAUSED' => ['RULE'],
        'THROTTLED>ON' => ['RULE'],
        'PAUSED>ON' => ['RULE'],
        'THROTTLED>OFF' => ['MANUAL'],
        'PAUSED>OFF' => ['MANUAL'],
    ];

    /** @var \Closure(string): void */
    private readonly \Closure $log;

    /** @param \Closure(string): void|null $log receives one line per refusal; defaults to error_log */
    public function __construct(?\Closure $log = null)
    {
        $this->log = $log ?? static fn (string $m) => error_log($m);
    }

    /** Why this change is refused, or null when it is allowed. */
    public static function refusal(string $from, string $to, string $category, bool $safetyCritical, string $source): ?string
    {
        if (!in_array($from, self::STATES, true) || !in_array($to, self::STATES, true)) {
            return "Unknown device state change $from to $to";
        }
        if (!in_array($source, self::SOURCES, true)) {
            return "Unknown change source $source";
        }
        if (!DeviceCategories::isKnown($category)) {
            return "Unknown device category $category";
        }
        $limited = ['THROTTLED', 'PAUSED'];
        if (in_array($to, $limited, true) && $category !== 'EV_CHARGER') {
            return "A $category device cannot be $to";
        }
        if ($from === $to) {
            return "A $from device is already $to";
        }
        $sources = self::TRANSITIONS["$from>$to"] ?? null;
        if ($sources === null) {
            return "A $from device cannot be changed to $to";
        }
        if (!in_array($source, $sources, true)) {
            return $source === 'MANUAL'
                ? "A $from device cannot be switched $to by hand"
                : "A $from device cannot be changed to $to by $source";
        }
        if (in_array($from, $limited, true) && $to === 'ON' && $category !== 'EV_CHARGER') {
            return "A $category device cannot be $from";
        }
        if ($safetyCritical && $source !== 'MANUAL' && $to !== 'ON') {
            return "A safety-critical device cannot be changed to $to by $source";
        }
        return null;
    }

    /**
     * Logs and throws ConflictException when the device may not move to $to.
     *
     * @param array<string, mixed> $device id, name, category, safety_critical, state
     */
    public function assertAllowed(array $device, string $to, string $source): void
    {
        $from = (string) $device['state'];
        $reason = self::refusal($from, $to, (string) $device['category'], (bool) $device['safety_critical'], $source);
        if ($reason === null) {
            return;
        }
        // The name is user input: a control character must not be able to fake a second log line.
        $name = preg_replace('/\p{Cc}/u', ' ', (string) $device['name']) ?? '';
        ($this->log)("EcoSync: refused state change device #{$device['id']} $name $from->$to by $source: $reason");
        throw new ConflictException($reason);
    }
}
