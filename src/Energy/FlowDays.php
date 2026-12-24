<?php
declare(strict_types=1);

namespace App\Energy;

use App\Repositories\EnergyFlowRepository;
use App\Repositories\SettingsRepository;
use App\Services\SpaceScope;
use App\Simulation\SimulationEngineFactory;
use PDO;

/**
 * The Energy flow card's figures for past days, for the reports (CALC-2, CALC-9): each place's day added
 * up from site_energy_minutes with the card's own arithmetic (EnergyFlow::fromSums and money), so a report
 * and the card always say the same for the same day.
 */
final class FlowDays
{
    /** @var array<string, array<int, array<string, array{totals: array<string, mixed>, money: array{import_bdt: float, export_bdt: float, net_bdt: float}}>>> */
    private array $read = [];

    public function __construct(
        private readonly EnergyFlowRepository $flows,
        private readonly SettingsRepository $settings,
        private readonly EnergyRecorder $recorder,
        private readonly SpaceScope $scope,
    ) {
    }

    public static function create(PDO $pdo, ?SpaceScope $scope = null): self
    {
        return new self(new EnergyFlowRepository($pdo), new SettingsRepository($pdo), SimulationEngineFactory::energy($pdo), $scope ?? SpaceScope::everything());
    }

    /**
     * Each place's days with flow data in the period; a day without any is left out.
     *
     * @return array<int, array<string, array{totals: array<string, mixed>, money: array{import_bdt: float, export_bdt: float, net_bdt: float}}>>
     *         site id => "Y-m-d" => figures
     */
    public function days(string $from, string $to): array
    {
        if (!isset($this->read["$from $to"])) {
            $prices = $this->prices();
            $out = [];
            foreach ($this->flows->daySums($from, $to, $this->scope) as $row) {
                $totals = EnergyFlow::fromSums($row['sums'], $row['peak_import_w']);
                $out[$row['site_id']][$row['day']] = [
                    'totals' => $totals,
                    'money' => EnergyFlow::money($totals, $prices['tariff'], $prices['peak_tariff'], $prices['export_rate']),
                ];
            }
            $this->read = ["$from $to" => $out]; // the net bill and the solar part of one report ask for the same days
        }
        return $this->read["$from $to"];
    }

    /** @return array<int, bool> site id => whether it has panels or a battery now */
    public function withSolar(): array
    {
        $out = [];
        foreach ($this->flows->sites() as $site) {
            $out[$site['id']] = $site['solar_kw'] > 0 || $site['battery_kwh'] > 0;
        }
        return $out;
    }

    /**
     * The same model for a day the clock did not record, from its solar and load per hour, each spread evenly
     * over the hour's minutes.
     *
     * @param array<string, array{solar: float, load: float}> $hours "Y-m-d H:00:00" => kWh, all of one day
     * @return array<string, mixed> as EnergyFlow::totals()
     */
    public function fromHours(array $hours, float $batteryKwh): array
    {
        [$peakStart, $peakEnd] = $this->recorder->peakWindow();
        $topUp = $this->recorder->peakCostsMore();
        $capacityWh = $batteryKwh * 1000;
        $soc = EnergyFlow::startOfDayWh($capacityWh);
        $by = [];
        foreach ($hours as $hour => $h) {
            $by[substr((string) $hour, 11, 2)] = $h;
        }
        $minutes = [];
        for ($minute = 0; $minute < 1440; $minute++) {
            $time = gmdate('H:i', $minute * 60);
            $h = $by[substr($time, 0, 2)] ?? ['solar' => 0.0, 'load' => 0.0];
            $peak = EnergyFlow::isPeak($time, $peakStart, $peakEnd);
            // kWh in an hour is the same number as the average kW
            $flow = EnergyFlow::minute($h['solar'] * 1000, $h['load'] * 1000, $soc, $capacityWh, $peak, true,
                $topUp && !$peak ? EnergyFlow::topUpW($soc, $capacityWh, EnergyFlow::minutesUntil($time, $peakStart)) : 0.0);
            $soc = $flow['soc_wh'];
            $minutes[] = $flow + ['peak' => $peak];
        }
        return EnergyFlow::totals($minutes);
    }

    /** @return array{tariff: float, peak_tariff: float, export_rate: float} BDT per kWh */
    public function prices(): array
    {
        return self::pricesFrom($this->settings->all());
    }

    /**
     * @param array<string, string> $settings
     * @return array{tariff: float, peak_tariff: float, export_rate: float} BDT per kWh
     */
    public static function pricesFrom(array $settings): array
    {
        $number = static fn (string $key, float $default): float =>
            isset($settings[$key]) && is_numeric($settings[$key]) && (float) $settings[$key] >= 0 ? (float) $settings[$key] : $default;
        return [
            'tariff' => $number('tariff_bdt_per_kwh', 8.0),
            'peak_tariff' => $number('peak_tariff_bdt_per_kwh', 12.0),
            'export_rate' => $number('export_rate_bdt_per_kwh', 6.0),
        ];
    }
}
