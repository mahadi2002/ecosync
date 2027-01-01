<?php
declare(strict_types=1);

namespace App\Services;

use App\Simulation\PlaceClock;
use App\AppMode;
use App\Devices\EnergyBasis;
use App\Models\User;
use App\Repositories\ClimateRepository;
use App\Repositories\DashboardRepository;
use App\Repositories\SettingsRepository;
use App\Simulation\ScenarioLevels;
use DateTimeImmutable;

/** Everything the dashboard shows: KPI cards, advisory banner, zones with devices (FR-07, FR-08, NFR-05). */
final class DashboardService
{
    // Grid carbon in g CO2/kWh. Bangladesh is mostly gas-fired, so it sits around 500-700.
    private const CARBON_MEDIUM_FROM = 400;
    private const CARBON_HIGH_FROM = 600;
    // Shortwave radiation in W/m2. FR-10 starts delayed heavy loads when solar is HIGH.
    private const SOLAR_MEDIUM_FROM = 200;
    private const SOLAR_HIGH_FROM = 500;
    // ExternalDataService refreshes every 5 minutes; older than 10 means a fetch failed or nobody refreshed.
    private const LIVE_FOR_MINUTES = 10;

    private const BANNERS = [
        'HIGH' => ['Grid carbon is high', 'Pause EV charging and delay heavy loads. Switch off what empty rooms do not need.'],
        'MEDIUM' => ['Grid carbon is moderate', 'Run only what is needed. Heavy loads can wait for a cleaner hour.'],
        'LOW' => ['Grid carbon is low', 'A good time for heavy loads such as EV charging.'],
        'UNKNOWN' => ['Grid carbon not available', 'No carbon data has been fetched yet. Devices keep running as they are.'],
    ];

    private readonly bool $live;

    public function __construct(
        private readonly DashboardRepository $dashboard,
        private readonly SettingsRepository $settings,
        private readonly ?ScenarioLevels $scenarioLevels = null,
        /** SCRUM-123: room climate on each zone; without it the answer has no climate key (the recorded demo) */
        private readonly ?ClimateRepository $climate = null,
        /** null reads APP_MODE; tests pass it */
        ?bool $live = null,
    ) {
        $this->live = $live ?? AppMode::isLive();
    }

