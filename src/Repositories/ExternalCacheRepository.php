<?php
declare(strict_types=1);

namespace App\Repositories;

use DateTimeImmutable;
use PDO;

/**
 * The external_cache table (FR-09, NFR-05). One row per source (WEATHER, CARBON).
 * fetched_at is the time of the last good answer; last_attempt_at is the last try, good or not.
 */
class ExternalCacheRepository
{
    private const LOCK = 'ecosync_external_refresh';

    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @return array<string, array{fetched_at: string, ok: int, last_attempt_at: string|null}> source => row */
    public function states(): array
    {
        $rows = $this->pdo->query('SELECT source, fetched_at, ok, last_attempt_at FROM external_cache')->fetchAll();
        $bySource = [];
        foreach ($rows as $row) {
            $bySource[$row['source']] = [
                'fetched_at' => $row['fetched_at'],
                'ok' => (int) $row['ok'],
                'last_attempt_at' => $row['last_attempt_at'],
            ];
        }
        return $bySource;
    }

    /** @param array<mixed> $payload */
    public function saveGood(string $source, array $payload, DateTimeImmutable $now): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO external_cache (source, payload, fetched_at, ok, last_attempt_at)
             VALUES (:source, :payload, :fetched_at, 1, :attempt)
             ON DUPLICATE KEY UPDATE payload = VALUES(payload), fetched_at = VALUES(fetched_at),
                                     ok = 1, last_attempt_at = VALUES(last_attempt_at)'
        );
        $time = $now->format('Y-m-d H:i:s');
        $stmt->execute([
            'source' => $source,
            'payload' => json_encode($payload, JSON_THROW_ON_ERROR),
            'fetched_at' => $time,
            'attempt' => $time,
        ]);
    }

    /** Keeps the last good payload and its time, and marks the row as failing (NFR-05). */
    public function markFailed(string $source, DateTimeImmutable $now): void
    {
        $stmt = $this->pdo->prepare('UPDATE external_cache SET ok = 0, last_attempt_at = :attempt WHERE source = :source');
        $stmt->execute(['attempt' => $now->format('Y-m-d H:i:s'), 'source' => $source]);
    }

    /**
     * First run with no network: store the recorded fallback values, marked as not live.
     *
     * @param array<mixed> $payload
     */
    public function saveFallback(string $source, array $payload, string $recordedAt, DateTimeImmutable $now): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT IGNORE INTO external_cache (source, payload, fetched_at, ok, last_attempt_at)
             VALUES (:source, :payload, :fetched_at, 0, :attempt)'
        );
        $stmt->execute([
            'source' => $source,
            'payload' => json_encode($payload, JSON_THROW_ON_ERROR),
            'fetched_at' => $recordedAt,
            'attempt' => $now->format('Y-m-d H:i:s'),
        ]);
    }

    /** Only one request refreshes at a time. Returns false at once if another one is busy. */
    public function tryLock(): bool
    {
        return (int) $this->pdo->query("SELECT GET_LOCK('" . self::LOCK . "', 0)")->fetchColumn() === 1;
    }

    public function unlock(): void
    {
        $this->pdo->query("SELECT RELEASE_LOCK('" . self::LOCK . "')");
    }
}
