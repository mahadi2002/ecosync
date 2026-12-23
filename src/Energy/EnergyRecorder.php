<?php
declare(strict_types=1);

namespace App\Energy;

use App\Devices\EnergyBasis;
use App\Repositories\EnergyFlowRepository;
use App\Simulation\ScenarioException;
use App\Simulation\ScenarioLoader;
use App\Solar\SolarMath;
use Closure;

/**
 * Writes each place's energy flow for the simulated minutes the clock just passed (CR-003), right
 * after the minute's energy readings: the load is those readings summed by place, the solar is
 * what the place's own inverter sent in the last 10 minutes, else its size times the radiation at that
 * minute (the scenario's, else the weather API's), and
 * EnergyFlow decides the battery, export and import. The battery charge carries over from the
 * previous minute of the same day and starts each day at its reserve.
 *
 * Also answers the rule engine (siteStates): where each place stands now, for the solar-surplus
 * and peak rules.
 */
final class EnergyRecorder
{
    public const DEFAULT_PEAK_START = '17:00';
    public const DEFAULT_PEAK_END = '23:00';
    /** A charger runs on surplus solar when the sun covers at least this share of it. */
    public const SURPLUS_SHARE = 0.8;

    /**
     * @param Closure(): array<string, string> $settings setting_key => value
     * @param Closure(): ?float $liveRadiation the weather API's W/m2 now, for a scenario that sets no solar
     */
    public function __construct(
        private readonly EnergyFlowRepository $repo,
        private readonly ScenarioLoader $loader,
        private readonly Closure $settings,
        private readonly Closure $liveRadiation,
    ) {
    }

    /** Minutes $first..$last (minute of the day) of $day, for every place. */
    public function record(string $day, int $first, int $last, ?string $csvPath): void
    {
        if ($first > $last) {
            return;
        }
        $rows = [];
        if ($csvPath !== null) {
            try {
                $rows = $this->loader->load($csvPath);
            } catch (ScenarioException) {
                $rows = [];
            }
        }
        [$peakStart, $peakEnd] = $this->peakWindow();
        $topUp = $this->peakCostsMore();
        $live = null;
        $from = sprintf('%s %s', $day, gmdate('H:i:s', $first * 60));
        $to = sprintf('%s %s', $day, gmdate('H:i:s', $last * 60));
        $loads = $this->repo->loadByMinute($from, $to);
        $window = EnergyBasis::WINDOW_MINUTES * 60;
        $inverters = $this->repo->solarReadings(date('Y-m-d H:i:s', strtotime($from) - $window), substr($to, 0, 16) . ':59');
        $out = [];
        foreach ($this->repo->sites() as $site) {
            $capacityWh = $site['battery_kwh'] * 1000;
            $soc = $this->repo->lastSoc($site['id'], "$day 00:00:00", $from) ?? EnergyFlow::startOfDayWh($capacityWh);
            for ($minute = $first; $minute <= $last; $minute++) {
                $radiation = $rows === [] ? null : ScenarioLoader::levelsAt($rows, $minute)['solar'];
                if ($radiation === null) {
                    $live ??= ['w' => ($this->liveRadiation)()];
                    $radiation = $live['w'];
                }
                $solarW = $site['solar_kw'] > 0 ? (SolarMath::estimateKw($site['solar_kw'], $radiation) ?? 0.0) * 1000 : 0.0;
                $time = gmdate('H:i', $minute * 60);
                foreach ($inverters[$site['id']] ?? [] as $r) { // the latest one that still counts at this minute
                    $age = strtotime("$day $time:59") - strtotime($r['at']);
                    if ($age >= 0 && $age < $window) {
                        $solarW = $r['watts'];
                    }
                }
                $peak = EnergyFlow::isPeak($time, $peakStart, $peakEnd);
                $flow = EnergyFlow::minute($solarW, $loads[$site['id']][$minute] ?? 0.0, $soc, $capacityWh, $peak, $site['exports'],
                    $topUp && !$peak ? EnergyFlow::topUpW($soc, $capacityWh, EnergyFlow::minutesUntil($time, $peakStart)) : 0.0);
                $soc = $flow['soc_wh'];
                $out[] = ['site_id' => $site['id'], 'minute_at' => "$day $time:00", 'flow' => $flow, 'peak' => $peak];
            }
        }
        $this->repo->save($out);
    }