    /**
     * SCRUM-129: with a $viewer, every room and device carries can_manage, true when the viewer may
     * switch its devices (the place rule of DeviceToggleService), so the page can lock the others.
     *
     * @return array<string, mixed> the GET /api/dashboard.php shape
     */
    public function build(DateTimeImmutable $now, ?User $viewer = null): array
    {
        $settings = $this->settings->all();
        $cache = $this->dashboard->externalCache();
        $sensorSince = $now->modify('-' . AppMode::SENSOR_SILENT_MINUTES . ' minutes')->format('Y-m-d H:i:s');
        $simTime = $this->dashboard->simTime() ?? $now->format('Y-m-d H:i:s');
        $rows = $this->dashboard->devices();
        $meters = $this->dashboard->meters(array_column($rows, 'sensor_seen_at', 'id'), $now);
        $devices = array_map(fn (array $row): array => self::device($row, $meters[(int) $row['id']] ?? null, $sensorSince, $now, (string) ($row['place_time'] ?? $simTime), $this->onRealClock($row)), $rows);

        $carbonRow = $cache['CARBON'] ?? null;
        $weatherRow = $cache['WEATHER'] ?? null;
        // A carbon or solar value the running scenario sets wins over the live API (SCRUM-89).
        $scenario = $this->scenarioLevels?->now() ?? ['carbon' => null, 'solar' => null];
        $intensity = $scenario['carbon'] ?? self::carbonIntensity($carbonRow['payload'] ?? null);
        $carbonLevel = self::carbonLevel($intensity);
        $weather = self::weather($weatherRow['payload'] ?? null);
        if ($scenario['solar'] !== null) {
            $weather['solar_w_m2'] = $scenario['solar'];
        }

        // Today is the day on the viewer's clock: the sum of its energy_readings (FR-15, FR-17). A viewer of UIU and
        // another place gets the other's real day next to it, not in it (CR-007).
        $otherTime = $this->dashboard->otherTime();
        $todayKwh = round($this->dashboard->kwhOfDay($this->dashboard->simDay() ?? $now->format('Y-m-d'), $otherTime === null ? null : $this->dashboard->clock()), 3);
        $factor = (float) ($settings['carbon_factor_kg_per_kwh'] ?? 0.55);

        $status = [
            'carbon' => ['status' => self::sourceStatus($carbonRow, $now), 'fetched_at' => $carbonRow['fetched_at'] ?? null],
            'weather' => ['status' => self::sourceStatus($weatherRow, $now), 'fetched_at' => $weatherRow['fetched_at'] ?? null],
        ];

        $other = null;
        if ($otherTime !== null) {
            $kwh = round($this->dashboard->kwhOfDay(substr($otherTime, 0, 10), PlaceClock::real()), 3);
            $other = ['real_time' => ['day' => substr($otherTime, 0, 10), 'kwh' => $kwh, 'kg' => round($kwh * $factor, 2)]];
        }

        return [
            'generated_at' => $now->format('Y-m-d H:i:s'),
            'api_status' => $status + ['overall' => self::worstStatus(array_column($status, 'status'))],
            'banner' => self::banner($carbonLevel, $intensity),
            'kpis' => [
                'grid_carbon' => [
                    'g_per_kwh' => $intensity,
                    'level' => $carbonLevel,
                    'zone' => $carbonRow['payload']['zone'] ?? null,
                    'source' => $scenario['carbon'] === null ? 'api' : 'scenario',
                ],
                'weather' => $weather + [
                    'solar_level' => self::solarLevel($weather['solar_w_m2']),
                    'solar_source' => $scenario['solar'] === null ? 'api' : 'scenario',
                ],
                'active_load' => [
                    'watts' => self::activeLoadWatts($devices),
                    'devices_on' => count(array_filter($devices, static fn (array $d): bool => $d['state'] === 'ON')),
                    'devices_total' => count($devices),
                ],
                'today_carbon' => ['kwh' => $todayKwh, 'kg' => round($todayKwh * $factor, 2)] + ($other ?? []),
                'carbon_saved' => self::carbonSaved($this->dashboard->latestSavingsRun()),
            ],
            'zones' => $this->withAccess($this->withClimate(self::zonesWithDevices($this->dashboard->zones(), $devices), $settings, $now), $viewer),
            'best_window' => $this->bestWindowNow($weatherRow['payload'] ?? null, $now),
        ];
    }

    /**
     * Whether a device's or room's place follows the real time: every place in live mode, every one but UIU otherwise.
     *
     * @param array<string, mixed> $row with its clock_id
     */
    private function onRealClock(array $row): bool
    {
        return $this->live || (int) ($row['clock_id'] ?? PlaceClock::UIU) === PlaceClock::REAL;
    }

    /**
     * SCRUM-129: may $viewer switch the devices of each room? CR-002: the owner of the room's Space and whom they let switch (and the
     * demo account in the UIU Space, SiteService::canSwitch). The rooms are already the viewer's own.
     *
     * @param list<array<string, mixed>> $zones
     * @return list<array<string, mixed>>
     */
    private function withAccess(array $zones, ?User $viewer): array
    {
        if ($viewer === null) {
            return $zones;
        }
        $sites = $this->dashboard->siteAccess();
        return array_map(static function (array $zone) use ($viewer, $sites): array {
            $site = is_int($zone['site_id']) ? ($sites[$zone['site_id']] ?? null) : null;
            $canManage = $site !== null && SiteService::canSwitch($viewer, $site['created_by'], $site['is_default'], (int) $zone['site_id']);
            $member = $canManage && in_array($zone['site_id'], $viewer->switches, true); // only the owner switches a safety-critical device off
            $zone['can_manage'] = $canManage;
            $zone['devices'] = array_map(static fn (array $d): array => $d + ['can_manage' => $canManage && !($member && $d['safety_critical'])], (array) $zone['devices']);
            return $zone;
        }, $zones);
    }

