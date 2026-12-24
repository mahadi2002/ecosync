<?php
declare(strict_types=1);

namespace App\Services;

use App\Database;
use App\Devices\MqttReading;
use Closure;
use DateTimeImmutable;
use PDOException;
use Throwable;

/**
 * What bin/mqtt-bridge.php does with the lines it hears. A reading gets the time it arrived and is stored at once.
 * While the database is away the readings wait here, still with their own time, and are stored in order when it is
 * back; it is asked again after 1, 2, 5, 10 and then every 30 seconds. Storing a reading twice changes nothing (one
 * per device and minute, and only a change of a room), so one that was cut off half-way is simply sent again.
 */
final class MqttInbox
{
    /** About 1,300 devices for a quarter of an hour. When it is full the oldest reading goes, and the log says so. */
    public const MAX_WAITING = 20000;
    private const RETRY_SECONDS = [1, 2, 5, 10, 30];
    private const MAX_LINE = 4096;

    private string $partial = '';
    /** @var array<string, array{kind: string, name: string, value: float|bool, site_id: ?int, at: DateTimeImmutable}> oldest first */
    private array $waiting = [];
    /** @var array<string, bool> room => what its newest waiting reading says */
    private array $rooms = [];
    private int $number = 0;
    private int $lost = 0;
    private int $failures = 0;
    private int $retryAt = 0;
    private ?SensorService $service = null;

    /**
     * @param Closure(): SensorService $connect with a new database connection each time
     * @param Closure(string): void $stored
     * @param Closure(string): void $problem
     */
    public function __construct(private readonly Closure $connect, private readonly Closure $stored, private readonly Closure $problem)
    {
    }

    /** Takes what mosquitto_sub printed, whole lines or not. Returns how many lines were complete. */
    public function receive(string $bytes, DateTimeImmutable $now): int
    {
        $lines = explode("\n", $this->partial . $bytes);
        $this->partial = substr((string) array_pop($lines), 0, self::MAX_LINE);
        foreach ($lines as $line) {
            $reading = MqttReading::parse($line);
            if ($reading === null) {
                ($this->problem)('dropped: ' . substr(trim($line), 0, 120));
                continue;
            }
            $this->add($reading + ['at' => $now]);
        }
        return count($lines);
    }

    /** @param array{kind: string, name: string, value: float|bool, site_id: ?int, at: DateTimeImmutable} $reading */
    private function add(array $reading): void
    {
        $target = "{$reading['kind']}|{$reading['site_id']}|{$reading['name']}";
        if ($reading['kind'] === 'device') {
            // One reading per device and minute is kept in the end: the later one takes the place of the earlier.
            $this->waiting["$target|" . $reading['at']->format('Y-m-d H:i')] = $reading;
        } elseif (($this->rooms[$target] ?? null) !== $reading['value']) {
            $this->rooms[$target] = (bool) $reading['value'];
            $this->waiting["$target|" . ++$this->number] = $reading;
        }
        if (count($this->waiting) > self::MAX_WAITING) {
            unset($this->waiting[array_key_first($this->waiting)]);
            $this->lost++;
        }
    }

    /** Stores what waits, unless the database failed a moment ago. */
    public function flush(DateTimeImmutable $now): void
    {
        if ($this->waiting === [] || $now->getTimestamp() < $this->retryAt) {
            return;
        }
        try {
            $service = $this->service ??= ($this->connect)();
        } catch (PDOException $e) {
            $this->databaseAway($e, $now);
            return;
        }
        if ($this->failures > 0) {
            ($this->problem)('the database is back: storing ' . count($this->waiting) . ' waiting readings' . ($this->lost > 0 ? ", {$this->lost} were lost" : ''));
        }
        foreach ($this->waiting as $key => $reading) {
            try {
                $done = $service->recordFromBroker($reading['kind'], $reading['name'], $reading['value'], $reading['at'], $reading['site_id']);
                ($this->stored)("stored {$done['target']} at {$done['stored_at']}");
            } catch (Throwable $e) {
                if (Database::isAway($e)) {
                    $this->databaseAway($e, $now);
                    return;
                }
                ($this->problem)("refused {$reading['name']}: " . $e->getMessage());
            }
            unset($this->waiting[$key]);
        }
        $this->rooms = [];
        $this->failures = 0;
        $this->lost = 0;
    }

    private function databaseAway(Throwable $e, DateTimeImmutable $now): void
    {
        $this->service = null;
        $wait = self::RETRY_SECONDS[min($this->failures, count(self::RETRY_SECONDS) - 1)];
        $this->failures++;
        $this->retryAt = $now->getTimestamp() + $wait;
        ($this->problem)('the database is away (' . $e->getMessage() . '): ' . count($this->waiting) . " readings wait, next try in $wait s");
    }

    public function waiting(): int
    {
        return count($this->waiting);
    }
}
