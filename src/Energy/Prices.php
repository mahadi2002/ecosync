<?php
declare(strict_types=1);

namespace App\Energy;

use App\Repositories\SettingsRepository;
use App\Repositories\TariffRepository;
use PDO;

/**
 * What a kWh costs, for every page (audit J3-4, LEAD-3): the savings, the reports, the planner, the energy flow, the
 * net bill, the set-up estimate and the Eco Board all ask here. Each place pays the price of its customer class
 * (the tariffs table, one row per place type, with its source and date): an off-peak and a peak price, by the hour
 * the energy was used in. Where the hour is not known (the set-up estimate), the class's flat price counts.
 * A home has one average price all day: its slab prices depend on the whole month's use.
 * The peak hours and the price of solar sold are settings.
 *
 * Energy charge only: demand charge, meter rent and VAT are not in it.
 */
final class Prices
{
    public const DEFAULT_PEAK_START = '17:00';
    public const DEFAULT_PEAK_END = '23:00';
    public const DEFAULT_EXPORT_RATE = 6.0;
    /** The average home price, also for a place type without a row in the tariffs table. */
    public const HOME_PRICE = 8.0;
    private const HOME_CLASS = 'LT-A';
    private const HOME = ['code' => self::HOME_CLASS, 'name' => 'Residential', 'flat' => self::HOME_PRICE, 'off_peak' => self::HOME_PRICE, 'peak' => self::HOME_PRICE];

    /** @var array<int, float> hour of the day => the share of it inside the peak window */
    private array $peakShare = [];

    /**
     * @param array<int, array{code: string, name: string, flat: float, off_peak: float, peak: float}> $bySite site id => its class
     * @param array<string, string> $settings
     */
    public function __construct(private readonly array $bySite, private readonly array $settings)
    {
        [$start, $end] = $this->window();
        for ($minute = 0; $minute < 1440; $minute++) {
            $hour = intdiv($minute, 60);
            $this->peakShare[$hour] = ($this->peakShare[$hour] ?? 0.0) + (EnergyFlow::isPeak(gmdate('H:i', $minute * 60), $start, $end) ? 1 / 60 : 0.0);
        }
    }

    public static function create(PDO $pdo): self
    {
        return new self((new TariffRepository($pdo))->bySite(), (new SettingsRepository($pdo))->all());
    }

    /** @return array<string, string> place type => its price in words, as note() */
    public static function notesByType(PDO $pdo): array
    {
        $settings = (new SettingsRepository($pdo))->all();
        return array_map(static fn (array $price): string => (new self([$price], $settings))->note([0]), (new TariffRepository($pdo))->byType());
    }

    /** @return array{code: string, name: string, flat: float, off_peak: float, peak: float} BDT per kWh */
    public function site(int $siteId): array
    {
        return $this->bySite[$siteId] ?? self::HOME;
    }

    /** @return array{0: string, 1: string} the peak hours' start and end, "H:i" */
    public function window(): array
    {
        $time = fn (string $key, string $default): string =>
            preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $this->settings[$key] ?? '') === 1 ? $this->settings[$key] : $default;
        return [$time('peak_start', self::DEFAULT_PEAK_START), $time('peak_end', self::DEFAULT_PEAK_END)];
    }

    /** What the distributor pays or credits per kWh of solar sent to the grid. */
    public function exportRate(): float
    {
        $value = $this->settings['export_rate_bdt_per_kwh'] ?? null;
        return is_numeric($value) && (float) $value >= 0 ? (float) $value : self::DEFAULT_EXPORT_RATE;
    }

    /** Whether peak power is dearer for this place: only then does its battery buy before the peak. */
    public function peakCostsMore(int $siteId): bool
    {
        return $this->site($siteId)['peak'] > $this->site($siteId)['off_peak'];
    }

    /** BDT for energy of which $peakKwh was used in the peak hours. */
    public function cost(int $siteId, float $kwh, float $peakKwh): float
    {
        $price = $this->site($siteId);
        return ($kwh - $peakKwh) * $price['off_peak'] + $peakKwh * $price['peak'];
    }

    /** @param array<int, float> $hours hour of the day (0 to 23) => kWh */
    public function costOfHours(int $siteId, array $hours): float
    {
        $peak = 0.0;
        foreach ($hours as $hour => $kwh) {
            $peak += $kwh * $this->peakShare[$hour];
        }
        return $this->cost($siteId, array_sum($hours), $peak);
    }

    /**
     * A place's price through the day, as EnergyIntegrator wants a rate.
     *
     * @return array<int, float> second of the day => BDT per kWh from then on
     */
    public function through(int $siteId): array
    {
        [$start, $end] = $this->window();
        $price = $this->site($siteId);
        $at = static fn (string $time): float => EnergyFlow::isPeak($time, $start, $end) ? $price['peak'] : $price['off_peak'];
        $steps = [];
        foreach (['00:00', $start, $end] as $time) {
            $steps[((int) substr($time, 0, 2) * 60 + (int) substr($time, 3, 2)) * 60] = $at($time);
        }
        ksort($steps);
        return $steps;
    }

    /**
     * The price in words, for the pages: "BDT 11.32 per kWh, BDT 15.72 from 17:00 to 23:00 (class MT-5)".
     *
     * @param list<int> $siteIds the places a figure covers; several classes are listed one after the other, none gives ''
     */
    public function note(array $siteIds): string
    {
        [$start, $end] = $this->window();
        $notes = [];
        foreach ($siteIds as $id) {
            $p = $this->site($id);
            $notes[$p['code']] = sprintf('BDT %.2f per kWh', $p['off_peak'])
                . ($p['peak'] === $p['off_peak'] ? '' : sprintf(', BDT %.2f from %s to %s', $p['peak'], $start, $end))
                . ($p['code'] === self::HOME_CLASS ? ' (average home price)' : " (class {$p['code']})");
        }
        return implode('; ', $notes);
    }
}