    /** The window ends by 18:00: after that there is no sun worth planning for (SCRUM-85). */
    public const BEST_WINDOW_LAST_HOUR = 18;

    /**
     * Today's best window for heavy loads (SCRUM-85). In a scenario that sets solar values, its
     * curve is the forecast and the simulated time is "now", so the card matches the simulated day.
     * Otherwise the weather API's hourly forecast, cached with the weather, and the real time.
     *
     * @return array{from: string, to: string, avg_w_m2: int, reason: string, source: string}|null
     */
    private function bestWindowNow(mixed $weatherPayload, DateTimeImmutable $now): ?array
    {
        $scenario = $this->scenarioLevels?->solarForecast();
        if ($scenario !== null) {
            $window = self::bestWindow($scenario['forecast'], substr($scenario['sim_time'], 11, 5));
            return $window === null ? null : $window + ['source' => 'scenario'];
        }
        $forecast = is_array($weatherPayload) && is_array($weatherPayload['forecast'] ?? null) ? $weatherPayload['forecast'] : [];
        $window = self::bestWindow($forecast, $now->format('H:i'));
        return $window === null ? null : $window + ['source' => 'api'];
    }

    /**
     * The block of $hours whole hours with the most sun, starting at or after $nowTime (HH:MM, rounded
     * up to the next full hour) and ending by 18:00. Ties go to the earliest block. Null when no block
     * is left today or none of them has any sun.
     *
     * @param list<mixed> $forecast [{hour: "11:00", solar_w_m2: 610}, ...]
     * @return array{from: string, to: string, avg_w_m2: int, reason: string}|null
     */
    public static function bestWindow(array $forecast, string $nowTime, int $hours = 2): ?array
    {
        $solar = [];
        foreach ($forecast as $f) {
            if (is_array($f) && is_string($f['hour'] ?? null) && preg_match('/^(\d{2}):00$/', $f['hour'], $m) === 1
                && (is_int($f['solar_w_m2'] ?? null) || is_float($f['solar_w_m2'] ?? null))) {
                $solar[(int) $m[1]] = (float) $f['solar_w_m2'];
            }
        }
        if (preg_match('/^(\d{2}):(\d{2})$/', $nowTime, $m) !== 1 || $hours < 1) {
            return null;
        }
        $first = (int) $m[1] + ((int) $m[2] > 0 ? 1 : 0);
        $best = null;
        for ($start = $first; $start + $hours <= self::BEST_WINDOW_LAST_HOUR; $start++) {
            $sum = 0.0;
            for ($h = $start; $h < $start + $hours; $h++) {
                if (!isset($solar[$h])) {
                    continue 2; // an hour without a forecast value: skip this block
                }
                $sum += $solar[$h];
            }
            $avg = $sum / $hours;
            if ($avg > 0 && ($best === null || $avg > $best[1])) {
                $best = [$start, $avg];
            }
        }
        if ($best === null) {
            return null;
        }
        return [
            'from' => sprintf('%02d:00', $best[0]),
            'to' => sprintf('%02d:00', $best[0] + $hours),
            'avg_w_m2' => (int) round($best[1]),
            'reason' => 'most sun',
        ];
    }

    /**
     * The latest savings run (FR-16); kg is null until the first run is stored.
     *
     * @param array<string, mixed>|null $run a savings_runs row
     * @return array{kg: float|null, run_at: string|null}
     */
    public static function carbonSaved(?array $run): array
    {
        return $run === null
            ? ['kg' => null, 'run_at' => null]
            : ['kg' => round(SavingsCalculator::savedInRow($run)['co2_saved_kg'], 2), 'run_at' => $run['created_at']];
    }

    /** @param list<array{state: string, rated_watt: int, now_watts?: int|string}> $devices */
    public static function activeLoadWatts(array $devices): int
    {
        $watts = 0;
        foreach ($devices as $device) {
            if ($device['state'] === 'ON') {
                $watts += (int) ($device['now_watts'] ?? $device['rated_watt']);
            }
        }
        return $watts;
    }

