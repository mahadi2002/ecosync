<?php
declare(strict_types=1);

namespace App\Services;

use App\AppMode;
use App\Energy\EnergyFlow;
use App\Energy\EnergyRecorder;
use App\Models\User;
use App\Repositories\EnergyFlowRepository;
use App\Repositories\SettingsRepository;
use App\Repositories\SimulationRepository;
use App\Simulation\SimulationEngineFactory;
use PDO;

/**
 * Each place's energy flow for the simulated day so far (CR-003): where the power is coming from and
 * going to now, the day's totals (solar, used on site, battery in and out, sold, bought, the peak
 * grid draw), the money (grid bought at the normal and the peak price, solar sold) and an hourly
 * series for a chart. Read from site_energy_minutes, which the clock writes.
 */
final class EnergyFlowService
{
    public function __construct(
        private readonly EnergyFlowRepository $flows,
        private readonly SimulationRepository $simulation,
        private readonly SettingsRepository $settings,
        private readonly EnergyRecorder $recorder,
    ) {
    }

    public static function create(PDO $pdo): self
    {
        return new self(
            new EnergyFlowRepository($pdo),
            new SimulationRepository($pdo),
            new SettingsRepository($pdo),
            SimulationEngineFactory::energy($pdo),
        );
    }

    /**
     * CR-002: only the viewer's Spaces ($scope, SpaceScope::of); without a scope, the Spaces the viewer owns.
     *
     * @return array<string, mixed>
     */
    public function today(User $viewer, ?SpaceScope $scope = null): array
    {
        $state = $this->simulation->scenarioAndTime();
        $now = $state['sim_time'] ?? date('Y-m-d H:i:s');
        $day = substr($now, 0, 10);
        // A live server's clock is the real time, so it always runs.
        $running = AppMode::isLive() || ($state['running'] ?? false);
        [$peakStart, $peakEnd] = $this->recorder->peakWindow();
        $prices = $this->prices();
        $sites = [];
        foreach ($this->flows->sites() as $site) {
            if ($scope !== null ? !$scope->includes($site['id']) : !SiteService::canManage($viewer, $site['created_by'])) {
                continue;
            }
            $minutes = $this->flows->minutes($site['id'], "$day 00:00:00", $now);
            $totals = EnergyFlow::totals($minutes);
            $last = $minutes === [] ? null : $minutes[array_key_last($minutes)];
            if ($last !== null && !$running) {
                $last = $this->withDevicesNow($last, $site, $day, $now, $peakStart);
            }
            $sites[] = [
                'site_id' => $site['id'],
                'name' => $site['name'],
                'solar_kw' => $site['solar_kw'],
                'battery_kwh' => $site['battery_kwh'],
                'exports' => $site['exports'],
                'peak_limit_kw' => $site['peak_limit_kw'],
                'now' => $last === null ? null : self::now($last, $site['battery_kwh']),
                'totals' => $totals,
                'money' => EnergyFlow::money($totals, $prices['tariff'], $prices['peak_tariff'], $prices['export_rate']),
                'hours' => self::hours($minutes),
            ];
        }
        return [
            'sim_time' => $now,
            'running' => $running,
            // When a battery the sun has not filled tops up from the grid; null where peak power costs no more.
            'top_up_from' => $this->recorder->peakCostsMore()
                ? gmdate('H:i', (EnergyFlow::minutesUntil('00:00', $peakStart) * 60 + 86400 - EnergyFlow::TOP_UP_HOURS * 3600) % 86400) : null,
            'peak' => ['start' => $peakStart, 'end' => $peakEnd, 'now' => EnergyFlow::isPeak(substr($now, 11, 5), $peakStart, $peakEnd)],
            'prices' => $prices,
            'battery' => ['reserve_share' => EnergyFlow::RESERVE_SHARE, 'c_rate' => EnergyFlow::C_RATE, 'efficiency' => EnergyFlow::CHARGE_EFFICIENCY],
            'sites' => $sites,
        ];
    }

