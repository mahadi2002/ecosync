<?php
declare(strict_types=1);

namespace App\Repositories;

use PDO;
use Throwable;

/**
 * Device state changes and their log rows (FR-06, FR-15).
 * DeviceService (P2) and the rule engine (Sprint 3) can reuse changeState().
 */
class DeviceStateRepository
{
    /** The reason on the log row of a device given back to the rules (UX-02). */
    public const HANDED_BACK = 'Given back to the rules';

    /** Leaves those rows out where the log answers "who changed this device last?": nothing about it changed. */
    public const A_CHANGE_SQL = "(reason IS NULL OR reason <> '" . self::HANDED_BACK . "')";

    /** @var list<array{int, string}>|null the changes together() will tell the listener about; null outside it */
    private ?array $waiting = null;

    public function __construct(private readonly PDO $pdo, private readonly ?StateChangeListener $afterChange = null)
    {
    }

    /**
     * Runs many changes as one transaction: all of them or none, and hundreds of devices take one commit, not hundreds.
     * The listener hears about them after that commit.
     *
     * @param \Closure(): void $changes
     */
    public function together(\Closure $changes): void
    {
        $this->pdo->beginTransaction();
        $this->waiting = [];
        try {
            $changes();
            $this->pdo->commit();
            $done = $this->waiting;
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        } finally {
            $this->waiting = null;
        }
        foreach ($done as [$deviceId, $state]) {
            $this->afterChange?->stateChanged($deviceId, $state);
        }
    }