    public static function carbonLevel(?int $gramsPerKwh): string
    {
        return match (true) {
            $gramsPerKwh === null => 'UNKNOWN',
            $gramsPerKwh >= self::CARBON_HIGH_FROM => 'HIGH',
            $gramsPerKwh >= self::CARBON_MEDIUM_FROM => 'MEDIUM',
            default => 'LOW',
        };
    }

    public static function solarLevel(?float $wattsPerM2): string
    {
        return match (true) {
            $wattsPerM2 === null => 'UNKNOWN',
            $wattsPerM2 >= self::SOLAR_HIGH_FROM => 'HIGH',
            $wattsPerM2 >= self::SOLAR_MEDIUM_FROM => 'MEDIUM',
            default => 'LOW',
        };
    }

    /**
     * LIVE, STALE (show the last value with its time) or NO_DATA (NFR-05).
     *
     * @param array{ok: int, fetched_at: string}|null $row
     */
    public static function sourceStatus(?array $row, DateTimeImmutable $now): string
    {
        if ($row === null) {
            return 'NO_DATA';
        }
        $ageSeconds = $now->getTimestamp() - (new DateTimeImmutable($row['fetched_at']))->getTimestamp();
        return $row['ok'] === 1 && $ageSeconds <= self::LIVE_FOR_MINUTES * 60 ? 'LIVE' : 'STALE';
    }

    /**
     * Reads the Electricity Maps answer as stored (carbonIntensity) or a flat carbon_intensity.
     */
    public static function carbonIntensity(mixed $payload): ?int
    {
        $value = is_array($payload) ? ($payload['carbonIntensity'] ?? $payload['carbon_intensity'] ?? null) : null;
        return is_int($value) || is_float($value) ? (int) round($value) : null;
    }

    /** @return array{level: string, title: string, message: string, g_per_kwh: int|null} */
    public static function banner(string $carbonLevel, ?int $gramsPerKwh): array
    {
        [$title, $message] = self::BANNERS[$carbonLevel] ?? self::BANNERS['UNKNOWN'];
        return ['level' => $carbonLevel, 'title' => $title, 'message' => $message, 'g_per_kwh' => $gramsPerKwh];
    }

    /**
     * Open-Meteo "current" block, as stored or flattened.
     *
     * @return array{temperature_c: float|null, cloud_cover_pct: float|null, solar_w_m2: float|null}
     */
    public static function weather(mixed $payload): array
    {
        $current = is_array($payload) ? (is_array($payload['current'] ?? null) ? $payload['current'] : $payload) : [];
        $number = static fn (string $key): ?float => is_int($current[$key] ?? null) || is_float($current[$key] ?? null) ? (float) $current[$key] : null;
        return [
            'temperature_c' => $number('temperature_2m'),
            'cloud_cover_pct' => $number('cloud_cover'),
            'solar_w_m2' => $number('shortwave_radiation'),
        ];
    }

    /** @param list<string> $statuses */
    private static function worstStatus(array $statuses): string
    {
        foreach (['NO_DATA', 'STALE'] as $bad) {
            if (in_array($bad, $statuses, true)) {
                return $bad;
            }
        }
        return 'LIVE';
    }

    /**
     * @param array<string, mixed> $row
     * @param array{watts: ?float, last_at: string, silent: bool, kwh_today: float}|null $meter
     * @return array<string, mixed>
     */
    private static function device(array $row, ?array $meter, string $sensorSince, DateTimeImmutable $now, string $simTime, bool $live): array
    {
        return [
            'id' => (int) $row['id'],
            'zone_id' => (int) $row['zone_id'],
            'name' => $row['name'],
            'category' => $row['category'],
            'rated_watt' => (int) $row['rated_watt'],
            // What it draws while ON. On the real clock nothing is known, and nothing counted, while its meter is silent.
            'now_watts' => $live && $meter !== null && $meter['silent'] ? 0 : (int) ($row['now_watts'] ?? $row['rated_watt']),
            'priority' => $row['priority'],
            'safety_critical' => (bool) $row['safety_critical'],
            'state' => $row['state'],
            // Only while it holds: a hand switch keeps the rules away for an hour of the building's clock.
            'override_until' => $row['override_until'] !== null && $row['override_until'] > $simTime ? $row['override_until'] : null,
            'active_hours' => (float) $row['active_hours'],
            'energy_kwh' => (float) $row['energy_kwh'],
            // CR-001: a real sensor reported in the last few minutes, else the scenario stands in.
            'source' => ($row['sensor_seen_at'] ?? null) !== null && $row['sensor_seen_at'] >= $sensorSince ? 'SENSOR' : 'SIMULATED',
            // SCRUM-111: added fields only (the showcase demo reads the ones above).
            'watt_source' => $row['watt_source'] ?? 'LABEL',
            // The figures above follow the clock of the place: on UIU's simulated day they are never measured (J3-1).
            'energy_basis' => $live ? EnergyBasis::now($row['sensor_seen_at'] ?? null, $now) : EnergyBasis::ESTIMATED,
            // What its real meter says, on the real clock; null without one. Never part of a simulated total.
            'meter' => $meter,
        ];
    }