    /**
     * While the clock is paused no minute is written, so a device switched by hand would not show. This splits the
     * power of the devices that are on now with the last minute's sun and battery. The day's totals do not change.
     *
     * @param array<string, mixed> $last
     * @param array{id: int, battery_kwh: float, exports: bool} $site
     * @return array<string, mixed>
     */
    private function withDevicesNow(array $last, array $site, string $day, string $now, string $peakStart): array
    {
        $flow = EnergyFlow::minute(
            (float) $last['solar_w'],
            $this->flows->loadNow($site['id'], "$day 00:00:00", $now),
            (float) $last['soc_wh'],
            $site['battery_kwh'] * 1000,
            (bool) $last['peak'],
            $site['exports'],
            $this->recorder->peakCostsMore() ? EnergyFlow::topUpW((float) $last['soc_wh'], $site['battery_kwh'] * 1000,
                EnergyFlow::minutesUntil(substr((string) $last['minute_at'], 11, 5), $peakStart)) : 0.0,
        );
        return ['minute_at' => $last['minute_at'], 'peak' => $last['peak'], 'soc_wh' => $last['soc_wh']] + $flow;
    }

    /** @return array{tariff: float, peak_tariff: float, export_rate: float} BDT per kWh */
    private function prices(): array
    {
        $all = $this->settings->all();
        $number = static fn (string $key, float $default): float =>
            isset($all[$key]) && is_numeric($all[$key]) && (float) $all[$key] >= 0 ? (float) $all[$key] : $default;
        return [
            'tariff' => $number('tariff_bdt_per_kwh', 8.0),
            'peak_tariff' => $number('peak_tariff_bdt_per_kwh', 12.0),
            'export_rate' => $number('export_rate_bdt_per_kwh', 6.0),
        ];
    }

    /**
     * @param array<string, mixed> $m
     * @return array<string, mixed> kW, and the battery charge as kWh and a share
     */
    private static function now(array $m, float $batteryKwh): array
    {
        $kw = static fn (string $key): float => round((float) $m[$key] / 1000, 2);
        return [
            'at' => (string) $m['minute_at'],
            'solar_kw' => $kw('solar_w'),
            'load_kw' => $kw('load_w'),
            'solar_used_kw' => $kw('solar_used_w'),
            'battery_charge_kw' => $kw('charge_w'),
            'battery_from_grid_kw' => round(EnergyFlow::gridChargeW($m) / 1000, 2),
            'battery_discharge_kw' => $kw('discharge_w'),
            'export_kw' => $kw('export_w'),
            'import_kw' => $kw('import_w'),
            'curtailed_kw' => $kw('curtailed_w'),
            'battery_kwh' => round((float) $m['soc_wh'] / 1000, 2),
            'battery_share' => $batteryKwh > 0 ? round((float) $m['soc_wh'] / ($batteryKwh * 1000), 3) : null,
            'peak' => (bool) $m['peak'],
        ];
    }

    /**
     * kWh per hour for the chart: solar, load, bought, sold, and the battery charge at the hour's end.
     *
     * @param list<array<string, mixed>> $minutes
     * @return list<array{hour: string, solar_kwh: float, load_kwh: float, import_kwh: float, export_kwh: float, battery_kwh: float}>
     */
    private static function hours(array $minutes): array
    {
        $by = [];
        foreach ($minutes as $m) {
            $h = substr((string) $m['minute_at'], 11, 2) . ':00';
            $by[$h] ??= ['solar' => 0.0, 'load' => 0.0, 'import' => 0.0, 'export' => 0.0, 'soc' => 0.0];
            $by[$h]['solar'] += (float) $m['solar_w'];
            $by[$h]['load'] += (float) $m['load_w'];
            $by[$h]['import'] += (float) $m['import_w'];
            $by[$h]['export'] += (float) $m['export_w'];
            $by[$h]['soc'] = (float) $m['soc_wh'];
        }
        $out = [];
        foreach ($by as $hour => $v) {
            $out[] = [
                'hour' => $hour,
                'solar_kwh' => round($v['solar'] / 60000, 3),
                'load_kwh' => round($v['load'] / 60000, 3),
                'import_kwh' => round($v['import'] / 60000, 3),
                'export_kwh' => round($v['export'] / 60000, 3),
                'battery_kwh' => round($v['soc'] / 1000, 2),
            ];
        }
        return $out;
    }
}
