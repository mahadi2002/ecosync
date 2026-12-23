<?php
declare(strict_types=1);

namespace App\Services;

use App\AppMode;
use App\Env;
use App\Repositories\EnergyHoursRepository;
use DateTimeImmutable;
use InvalidArgumentException;
use PDO;

/** Removes old minute readings in live mode once their hours are added up (CALC-10, bin/prune-readings.php). */
final class ReadingsCleanup
{
    public const KEEP_DAYS = 60;
    /** The alerts compare a device with its last 7 days (AlertRepository), so those minutes must stay. */
    public const MIN_DAYS = 8;

    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * @param bool|null $live null: as APP_MODE says
     * @param string|null $keepDays null: READINGS_KEEP_DAYS from .env
     * @return string what was done, for the log
     */
    public function run(DateTimeImmutable $now, ?bool $live = null, ?string $keepDays = null): string
    {
        if (!($live ?? AppMode::isLive())) {
            return 'APP_MODE is not live: nothing to do.';
        }
        $keepDays ??= Env::get('READINGS_KEEP_DAYS');
        $days = $keepDays === '' ? self::KEEP_DAYS
            : filter_var($keepDays, FILTER_VALIDATE_INT, ['options' => ['min_range' => self::MIN_DAYS, 'max_range' => 36500]]);
        if ($days === false) {
            throw new InvalidArgumentException('READINGS_KEEP_DAYS must be a whole number of days, at least ' . self::MIN_DAYS);
        }
        $before = $now->modify("-$days days")->format('Y-m-d 00:00:00');
        return (new EnergyHoursRepository($this->pdo))->prune($before) . " minute readings before $before removed; their hours stay.";
    }
}
