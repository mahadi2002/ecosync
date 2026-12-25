<?php
declare(strict_types=1);

namespace App\Services;

use App\AppMode;
use App\Env;
use App\Repositories\EnergyHoursRepository;
use App\Repositories\MeterRepository;
use DateTimeImmutable;
use InvalidArgumentException;
use App\Simulation\PlaceClock;
use PDO;

/**
 * Removes old minute readings of the places on the real clock once their hours are added up (CALC-10, CR-007). The clock's own job does it, a
 * little every minute (J3-3), so energy_readings holds days and not years; bin/prune-readings.php does all at once.
 */
final class ReadingsCleanup
{
    /** The alerts compare a device with its last 7 days (AlertRepository), so those minutes must stay. Nothing reads older ones. */
    public const MIN_DAYS = 8;
    public const KEEP_DAYS = self::MIN_DAYS;
    /**
     * On the real clock a device without a meter gets its own watts every minute: an estimate that no comparison needs,
     * and the bulk of the rows. Its minutes stay for today and yesterday, its hours for good.
     */
    public const ESTIMATE_DAYS = 1;
    /** The clock writes one hour an hour; two a minute work off a table of months in a day, and a tick stays short. */
    public const HOURS_PER_TICK = 2;
    /** Real meters' readings (meter_readings): one row a minute per meter, in both modes. */
    private const KEEP_METER_DAYS = 60;

    public function __construct(private readonly PDO $pdo)
    {
    }

    /** After a tick of the clock, in both modes: the oldest finished hours and meter readings. Returns the minute readings removed. */
    public function afterTick(DateTimeImmutable $now, ?bool $live = null, ?string $keepDays = null): int
    {
        (new MeterRepository($this->pdo))->prune($now->modify('-' . self::KEEP_METER_DAYS . ' days')->format('Y-m-d 00:00:00'));
        return $this->prune($now, $live, $keepDays, self::HOURS_PER_TICK);
    }

    /**
     * @param bool|null $live null: as APP_MODE says
     * @param string|null $keepDays null: READINGS_KEEP_DAYS from .env
     * @return string what was done, for the log
     */
    public function run(DateTimeImmutable $now, ?bool $live = null, ?string $keepDays = null): string
    {
        $before = $this->before($now, $keepDays);
        return $this->prune($now, $live, $keepDays, PHP_INT_MAX) . " minute readings before $before removed; their hours stay.";
    }

    private function prune(DateTimeImmutable $now, ?bool $live, ?string $keepDays, int $maxHours): int
    {
        $hours = new EnergyHoursRepository($this->pdo);
        $clock = self::clock($live);
        $before = $this->before($now, $keepDays);
        $removed = $hours->prune($before, $maxHours, $clock);
        // Whoever set READINGS_KEEP_DAYS higher wants every minute for that long.
        if ($clock !== null && $before === $this->before($now, (string) self::MIN_DAYS)) {
            $removed += $hours->prune($now->modify('-' . self::ESTIMATE_DAYS . ' days')->format('Y-m-d 00:00:00'), $maxHours, $clock, true);
        }
        return $removed;
    }

    /** Whose minutes get old: everybody's in live mode, else those on the real clock. UIU's simulated day always stays (CR-007). */
    private static function clock(?bool $live): ?PlaceClock
    {
        return ($live ?? AppMode::isLive()) ? null : PlaceClock::real();
    }

    private function before(DateTimeImmutable $now, ?string $keepDays): string
    {
        $keepDays ??= Env::get('READINGS_KEEP_DAYS');
        $days = $keepDays === '' ? self::KEEP_DAYS
            : filter_var($keepDays, FILTER_VALIDATE_INT, ['options' => ['min_range' => self::MIN_DAYS, 'max_range' => 36500]]);
        if ($days === false) {
            throw new InvalidArgumentException('READINGS_KEEP_DAYS must be a whole number of days, at least ' . self::MIN_DAYS);
        }
        return $now->modify("-$days days")->format('Y-m-d 00:00:00');
    }
}
