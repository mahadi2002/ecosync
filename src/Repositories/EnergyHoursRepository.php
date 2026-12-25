<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Simulation\PlaceClock;
use PDO;
use PDOException;
use Throwable;

/**
 * device_energy_hours (CALC-7, CALC-10): the watts of each device's minute readings added up per hour, so
 * the reports read a few thousand rows where energy_readings has half a million. kWh = watt_minutes / 60000,
 * the same sum as over the readings themselves.
 *
 * Every write here sets an hour from the readings it has now, never adds to it, so writing the same hour
 * twice, or after a late sensor reading, always ends at the right figure.
 */
final class EnergyHoursRepository
{
    /** One hour at a time: a third of the time of grouping by a formatted date, on a tick that may run every second. */
    private const SET_FROM_READINGS =
        'INSERT INTO device_energy_hours (hour_start, device_id, watt_minutes)
         SELECT ?, r.device_id, SUM(r.watts)
         FROM energy_readings r WHERE r.sim_time BETWEEN ? AND ?%s GROUP BY r.device_id ORDER BY NULL
         ON DUPLICATE KEY UPDATE watt_minutes = VALUES(watt_minutes)';

    public function __construct(private readonly PDO $pdo)
    {
    }

    /** The hours from the one that holds $from to the one that holds $to ("Y-m-d H:i:s"), for every device. */
    public function rollUp(string $from, string $to): void
    {
        $set = $this->pdo->prepare(sprintf(self::SET_FROM_READINGS, ''));
        $last = self::hour($to);
        for ($hour = self::hour($from); $hour <= $last; $hour = date('Y-m-d H:00:00', strtotime($hour) + 3600)) {
            $set->execute([$hour, $hour, self::endOf($hour)]);
        }
    }

    /** One device's hour, after a sensor reading (which may be for an hour that is already over). */
    public function rollUpDevice(int $deviceId, string $at): void
    {
        $set = $this->pdo->prepare(sprintf(self::SET_FROM_READINGS, ' AND r.device_id = ?'));
        $hour = self::hour($at);
        $params = [$hour, $hour, self::endOf($hour), $deviceId];
        try {
            $set->execute($params);
        } catch (PDOException $e) {
            if (($e->errorInfo[1] ?? 0) !== 1213) { // deadlock with the clock writing the same hour: once more
                throw $e;
            }
            $set->execute($params);
        }
    }

    /** After the readings from $from to $to were deleted: their hours go too, and a first hour that was cut keeps what is left of it. $devices: a condition on device_id. */
    public function clear(string $from, string $to, string $devices = '1 = 1'): void
    {
        $this->pdo->prepare("DELETE FROM device_energy_hours WHERE hour_start BETWEEN ? AND ? AND $devices")->execute([self::hour($from), $to]);
        if (self::hour($from) !== $from) {
            $this->rollUp($from, $from);
        }
    }

    /**
     * Removes the minute readings before $before, hour by hour, oldest first. Each hour is added up from its
     * readings and loses them in one transaction, so a stop half-way never loses energy from the reports.
     *
     * @param PlaceClock|null $clock only the devices of the places on this clock (CR-007); null: every device
     * @param bool $estimates only devices that never had a real meter
     * @param int $maxHours at most this many hours, for a tick that has to be quick; the next one goes on
     * @return int the readings removed
     */
    public function prune(string $before, int $maxHours = PHP_INT_MAX, ?PlaceClock $clock = null, bool $estimates = false): int
    {
        $which = ($clock?->places('z.site_id') ?? '1 = 1') . ($estimates ? ' AND d.sensor_seen_at IS NULL' : '');
        // Per device, along the index: the building's simulated day may be a million older rows that stay.
        $oldestOf = $clock === null && !$estimates ? 'SELECT MIN(sim_time) FROM energy_readings'
            : 'SELECT MIN((SELECT MIN(r.sim_time) FROM energy_readings r WHERE r.device_id = d.id)) FROM devices d JOIN zones z ON z.id = d.zone_id WHERE ' . $which;
        $ours = $clock === null && !$estimates ? '' : ' AND device_id IN (SELECT d.id FROM devices d JOIN zones z ON z.id = d.zone_id WHERE ' . $which . ')';
        $before = self::hour($before);
        $removed = 0;
        while ($maxHours-- > 0) {
            $oldest = $this->pdo->query($oldestOf)->fetchColumn();
            if ($oldest === null || $oldest === false || (string) $oldest >= $before) {
                return $removed;
            }
            $hour = self::hour((string) $oldest);
            $this->pdo->beginTransaction();
            try {
                $this->rollUp($hour, $hour);
                $delete = $this->pdo->prepare('DELETE FROM energy_readings WHERE sim_time BETWEEN ? AND ?' . $ours);
                $delete->execute([$hour, self::endOf($hour)]);
                $this->pdo->commit();
                $removed += $delete->rowCount();
            } catch (Throwable $e) {
                $this->pdo->rollBack();
                throw $e;
            }
        }
        return $removed;
    }

    private static function hour(string $at): string
    {
        return substr($at, 0, 13) . ':00:00';
    }

    private static function endOf(string $hour): string
    {
        return substr($hour, 0, 13) . ':59:59';
    }
}
