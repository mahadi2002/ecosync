<?php
declare(strict_types=1);

namespace App\Repositories;

use App\AppMode;
use DateTimeImmutable;
use PDO;

/**
 * meter_readings (J3-1): what real meters sent, on the real clock, one row per device and minute. energy_readings
 * follows the clock of the app, which may be playing a simulated day, so the two are never added together.
 *
 * A reading counts until the next one, for at most AppMode::SENSOR_SILENT_MINUTES. After that the meter is silent and
 * nothing is known, so nothing is counted.
 */
final class MeterRepository
{
    private const HOLD_SECONDS = AppMode::SENSOR_SILENT_MINUTES * 60;
    private const PRUNE_ROWS = 20000;

    public function __construct(private readonly PDO $pdo)
    {
    }

    /** The reading of the minute that starts at $minute; a later one of the same minute replaces it. */
    public function store(int $deviceId, float $watts, string $minute): void
    {
        $this->pdo->prepare('INSERT INTO meter_readings (device_id, minute_at, watts) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE watts = VALUES(watts)')
            ->execute([$deviceId, $minute, $watts]);
    }

    /**
     * What a device's meter says today, on the real clock, for the pages; null for a device without a meter.
     * watts is null while the meter is silent.
     *
     * @param array<int, ?string> $seen device id => sensor_seen_at
     * @return array<int, array{watts: ?float, last_at: string, silent: bool, kwh_today: float}|null>
     */
    public function today(array $seen, DateTimeImmutable $now): array
    {
        $day = $now->format('Y-m-d 00:00:00');
        $silentSince = $now->modify('-' . AppMode::SENSOR_SILENT_MINUTES . ' minutes')->format('Y-m-d H:i:s');
        $from = date('Y-m-d H:i:s', (int) strtotime($day) - self::HOLD_SECONDS); // one from before midnight can still count
        $figures = $this->figures(array_keys(array_filter($seen, static fn (?string $at): bool => $at !== null && $at >= $from)), $from, $day, $now->format('Y-m-d H:i:s'));
        $out = [];
        foreach ($seen as $id => $at) {
            $silent = $at !== null && $at < $silentSince;
            $out[$id] = $at === null ? null : [
                'watts' => $silent ? null : ($figures[$id]['watts'] ?? null),
                'last_at' => $at,
                'silent' => $silent,
                'kwh_today' => round($figures[$id]['kwh'] ?? 0.0, 3),
            ];
        }
        return $out;
    }

    /**
     * @param list<int> $ids
     * @return array<int, array{watts: float, kwh: float}>
     */
    private function figures(array $ids, string $from, string $day, string $now): array
    {
        if ($ids === []) {
            return [];
        }
        $stmt = $this->pdo->prepare(
            'SELECT device_id,
                    SUM(watts * GREATEST(0, TIMESTAMPDIFF(SECOND, GREATEST(minute_at, ?),
                        LEAST(COALESCE(next_at, ?), minute_at + INTERVAL ' . self::HOLD_SECONDS . ' SECOND, ?)))) / 3600000 AS kwh,
                    MAX(IF(next_at IS NULL, watts, NULL)) AS watts
             FROM (SELECT device_id, minute_at, watts, LEAD(minute_at) OVER (PARTITION BY device_id ORDER BY minute_at) AS next_at
                   FROM meter_readings WHERE device_id IN (' . implode(', ', array_map('intval', $ids)) . ') AND minute_at BETWEEN ? AND ?) m
             GROUP BY device_id'
        );
        $stmt->execute([$day, $now, $now, $from, $now]);
        $out = [];
        foreach ($stmt->fetchAll() as $row) {
            $out[(int) $row['device_id']] = ['watts' => (float) $row['watts'], 'kwh' => (float) $row['kwh']];
        }
        return $out;
    }

    /**
     * For the live clock: every device with a meter, and what the meter said in each minute from $from to $to. A
     * minute is missing when the meter was silent then.
     *
     * @return array<int, array<string, float>> device id => "Y-m-d H:i:00" => watts
     */
    public function perMinute(string $from, string $to): array
    {
        $out = array_fill_keys(
            array_map('intval', $this->pdo->query('SELECT id FROM devices WHERE sensor_seen_at IS NOT NULL')->fetchAll(PDO::FETCH_COLUMN)),
            []
        );
        if ($out === []) {
            return [];
        }
        $first = (int) strtotime($from);
        $last = (int) strtotime($to);
        $stmt = $this->pdo->prepare('SELECT device_id, minute_at, watts FROM meter_readings WHERE minute_at BETWEEN ? AND ? ORDER BY device_id, minute_at');
        $stmt->execute([date('Y-m-d H:i:s', $first - self::HOLD_SECONDS), $to]);
        foreach ($stmt->fetchAll() as $row) { // a later reading writes over what the one before it filled in
            $at = (int) strtotime((string) $row['minute_at']);
            for ($minute = $at; $minute < $at + self::HOLD_SECONDS && $minute <= $last; $minute += 60) {
                if ($minute >= $first) {
                    $out[(int) $row['device_id']][date('Y-m-d H:i:00', $minute)] = (float) $row['watts'];
                }
            }
        }
        return $out;
    }

    /** Removes readings before $before, a part at a time: call it again on the next run. */
    public function prune(string $before): int
    {
        $stmt = $this->pdo->prepare('DELETE FROM meter_readings WHERE minute_at < ? LIMIT ' . self::PRUNE_ROWS);
        $stmt->execute([$before]);
        return $stmt->rowCount();
    }
}