    public function clearDay(string $day): void
    {
        $this->repo->clearDay("$day 00:00:00", "$day 23:59:59");
    }

    /** Whether peak power is dearer (as the settings or their defaults say): only then does the battery buy before the peak. */
    public function peakCostsMore(): bool
    {
        $all = ($this->settings)();
        $price = static fn (string $key, float $default): float => isset($all[$key]) && is_numeric($all[$key]) ? (float) $all[$key] : $default;
        return $price('peak_tariff_bdt_per_kwh', 12.0) > $price('tariff_bdt_per_kwh', 8.0);
    }

    /** @return array{0: string, 1: string} the peak window's start and end, "H:i" */
    public function peakWindow(): array
    {
        $all = ($this->settings)();
        $valid = static fn (?string $v, string $default): string => is_string($v) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $v) === 1 ? $v : $default;
        return [$valid($all['peak_start'] ?? null, self::DEFAULT_PEAK_START), $valid($all['peak_end'] ?? null, self::DEFAULT_PEAK_END)];
    }

    /**
     * Where each place stands at $now (Y-m-d H:i:s), for the rules: its zones, whether the sun alone
     * would run its chargers, and its grid import if its paused chargers ran.
     *
     * Both figures do not change when a rule switches a charger, so a rule acting on them never
     * flips a charger back and forth: the surplus is the solar minus the load of everything but the
     * chargers; the projected import is the import now plus the chargers a rule has paused.
     *
     * @return array<int, array{zones: list<int>, surplus_covers_chargers: bool, peak_over_limit: bool}>
     */
    public function siteStates(string $now): array
    {
        $day = substr($now, 0, 10);
        $latest = $this->repo->latest("$day 00:00:00", $now);
        $zones = $this->repo->zonesBySite();
        $chargers = [];
        foreach ($this->repo->chargers() as $c) {
            $chargers[$c['site_id']][] = $c;
        }
        [$peakStart, $peakEnd] = $this->peakWindow();
        $peak = EnergyFlow::isPeak(substr($now, 11, 5), $peakStart, $peakEnd);
        $out = [];
        foreach ($this->repo->sites() as $site) {
            $row = $latest[$site['id']] ?? null;
            $siteChargers = $chargers[$site['id']] ?? [];
            if ($row === null || $siteChargers === []) {
                $out[$site['id']] = ['zones' => $zones[$site['id']] ?? [], 'surplus_covers_chargers' => false, 'peak_over_limit' => false];
                continue;
            }
            $chargersOnW = 0.0;
            $pausedW = 0.0;
            $smallestW = PHP_FLOAT_MAX;
            foreach ($siteChargers as $c) {
                $smallestW = min($smallestW, $c['rated_watt']);
                if ($c['state'] === 'ON') {
                    $chargersOnW += $c['rated_watt'];
                } elseif (in_array($c['state'], ['PAUSED', 'THROTTLED'], true)) {
                    $pausedW += $c['rated_watt'];
                }
            }
            $baseLoadW = max(0.0, (float) $row['load_w'] - $chargersOnW);
            $headroomW = (float) $row['solar_w'] - $baseLoadW;
            $out[$site['id']] = [
                'zones' => $zones[$site['id']] ?? [],
                'surplus_covers_chargers' => $site['solar_kw'] > 0 && $headroomW >= self::SURPLUS_SHARE * $smallestW,
                'peak_over_limit' => $peak && $site['peak_limit_kw'] !== null
                    && (float) $row['import_w'] + $pausedW > $site['peak_limit_kw'] * 1000,
            ];
        }
        return $out;
    }
}
