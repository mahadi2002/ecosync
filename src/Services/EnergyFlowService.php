<?php
declare(strict_types=1);

namespace App\Services;

use App\Simulation\PlaceClock;
use App\AppMode;
use App\Devices\EnergyBasis;
use App\Energy\EnergyFlow;
use App\Energy\PowerCut;
use App\Energy\Prices;
use App\Models\User;
use App\Repositories\EnergyFlowRepository;
use App\Repositories\SimulationRepository;
use PDO;

/**
 * Each place's energy flow for the day so far, on the clock of the place (CR-003, CR-007): where the power is coming from and
 * going to now, the day's totals (solar, used on site, battery in and out, sold, bought, the peak
 * grid draw), the money (grid bought at the normal and the peak price, solar sold) and an hourly
 * series for a chart. Read from site_energy_minutes, which the clock writes.
 */
final class EnergyFlowService
{
    public function __construct(
        private readonly EnergyFlowRepository $flows,
        private readonly SimulationRepository $simulation,
        private readonly Prices $prices,
        /** CR-007: the clock of every place but UIU; null: one clock for all */
        private readonly ?SimulationRepository $realClock = null,
    ) {
    }

    public static function create(PDO $pdo): self
    {
        return new self(
            new EnergyFlowRepository($pdo),
            new SimulationRepository($pdo),
            Prices::create($pdo),
            AppMode::isLive() ? null : new SimulationRepository($pdo, PlaceClock::real()),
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
        $building = [$state['sim_time'] ?? date('Y-m-d H:i:s'), AppMode::isLive() || ($state['running'] ?? false)];
        // The real clock always runs, on a live server and for every place but UIU.
        $others = $this->realClock === null ? $building : [$this->realClock->scenarioAndTime()['sim_time'] ?? date('Y-m-d H:i:s'), true];
        $shown = null; // the card's own time: UIU's when it is among the places
        [$peakStart, $peakEnd] = $this->prices->window();
        $topUp = false;
        $sites = [];
        foreach ($this->flows->sites() as $site) {
            if ($scope !== null ? !$scope->includes($site['id']) : !SiteService::canManage($viewer, $site['created_by'])) {
                continue;
            }
            [$now, $running] = $site['is_default'] ? $building : $others;
            $day = substr($now, 0, 10);
            $shown = $site['is_default'] ? $building : ($shown ?? $others);
            $topUp = $topUp || ($site['battery_kwh'] > 0 && $this->prices->peakCostsMore($site['id']));
            $minutes = $this->flows->minutes($site['id'], "$day 00:00:00", $now);
            $totals = EnergyFlow::totals($minutes);
            $last = $minutes === [] ? null : $minutes[array_key_last($minutes)];
            $basis = $last !== null && $this->flows->solarMeasured($site['id'], (string) $last['minute_at'], (float) $last['solar_w']) ? EnergyBasis::MEASURED : EnergyBasis::ESTIMATED;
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
                'power_cut_since' => PowerCut::isDown($site['power_cut_since'], $now) ? $site['power_cut_since'] : null,
                'now' => $last === null ? null : self::now($last, $site['battery_kwh']) + ['solar_basis' => $basis],
                'totals' => $totals,
                'money' => EnergyFlow::money($totals, $this->prices, $site['id']),
                'price_note' => $this->prices->note([$site['id']]),
                'hours' => self::hours($minutes),
            ];
        }
        [$now, $running] = $shown ?? $others;
        return [
            'sim_time' => $now,
            'running' => $running,
            // When a battery the sun has not filled tops up from the grid; null where no battery pays a dearer peak.
            'top_up_from' => $topUp
                ? gmdate('H:i', (EnergyFlow::minutesUntil('00:00', $peakStart) * 60 + 86400 - EnergyFlow::TOP_UP_HOURS * 3600) % 86400) : null,
            'peak' => ['start' => $peakStart, 'end' => $peakEnd, 'now' => EnergyFlow::isPeak(substr($now, 11, 5), $peakStart, $peakEnd)],
            'prices' => ['export_rate' => $this->prices->exportRate()],
            'battery' => ['reserve_share' => EnergyFlow::RESERVE_SHARE, 'c_rate' => EnergyFlow::C_RATE, 'efficiency' => EnergyFlow::CHARGE_EFFICIENCY],
            'sites' => $sites,
        ];
    }

