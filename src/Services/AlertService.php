<?php
declare(strict_types=1);

namespace App\Services;

use App\Exceptions\ForbiddenException;
use App\Exceptions\ValidationException;
use App\Models\User;
use App\Repositories\AlertRepository;

/**
 * Raises and lists alerts (FR-14). scan() runs from the simulation tick.
 *
 * Severity: OVER_RATED and SAFETY_BLOCKED are CRITICAL (equipment or safety at risk),
 * LONG_RUNTIME, API_DOWN and DEVICE_UNREACHABLE (a real device did not answer, once per device per day) are WARNING, EMPTY_ZONE and AFTER_HOURS are INFO (waste only).
 * An alert is not raised again while an unread one of the same type exists for the device
 * (API_DOWN: for the source). Read it, and the next scan may raise it again; but LONG_RUNTIME and EMPTY_ZONE,
 * once read, wait until the device has been switched off and on. LONG_RUNTIME also comes back after a day, and
 * EMPTY_ZONE when the room was used and is empty again: once for each time the room is left empty.
 * EMPTY_ZONE and the overnight ANOMALY are for a device left on for nothing: on, in an empty room, for WASTE_SECONDS or
 * more, so the rules have had their turn, and never one that its own schedule keeps on.
 * A safety-critical device (server rack, network switch) is meant to stay ON in an empty room and at
 * night, so it never gets EMPTY_ZONE or AFTER_HOURS (SCRUM-105); nor LONG_RUNTIME; OVER_RATED still applies.
 * AFTER_HOURS comes from AfterHoursService (SCRUM-122): per-site working hours, one alert per device
 * until it is answered (keep on, turn off) or no longer needed, and the switch-off when nobody answers.
 */
final class AlertService
{
    public const LONG_RUNTIME_SECONDS = 12 * 3600;
    /** On in an empty room for this long is waste (the empty-room rules act sooner, after 5 to 30 minutes). */
    public const WASTE_SECONDS = 3600;
    /** Switched on by one of these less than SETTLE_SECONDS ago, higher use than usual is only the start of its work. */
    private const AUTOMATIC = ['SCHEDULE', 'RULE', 'COMFORT', 'SCENARIO'];
    private const SETTLE_SECONDS = 900;
    /** SCRUM-91: a reading this many times the usual watts for the hour is a spike... */
    public const SPIKE_FACTOR = 1.5;
    /** ...when this many readings in a row are (one per simulated minute). */
    public const SPIKE_READINGS = 3;
    /** Overnight, for the "left on all night" anomaly: from 23:00 to 06:00. */
    private const NIGHT_FROM = '23:00';
    private const NIGHT_TO = '06:00';
    /** SCRUM-111: categories that are meant to run overnight, so an empty room is no anomaly. */
    private const RUNS_OVERNIGHT = ['EV_CHARGER', 'REFRIGERATION'];
    public const MAX_LIMIT = 200;
    public const TYPES = ['OVER_RATED', 'LONG_RUNTIME', 'EMPTY_ZONE', 'AFTER_HOURS', 'SAFETY_BLOCKED', 'API_DOWN',
        'DEVICE_UNREACHABLE', 'SENSOR_SILENT', 'ANOMALY'];
    /** What each outside source is called on the page. */
    private const SOURCE_NAMES = ['WEATHER' => 'weather', 'CARBON' => 'grid carbon', 'AIR' => 'outdoor air'];

    /** @param AfterHoursService|null $afterHours raises and handles the AFTER_HOURS alerts in scan() (SCRUM-122) */
    public function __construct(
        private readonly AlertRepository $alerts,
        private readonly ?AfterHoursService $afterHours = null,
    ) {
    }

    /**
     * CR-002: alerts are about a Space's devices, so they are for Users (each sees their own Spaces' alerts,
     * AlertRepository) and never for the Super Admin and Admins, who manage accounts.
     */
    public static function assertMayAccess(User $user): void
    {
        if ($user->role !== User::USER) {
            throw new ForbiddenException('Account managers manage accounts, not Spaces. Open the Users page');
        }
    }