    private static function idOrNull(mixed $id): ?int
    {
        return $id === null ? null : (int) $id;
    }

    /**
     * SCRUM-123: each zone's latest temperature, CO2 and PM2.5 at the simulated time (null when there is
     * none from the last hour), and whether CO2 or PM2.5 is high (settings co2_high_ppm, pm25_high).
     *
     * @param list<array<string, mixed>> $zones
     * @param array<string, string> $settings
     * @return list<array<string, mixed>>
     */
    private function withClimate(array $zones, array $settings, DateTimeImmutable $now): array
    {
        if ($this->climate === null) {
            return $zones;
        }
        $latest = $this->climate->latest($this->dashboard->simTime() ?? $now->format('Y-m-d H:i:s'));
        $otherTime = $this->dashboard->otherTime();
        if ($otherTime !== null) { // CR-007: each room at the time of its own place
            $real = array_fill_keys($this->dashboard->realClockZoneIds(), true);
            $latest = array_diff_key($latest, $real) + array_intersect_key($this->climate->latest($otherTime), $real);
        }
        $co2High = is_numeric($settings['co2_high_ppm'] ?? null) ? (float) $settings['co2_high_ppm'] : 1000.0;
        $pm25High = is_numeric($settings['pm25_high'] ?? null) ? (float) $settings['pm25_high'] : 35.0;
        return array_map(static function (array $zone) use ($latest, $co2High, $pm25High): array {
            $c = $latest[$zone['id']] ?? null;
            $zone['climate'] = $c === null ? null : $c + [
                'co2_high' => $c['co2_ppm'] !== null && $c['co2_ppm'] > $co2High,
                'pm25_high' => $c['pm25'] !== null && $c['pm25'] > $pm25High,
            ];
            return $zone;
        }, $zones);
    }

    /**
     * @param list<array<string, mixed>> $zones
     * @param list<array<string, mixed>> $devices
     * @return list<array<string, mixed>>
     */
    private static function zonesWithDevices(array $zones, array $devices): array
    {
        $byZone = [];
        foreach ($devices as $device) {
            $byZone[$device['zone_id']][] = $device;
        }
        return array_map(static function (array $zone) use ($byZone): array {
            $zoneDevices = $byZone[(int) $zone['id']] ?? [];
            return [
                'id' => (int) $zone['id'],
                'name' => $zone['name'],
                'floor' => $zone['floor'],
                'type' => $zone['type'],
                'occupied' => (bool) $zone['occupied'],
                'load_watts' => self::activeLoadWatts($zoneDevices),
                'devices' => $zoneDevices,
                // SCRUM-110: where the zone sits, for the floor and unit headings.
                'site_id' => self::idOrNull($zone['site_id'] ?? null),
                'site_name' => $zone['site_name'] ?? null,
                'site_type_label' => $zone['site_type_label'] ?? null, // SCRUM-120: "Mosque" for a place of type OTHER
                'floor_id' => self::idOrNull($zone['floor_id'] ?? null),
                'floor_name' => $zone['floor_name'] ?? null,
                'unit_id' => self::idOrNull($zone['unit_id'] ?? null),
                'unit_name' => $zone['unit_name'] ?? null,
            ];
        }, $zones);
    }
}