    public const DAY_STEP_MINUTES = 10;

    /**
     * The day so far for the bar under the menu. Now counts the devices that are on at this moment, like the dashboard's
     * Active load. A place on the building's clock is never added to one on the real clock: UIU is shown alone.
     *
     * @return array{time: string, step_minutes: int, has_solar: bool, points: list<array{int, float, float}>, now: array{load_kw: float, solar_kw: float}}
     */
    public function day(SpaceScope $scope): array
    {
        $sites = array_values(array_filter($this->flows->sites(), static fn (array $s): bool => $scope->includes($s['id'])));
        $uiu = array_values(array_filter($sites, static fn (array $s): bool => $s['is_default']));
        $sites = $uiu === [] ? $sites : $uiu;
        $clock = $uiu === [] && $this->realClock !== null ? $this->realClock : $this->simulation;
        $now = $clock->scenarioAndTime()['sim_time'] ?? date('Y-m-d H:i:s');
        $day = substr($now, 0, 10);
        [$peakStart] = $this->prices->window();
        $latest = $this->flows->latest("$day 00:00:00", $now);
        $loadKw = $solarKw = 0.0;
        foreach ($sites as $site) {
            $last = $latest[$site['id']] ?? null;
            if ($last === null) {
                continue;
            }
            $flow = self::now($this->withDevicesNow($last, $site, $day, $now, $peakStart), $site['battery_kwh']);
            $loadKw += $flow['load_kw'];
            $solarKw += $flow['solar_used_kw'];
        }
        return [
            'time' => substr($now, 11, 5),
            'step_minutes' => self::DAY_STEP_MINUTES,
            'has_solar' => array_filter($sites, static fn (array $s): bool => $s['solar_kw'] > 0) !== [],
            'points' => $this->flows->curve(array_column($sites, 'id'), "$day 00:00:00", $now, self::DAY_STEP_MINUTES),
            'now' => ['load_kw' => round($loadKw, 2), 'solar_kw' => round($solarKw, 2)],
        ];
    }

    /**
     * While the clock is paused no minute is written, so a device switched by hand would not show. This splits the
     * power of the devices that are on now with the last minute's sun and battery. The day's totals do not change.
     *
     * @param array<string, mixed> $last
     * @param array{id: int, battery_kwh: float, exports: bool, power_cut_since: ?string} $site
     * @return array<string, mixed>
     */
    private function withDevicesNow(array $last, array $site, string $day, string $now, string $peakStart): array
    {
        $loadW = $this->flows->loadNow($site['id'], "$day 00:00:00", $now, AppMode::isLive() ? date('Y-m-d H:i:s', time() - AppMode::SENSOR_SILENT_MINUTES * 60) : null);
        $flow = PowerCut::isDown($site['power_cut_since'], $now) ? PowerCut::minute((float) $last['solar_w'], $loadW, (float) $last['soc_wh'], $site['battery_kwh'] * 1000) : EnergyFlow::minute(
            (float) $last['solar_w'],
            $loadW,
            (float) $last['soc_wh'],
            $site['battery_kwh'] * 1000,
            (bool) $last['peak'],
            $site['exports'],
            $this->prices->peakCostsMore($site['id']) ? EnergyFlow::topUpW((float) $last['soc_wh'], $site['battery_kwh'] * 1000,
                EnergyFlow::minutesUntil(substr((string) $last['minute_at'], 11, 5), $peakStart)) : 0.0,
        );
        return ['minute_at' => $last['minute_at'], 'peak' => $last['peak'], 'soc_wh' => $last['soc_wh']] + $flow;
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
            'unserved_kw' => round((float) ($m['unserved_w'] ?? 0) / 1000, 2),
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