    /**
     * Checks every device that is ON and every external API, and raises what is new.
     * About 4 small queries however many devices there are, plus one insert per new alert.
     *
     * @param string $simTime 'Y-m-d H:i:s' simulated time
     * @return int alerts raised
     */
    public function scan(string $simTime): int
    {
        $devices = $this->alerts->devicesOn($simTime, substr($simTime, 0, 10) . ' 00:00:00');
        $failed = $this->alerts->failedSources();
        $now = strtotime($simTime);
        $unread = $this->alerts->unreadKeys();
        $told = $this->alerts->lastTold($simTime);
        $scheduled = $this->afterHours?->scheduledOn($simTime) ?? [];
        $raised = 0;

        $raise = function (string $type, ?int $deviceId, string $severity, string $message) use (&$unread, &$raised, $simTime): void {
            $key = AlertRepository::key($type, $deviceId, $message);
            if (isset($unread[$key])) {
                return;
            }
            $unread[$key] = true;
            if ($this->alerts->insertUnlessUnread($type, $deviceId, $severity, $message, $simTime)) {
                $raised++;
            }
        };

        foreach ($devices as $d) {
            $id = $d['id'];
            $name = $d['name'];
            if ($d['watts'] !== null && $d['watts'] > $d['rated_watt']) {
                $raise('OVER_RATED', $id, 'CRITICAL', sprintf('%s draws %s W, over its rated %d W', $name, self::num($d['watts']), $d['rated_watt']));
            }
            $seconds = $now - strtotime($d['on_since']);
            if ($d['safety_critical']) {
                continue; // a device that must stay ON gets no long-runtime or waste alert
            }
            $toldSince = static fn (string $type): bool => ($told[$type][$id] ?? '') >= $d['on_since'];
            if ($seconds > self::LONG_RUNTIME_SECONDS && !$toldSince('LONG_RUNTIME')) {
                $raise('LONG_RUNTIME', $id, 'WARNING', sprintf('%s has been ON for %.1f hours', $name, $seconds / 3600));
            }
            if ($d['empty_for_hour'] && $seconds >= self::WASTE_SECONDS && !isset($scheduled[$id]) && !$toldSince('EMPTY_ZONE')) {
                $raise('EMPTY_ZONE', $id, 'INFO', sprintf('%s is ON but %s is empty', $name, $d['zone_name']));
            }
        }
        foreach ($failed as $source) {
            $raise('API_DOWN', null, 'WARNING', sprintf('No fresh %s data: the service is not answering. Showing the last good values', self::SOURCE_NAMES[$source] ?? $source));
        }
        // SCRUM-122: after-hours alerts are answered (keep on, turn off), so they have their own service.
        $raised += $this->afterHours?->tick($simTime, $scheduled)['raised'] ?? 0;
        return $raised + $this->anomalies($devices, $simTime, $scheduled);
    }

    /**
     * SCRUM-91: a device compared with its own normal use, at most one ANOMALY per device per
     * simulated day. Safety-critical devices are left out: they are meant to run all the time.
     * - Overnight: ON and drawing power (its latest reading above 0 W) between 23:00 and 06:00, while
     *   it has been on and its zone empty for an hour or more. An idle device is not waste, and neither is one its
     *   schedule keeps on, an EV charging overnight (often the cleanest and cheapest time to charge) or a fridge or freezer.
     * - Spike: its last 3 readings are all over 1.5 times its usual watts for this hour (the median
     *   of the 7 days before; with no earlier day there is no baseline and no spike check). A device that
     *   its schedule or a rule switched on less than 15 minutes ago is left to settle first.
     * Two queries for all devices (baseline and latest readings), whatever the number of devices.
     *
     * @param list<array<string, mixed>> $devices from AlertRepository::devicesOn()
     * @param array<int, true> $scheduled devices their schedule keeps on now
     */
    private function anomalies(array $devices, string $simTime, array $scheduled): int
    {
        $now = strtotime($simTime);
        $hour = substr($simTime, 11, 5);
        $night = $hour >= self::NIGHT_FROM || $hour < self::NIGHT_TO;
        $candidates = array_values(array_filter($devices, static fn (array $d): bool => !$d['safety_critical']));
        if ($candidates === []) {
            return 0;
        }
        $h = (int) substr($simTime, 11, 2);
        $baseline = $this->alerts->hourlyBaseline(substr($simTime, 0, 10) . ' 00:00:00', $h);
        $latest = $baseline === [] ? [] : $this->alerts->latestReadings($simTime, self::SPIKE_READINGS);
        $raised = 0;
        foreach ($candidates as $d) {
            $message = null;
            $usual = $baseline[$d['id']][$h] ?? null;
            $recent = $latest[$d['id']] ?? [];
            $on = $now - strtotime($d['on_since']);
            $justStarted = $on < self::SETTLE_SECONDS && in_array($d['switched_by'], self::AUTOMATIC, true);
            if (!$justStarted && $usual !== null && $usual > 0 && count($recent) === self::SPIKE_READINGS
                && min($recent) > self::SPIKE_FACTOR * $usual) {
                $message = sprintf('%s is drawing %s kW, usually %s kW at this hour', $d['name'], self::kw($recent[0]), self::kw($usual));
            } elseif ($night && $on >= self::WASTE_SECONDS && $d['empty_for_hour'] && !isset($scheduled[$d['id']]) && !in_array($d['category'], self::RUNS_OVERNIGHT, true) && $d['watts'] !== null && $d['watts'] > 0) {
                $message = sprintf('%s has been on overnight in an empty room (%s)', $d['name'], $d['zone_name']);
            }
            if ($message !== null && $this->alerts->insertOncePerSimDay('ANOMALY', $d['id'], 'WARNING', $message, $simTime)) {
                $raised++;
            }
        }
        return $raised;
    }