    /**
     * @return array<string, mixed>|null id, name, category, rated_watt, setpoint_c, safety_critical, state, override_until
     * @phpstan-impure the device may be gone, or changed, at the second call
     */
    public function find(int $id): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, zone_id, name, category, rated_watt, setpoint_c, priority, safety_critical, state, override_until, driver
             FROM devices WHERE id = ?'
        );
        $stmt->execute([$id]);
        return $stmt->fetch() ?: null;
    }

    /**
     * The creator of the device's site and whether it is the default site (SCRUM-125), for the
     * manual switch's permission check. Null when the device does not exist.
     *
     * @return array{site_id: int, created_by: ?int, is_default: bool}|null
     */
    public function placeAccess(int $deviceId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT z.site_id, st.created_by, z.site_id = ' . SiteRepository::DEFAULT_SITE_SQL . ' AS is_default
             FROM devices d JOIN zones z ON z.id = d.zone_id JOIN sites st ON st.id = z.site_id WHERE d.id = ?'
        );
        $stmt->execute([$deviceId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? [
            'site_id' => (int) $row['site_id'],
            'created_by' => $row['created_by'] === null ? null : (int) $row['created_by'],
            'is_default' => (int) $row['is_default'] === 1,
        ] : null;
    }

    /**
     * The same as placeAccess, for a room. Null when the room does not exist.
     *
     * @return array{site_id: int, created_by: ?int, is_default: bool}|null
     */
    public function zoneAccess(int $zoneId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT z.site_id, st.created_by, z.site_id = ' . SiteRepository::DEFAULT_SITE_SQL . ' AS is_default
             FROM zones z JOIN sites st ON st.id = z.site_id WHERE z.id = ?'
        );
        $stmt->execute([$zoneId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? [
            'site_id' => (int) $row['site_id'],
            'created_by' => $row['created_by'] === null ? null : (int) $row['created_by'],
            'is_default' => (int) $row['is_default'] === 1,
        ] : null;
    }

    /** @return list<array{id: int, name: string, safety_critical: bool}> the room's devices that are not OFF */
    public function onInZone(int $zoneId): array
    {
        $stmt = $this->pdo->prepare("SELECT id, name, safety_critical FROM devices WHERE zone_id = ? AND state <> 'OFF' ORDER BY id");
        $stmt->execute([$zoneId]);
        return array_map(static fn (array $r): array => [
            'id' => (int) $r['id'],
            'name' => (string) $r['name'],
            'safety_critical' => (int) $r['safety_critical'] === 1,
        ], $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    /** The room is in use again: what "everyone has left" switched off no longer waits for its manual hour to end. */
    public function endHourOfEveryoneLeft(int $zoneId, string $reason): void
    {
        $this->pdo->prepare(
            "UPDATE devices d SET d.override_until = NULL
             WHERE d.zone_id = ? AND d.state = 'OFF' AND d.override_until IS NOT NULL
               AND (SELECT l.reason FROM device_state_log l WHERE l.device_id = d.id ORDER BY l.id DESC LIMIT 1) = ?"
        )->execute([$zoneId, $reason]);
    }

    /**
     * Moves the device from $from to $to and logs it, in one transaction.
     * False if the state was not $from any more (a click in another tab or a rule got there first),
     * or if the device is safety-critical and $mayStopSafetyCritical is false while $to is not ON.
     * A manual override ends $overrideMinutes after the clock of the device's place (CR-007; the real time if it has none),
     * because the rules compare it with that time.
     * $ruleId and $simTime (the simulated time) are set by the RuleEngine. Without $simTime the row gets the
     * time of the device's place (SCRUM-77), so manual switches and rule decisions read as one timeline;
     * it stays NULL only when there is no simulation.
     * Checking safety_critical inside the UPDATE also catches a device marked safety-critical a moment ago.
     * The rules and the comfort settings check override_until there too, for a "Keep on" pressed while they run.
     * After the commit, the optional listener hears about the change (SCRUM-93: it drives the real device).
     * This is the single place every state change passes, so no caller can forget it. The listener runs
     * outside the transaction and must not throw; the repository itself runs no process.
     */
    public function changeState(
        int $deviceId,
        string $from,
        string $to,
        string $source,
        ?int $userId,
        ?int $overrideMinutes,
        bool $mayStopSafetyCritical,
        ?int $ruleId = null,
        ?string $simTime = null,
        ?string $reason = null,
    ): bool {
        $placeTime = $simTime === null || $overrideMinutes !== null ? (new ClockRepository($this->pdo))->ofDevice($deviceId) : null;
        $alone = $this->waiting === null;
        if ($alone) {
            $this->pdo->beginTransaction();
        }
        try {
            $update = $this->pdo->prepare(
                'UPDATE devices
                 SET state = ?, override_until = IF(? IS NULL, override_until, COALESCE(?, NOW()) + INTERVAL ? MINUTE)
                 WHERE id = ? AND state = ? AND (safety_critical = 0 OR ? = \'ON\' OR ? = 1)
                   AND (? = 0 OR override_until IS NULL OR override_until <= ?)'
            );
            $update->execute([
                $to, $overrideMinutes, $placeTime, $overrideMinutes ?? 0, $deviceId, $from, $to, (int) $mayStopSafetyCritical,
                (int) ($simTime !== null && in_array($source, ['RULE', 'COMFORT'], true)), $simTime,
            ]);
            if ($update->rowCount() !== 1) {
                if ($alone) {
                    $this->pdo->rollBack();
                }
                return false;
            }
            $this->pdo->prepare(
                'INSERT INTO device_state_log (device_id, from_state, to_state, source, user_id, rule_id, sim_time, reason)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
            )->execute([$deviceId, $from, $to, $source, $userId, $ruleId, $simTime ?? $placeTime, $reason]);
            if ($alone) {
                $this->pdo->commit();
            }
        } catch (Throwable $e) {
            if ($alone) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
        if ($this->waiting !== null) {
            $this->waiting[] = [$deviceId, $to];
        } else {
            $this->afterChange?->stateChanged($deviceId, $to);
        }
        return true;
    }

    /**
     * Ends a manual override that still holds and logs it as a MANUAL row with the state on both sides (UX-02).
     * False when none holds any more, or the device is safety-critical.
     *
     * @phpstan-impure
     */
    public function endOverride(int $deviceId, int $userId): bool
    {
        $placeTime = (new ClockRepository($this->pdo))->ofDevice($deviceId);
        $this->pdo->beginTransaction();
        try {
            $update = $this->pdo->prepare(
                'UPDATE devices SET override_until = NULL
                 WHERE id = ? AND safety_critical = 0 AND override_until > COALESCE(?, NOW())'
            );
            $update->execute([$deviceId, $placeTime]);
            if ($update->rowCount() !== 1) {
                $this->pdo->rollBack();
                return false;
            }
            $this->pdo->prepare(
                "INSERT INTO device_state_log (device_id, from_state, to_state, source, user_id, sim_time, reason)
                 SELECT id, state, state, 'MANUAL', ?, ?, ? FROM devices WHERE id = ?"
            )->execute([$userId, $placeTime, self::HANDED_BACK, $deviceId]);
            $this->pdo->commit();
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
        return true;
    }

    /**
     * Puts a raised setpoint back to $normalC (SCRUM-90, rule 7) and logs it as a RULE row with the
     * device's state on both sides. False when the setpoint is not above $normalC any more.
     */
    public function restoreSetpoint(int $deviceId, float $normalC, int $ruleId, string $simTime, ?string $reason = null): bool
    {
        $this->pdo->beginTransaction();
        try {
            $update = $this->pdo->prepare(
                "UPDATE devices SET setpoint_c = ?
                 WHERE id = ? AND category = 'HVAC' AND safety_critical = 0 AND setpoint_c > ?"
            );
            $update->execute([$normalC, $deviceId, $normalC]);
            if ($update->rowCount() !== 1) {
                $this->pdo->rollBack();
                return false;
            }
            $this->pdo->prepare(
                "INSERT INTO device_state_log (device_id, from_state, to_state, source, user_id, rule_id, sim_time, reason)
                 SELECT id, state, state, 'RULE', NULL, ?, ?, ? FROM devices WHERE id = ?"
            )->execute([$ruleId, $simTime, $reason, $deviceId]);
            $this->pdo->commit();
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
        return true;
    }

    /**
     * Raises an ON, non-safety-critical HVAC device's setpoint by $delta degrees, capped at $maxC.
     * Logs a RULE entry (ON -> ON) in device_state_log. Returns true if updated.
     */
    public function raiseSetpoint(
        int $deviceId,
        float $delta,
        float $maxC,
        int $ruleId,
        string $simTime,
        ?string $reason = null,
    ): bool {
        $this->pdo->beginTransaction();
        try {
            $update = $this->pdo->prepare(
                'UPDATE devices
                 SET setpoint_c = LEAST(?, COALESCE(setpoint_c, 24.0) + ?)
                 WHERE id = ?
                   AND category = \'HVAC\'
                   AND state = \'ON\'
                   AND safety_critical = 0
                   AND COALESCE(setpoint_c, 24.0) < ?'
            );
            $update->execute([$maxC, $delta, $deviceId, $maxC]);
            if ($update->rowCount() !== 1) {
                $this->pdo->rollBack();
                return false;
            }
            $this->pdo->prepare(
                'INSERT INTO device_state_log (device_id, from_state, to_state, source, user_id, rule_id, sim_time, reason)
                 VALUES (?, \'ON\', \'ON\', \'RULE\', NULL, ?, ?, ?)'
            )->execute([$deviceId, $ruleId, $simTime, $reason]);
            $this->pdo->commit();
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
        return true;
    }
}