    private static function kw(float $watts): string
    {
        return number_format($watts / 1000, 2);
    }

    /** Called by the rule engine (SCRUM-26) when a rule tried to switch off a safety-critical device. */
    public function safetyBlocked(int $deviceId, string $ruleName, string $simTime): void
    {
        $name = $this->alerts->deviceName($deviceId)
            ?? throw new ValidationException('No device with that id');
        $this->alerts->insertUnlessUnread(
            'SAFETY_BLOCKED',
            $deviceId,
            'CRITICAL',
            mb_substr(sprintf('Rule "%s" tried to switch off %s, which is safety-critical. It stays ON', $ruleName, $name), 0, 255),
            $simTime
        );
    }

    /**
     * The real device did not answer (SCRUM-93). The database change stays; one WARNING per device per day.
     * Never throws for an unknown device: it just raises nothing.
     */
    public function deviceUnreachable(int $deviceId): void
    {
        $name = $this->alerts->deviceName($deviceId);
        if ($name === null) {
            return;
        }
        $this->alerts->insertOncePerDay(
            'DEVICE_UNREACHABLE',
            $deviceId,
            'WARNING',
            mb_substr(sprintf('%s did not answer. Its state is saved here, but the real device may not match', $name), 0, 255)
        );
    }

    /** A safety-critical device was asked to go OFF over MQTT; the driver refused, so the plug is still ON (SCRUM-93). */
    public function leftOnForSafety(int $deviceId): void
    {
        $name = $this->alerts->deviceName($deviceId);
        if ($name === null) {
            return;
        }
        $this->alerts->insertOncePerDay(
            'DEVICE_UNREACHABLE',
            $deviceId,
            'WARNING',
            mb_substr(sprintf('%s was left ON at the plug: EcoSync never cuts the power of a real safety-critical device. Switch it off at the device.', $name), 0, 255)
        );
    }

    /**
     * Live mode (CR-001): one WARNING for each sensor that has gone quiet, raised again only after
     * the last one was read. Until it reports again no energy is counted for its device, and its zone follows the scenario.
     *
     * @return int alerts raised
     */
    public function sensorsSilent(string $since, ?string $simTime): int
    {
        $raised = 0;
        foreach ($this->alerts->silentSensors($since) as $sensor) {
            $message = mb_substr(sprintf(
                'The sensor of %s has not reported since %s. Until it does, %s',
                $sensor['name'],
                date('j M Y, H:i', (int) strtotime($sensor['seen'])),
                $sensor['kind'] === 'zone' ? 'its occupancy follows the simulated day' : 'no energy is counted for the device'
            ), 0, 255);
            if ($this->alerts->insertUnlessUnread('SENSOR_SILENT', $sensor['device_id'], 'WARNING', $message, $simTime)) {
                $raised++;
            }
        }
        return $raised;
    }

    /**
     * Newest first, only the viewer's Spaces' alerts (the repository's scope). Who answered an after-hours alert
     * is named only to a viewer who may answer it (AfterHoursService::mayAnswer): the owner of the Space.
     *
     * @param array{type: mixed, zone_id: ?int, before: ?int}|null $group only the alerts of one group (see groups())
     * @return list<array<string, mixed>>
     */
    public function list(int $limit, bool $unreadOnly, ?User $viewer = null, ?array $group = null): array
    {
        if ($limit < 1 || $limit > self::MAX_LIMIT) {
            throw new ValidationException('limit must be from 1 to ' . self::MAX_LIMIT);
        }
        if ($group !== null) {
            $group = ['type' => self::type($group['type']), 'zone_id' => $group['zone_id'], 'before' => $group['before']];
        }
        return array_map(static function (array $r) use ($viewer): array {
            $r['id'] = (int) $r['id'];
            $r['device_id'] = $r['device_id'] === null ? null : (int) $r['device_id'];
            $r['is_read'] = (int) $r['is_read'] === 1;
            $place = [
                'is_default' => (int) ($r['is_default_site'] ?? 0) === 1,
                'created_by' => isset($r['site_created_by']) ? (int) $r['site_created_by'] : null,
            ];
            $mayAnswer = $viewer !== null ? AfterHoursService::mayAnswer($viewer, $place) : $place['is_default'];
            if ($r['type'] === 'AFTER_HOURS' && !$mayAnswer) {
                $r['answered_by'] = null;
            }
            unset($r['site_created_by'], $r['is_default_site']);
            return $r;
        }, $this->alerts->list($limit, $unreadOnly, $group));
    }

    private static function type(mixed $type): string
    {
        return is_string($type) && in_array($type, self::TYPES, true) ? $type : throw new ValidationException('type is not a kind of alert');
    }

    /**
     * The alerts grouped by kind and room (D-08), a page at a time, the group with the newest alert first. The after-hours
     * questions that wait for an answer are not in it: api/after-hours.php lists them. The unread numbers are for the
     * bell and the menu, so no filter changes them.
     *
     * @param mixed $type one kind only, or null for all
     * @return array{groups: list<array<string, mixed>>, total: int, unread_groups: int, unread_alerts: int, types: list<string>}
     */
    public function groups(bool $unreadOnly, mixed $type, int $limit, int $offset): array
    {
        if ($limit < 1 || $limit > self::MAX_LIMIT || $offset < 0) {
            throw new ValidationException('limit must be from 1 to ' . self::MAX_LIMIT . ' and offset 0 or more');
        }
        $unread = $this->alerts->groups(true);
        $all = $unreadOnly ? $unread : $this->alerts->groups(false);
        $type = $type === null ? null : self::type($type);
        $shown = $type === null ? $all : array_values(array_filter($all, static fn (array $g): bool => $g['type'] === $type));
        return [
            'groups' => array_slice($shown, $offset, $limit),
            'total' => count($shown),
            'unread_groups' => count($unread),
            'unread_alerts' => array_sum(array_column($unread, 'unread')),
            'types' => array_values(array_unique(array_column($all, 'type'))),
        ];
    }

    /** Marks one group as read, up to the newest alert the person saw; the same limits as markRead(). */
    public function markGroupRead(mixed $type, mixed $zoneId, mixed $upTo, ?User $by = null): int
    {
        if (($zoneId !== null && (!is_int($zoneId) || $zoneId < 1)) || !is_int($upTo) || $upTo < 1) {
            throw new ValidationException('Send the type, zone_id and latest_id of the group');
        }
        return $this->alerts->markGroupRead(self::type($type), $zoneId, $upTo, $by === null || !DemoAccountService::isDemo($by));
    }

    /**
     * Only alerts in the repository's scope change. The read flag is shared, so only the owner of the Space clears a
     * CRITICAL alert (audit M2): the demo account watching the UIU Space leaves those unread. No $by: the scans and tests.
     *
     * @param list<mixed>|null $ids alert ids, or null for every unread alert
     * @return int alerts marked read
     */
    public function markRead(?array $ids, ?User $by = null): int
    {
        if ($ids !== null) {
            foreach ($ids as $id) {
                if (!is_int($id) || $id < 1) {
                    throw new ValidationException('ids must be a list of positive whole numbers');
                }
            }
            if (count($ids) > 500) {
                throw new ValidationException('Send at most 500 ids at once');
            }
        }
        return $this->alerts->markRead($ids, $by === null || !DemoAccountService::isDemo($by));
    }

    private static function num(float $n): string
    {
        return rtrim(rtrim(number_format($n, 1, '.', ''), '0'), '.');
    }
}
