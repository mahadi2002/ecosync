<?php
declare(strict_types=1);

namespace App\Services;

use App\AppMode;
use App\Repositories\ClimateRepository;
use App\Repositories\DashboardRepository;
use App\Repositories\SiteRepository;
use DateTimeImmutable;
use PDO;

/**
 * The public Eco Board (SCRUM-39): a lobby screen anyone can open without logging in.
 * Only building-wide totals leave here. No zone or device names or ids, no QR tokens, no user data.
 *
 * Besides the building (load now and today, where the load goes, rooms in use, savings), the board shows
 * the outside conditions that matter for using power in Dhaka: outdoor air (Open-Meteo Air Quality),
 * sun and temperature (Open-Meteo), and grid carbon (Electricity Maps), each with its status and the
 * time it was fetched. A cached value older than SHOW_FOR_MINUTES is not shown at all.
 */
final class EcoBoardService
{
    /** A zone needs this many occupied minutes today to be ranked (SCRUM-86). */
    public const LEADERBOARD_MIN_OCCUPIED_MINUTES = 60;
    /** How many rooms the leaderboard shows (SCRUM-86). */
    public const LEADERBOARD_SIZE = 3;
    /** A cached outside value (air, weather, carbon) older than this is not shown, only its status. */
    public const SHOW_FOR_MINUTES = 180;

    /** Where the load goes now: device categories grouped for a lobby reader. Safety-critical devices count as always on. */
    private const LOAD_GROUPS = [
        'always_on' => 'Always on (safety)',
        'ev' => 'EV charging',
        'cooling' => 'Cooling and fans',
        'lighting' => 'Lighting',
        'it' => 'Computers and IT',
        'other' => 'Other appliances',
    ];

    /** US EPA AQI bands: upper bound => [key, label]. */
    private const AQI_BANDS = [
        50 => ['good', 'Good'],
        100 => ['moderate', 'Moderate'],
        150 => ['sensitive', 'Unhealthy for sensitive groups'],
        200 => ['unhealthy', 'Unhealthy'],
        300 => ['very-unhealthy', 'Very unhealthy'],
        PHP_INT_MAX => ['hazardous', 'Hazardous'],
    ];

    public function __construct(
        private readonly DashboardRepository $dashboard,
        /** Indoor PM2.5 next to the outdoor value; without it indoor_pm2_5 is null. */
        private readonly ?ClimateRepository $climate = null,
    ) {
    }

    /**
     * The public lobby board: the UIU building (the default site) only. Since Spaces are private (CR-002),
     * another owner's rooms, devices and power never count on a public screen.
     */
    public static function publicBoard(PDO $pdo): self
    {
        $site = (new SiteRepository($pdo))->defaultSiteId();
        // operator: the savings run is the UIU building's own figure, so its public board may show it.
        $scope = SpaceScope::sites($site === null ? [] : [$site], $site !== null);
        return new self(new DashboardRepository($pdo, $scope), new ClimateRepository($pdo));
    }

    /**
     * Saved figures come from the latest savings run (FR-16) and are null until one is stored.
     * The carbon intensity is null when no carbon data has been fetched.
     *
     * @return array{generated_at: string, active_load_kw: float, devices_on: int, devices_total: int,
     *               zones_occupied: int, zones_total: int, zones_counted: int, carbon_intensity_g_per_kwh: int|null,
     *               saved_kwh: float|null, saved_co2_kg: float|null, saved_bdt: float|null, saved_price_note: string|null,
     *               leaderboard: list<array{rank: int, zone: string, kwh_per_occupied_hour: float}>,
     *               mode: string, building_time: string, load_now: list<array{key: string, label: string, kw: float}>,
     *               load_today: list<array{t: string, kw: float}>, saved_at: string|null, indoor_pm2_5: float|null,
     *               air: array<string, mixed>, weather: array<string, mixed>, carbon: array<string, mixed>}
     */
    public function build(DateTimeImmutable $now): array
    {
        $devices = $this->dashboard->devices();
        $zones = $this->dashboard->zones();
        $run = $this->dashboard->latestSavingsRun();
        $saved = $run === null ? null : SavingsCalculator::savedInRow($run);
        $cache = $this->dashboard->externalCache();
        $carbon = $cache['CARBON'] ?? null;
        $leaderboard = $this->leaderboard($now);
        $buildingTime = $this->dashboard->simTime() ?? $now->format('Y-m-d H:i:s');

        return [
            'generated_at' => $now->format('Y-m-d H:i:s'),
            'active_load_kw' => round(DashboardService::activeLoadWatts($devices) / 1000, 2),
            'devices_on' => count(array_filter($devices, static fn (array $d): bool => $d['state'] === 'ON')),
            'devices_total' => count($devices),
            'zones_occupied' => count(array_filter($zones, static fn (array $z): bool => (int) $z['occupied'] === 1)),
            'zones_total' => count($zones),
            'zones_counted' => $this->dashboard->countedZones(),
            'carbon_intensity_g_per_kwh' => DashboardService::carbonIntensity($carbon['payload'] ?? null),
            'saved_kwh' => $saved['saved_kwh'] ?? null,
            'saved_co2_kg' => $saved === null ? null : round($saved['co2_saved_kg'], 2),
            'saved_bdt' => $saved['bdt_saved'] ?? null,
            'saved_price_note' => $run === null ? null : ($run['price_note'] ?? SavingsCalculator::OLD_PRICE),
            'held_back_kwh' => $saved['held_back']['kwh'] ?? null,
            'leaderboard' => $leaderboard,
            // live: the building's clock is the real clock; simulation: a replayed pilot day
            'mode' => AppMode::isLive() ? AppMode::LIVE : AppMode::SIMULATION,
            'building_time' => $buildingTime,
            'load_now' => self::loadGroups($devices),
            'load_today' => $this->dashboard->loadByQuarterHour(substr($buildingTime, 0, 10) . ' 00:00:00', $buildingTime),
            'saved_at' => $run['created_at'] ?? null,
            'indoor_pm2_5' => $this->indoorPm25($buildingTime),
            'air' => self::air($cache['AIR'] ?? null, $now),
            'weather' => self::weatherBlock($cache['WEATHER'] ?? null, $now),
            'carbon' => self::carbonBlock($carbon, $now),
        ];
    }

    /**
     * The load now by group, biggest first; empty groups are left out. The same rule as the active
     * load: the watts now of every device that is ON.
     *
     * @param list<array<string, mixed>> $devices
     * @return list<array{key: string, label: string, kw: float}>
     */
    public static function loadGroups(array $devices): array
    {
        $watts = array_fill_keys(array_keys(self::LOAD_GROUPS), 0);
        foreach ($devices as $device) {
            if ($device['state'] !== 'ON') {
                continue;
            }
            $group = (int) $device['safety_critical'] === 1 ? 'always_on' : match ($device['category'] ?? '') {
                'EV_CHARGER' => 'ev',
                'HVAC', 'FAN' => 'cooling',
                'LIGHTING' => 'lighting',
                'IT_LOAD' => 'it',
                default => 'other',
            };
            $watts[$group] += (int) ($device['now_watts'] ?? $device['rated_watt']);
        }
        arsort($watts);
        $out = [];
        foreach ($watts as $key => $w) {
            if ($w > 0) {
                $out[] = ['key' => $key, 'label' => self::LOAD_GROUPS[$key], 'kw' => round($w / 1000, 2)];
            }
        }
        return $out;
    }

    /** @return array{key: string, label: string} the US EPA category of a US AQI value */
    public static function aqiCategory(int $aqi): array
    {
        foreach (self::AQI_BANDS as $upTo => [$key, $label]) {
            if ($aqi <= $upTo) {
                return ['key' => $key, 'label' => $label];
            }
        }
        return ['key' => 'hazardous', 'label' => 'Hazardous']; // not reached: the last band has no upper bound
    }

    /**
     * LIVE, STALE or NO_DATA, as on the dashboard; and whether the cached value is recent enough to show.
     *
     * @param array{payload: mixed, fetched_at: string, ok: int}|null $row
     * @return array{status: string, fetched_at: string|null, show: bool}
     */
    private static function freshness(?array $row, DateTimeImmutable $now, bool $hasValue): array
    {
        if ($row === null || !$hasValue) {
            return ['status' => 'NO_DATA', 'fetched_at' => null, 'show' => false];
        }
        $age = $now->getTimestamp() - (new DateTimeImmutable($row['fetched_at']))->getTimestamp();
        return [
            'status' => DashboardService::sourceStatus($row, $now),
            'fetched_at' => $row['fetched_at'],
            'show' => $age <= self::SHOW_FOR_MINUTES * 60,
        ];
    }

    /**
     * Outdoor air (Open-Meteo Air Quality, CAMS model) at the site.
     *
     * @param array{payload: mixed, fetched_at: string, ok: int}|null $row
     * @return array{status: string, fetched_at: string|null, observed_at: string|null, us_aqi: int|null,
     *               pm2_5: float|null, pm10: float|null, category: array{key: string, label: string}|null,
     *               hourly: list<array{hour: string, us_aqi: int, category: string}>}
     */
    public static function air(?array $row, DateTimeImmutable $now): array
    {
        $p = is_array($row['payload'] ?? null) ? $row['payload'] : [];
        $num = static fn (string $k): ?float => is_int($p[$k] ?? null) || is_float($p[$k] ?? null) ? (float) $p[$k] : null;
        $aqi = $num('us_aqi');
        $f = self::freshness($row, $now, $aqi !== null || $num('pm2_5') !== null);
        $aqi = $f['show'] && $aqi !== null ? (int) $aqi : null;
        return [
            'status' => $f['status'],
            'fetched_at' => $f['fetched_at'],
            'observed_at' => $f['show'] && is_string($p['time'] ?? null) ? $p['time'] : null,
            'us_aqi' => $aqi,
            'pm2_5' => $f['show'] ? $num('pm2_5') : null,
            'pm10' => $f['show'] ? $num('pm10') : null,
            'category' => $aqi === null ? null : self::aqiCategory($aqi),
            'hourly' => $f['show'] ? self::hourlyAir($p['hourly'] ?? null) : [],
        ];
    }

    /** @return list<array{hour: string, us_aqi: int, category: string}> today's hourly AQI with each hour's category key */
    private static function hourlyAir(mixed $hourly): array
    {
        $out = [];
        foreach (is_array($hourly) ? $hourly : [] as $h) {
            if (is_array($h) && is_string($h['hour'] ?? null) && is_int($h['us_aqi'] ?? null)) {
                $out[] = ['hour' => $h['hour'], 'us_aqi' => $h['us_aqi'], 'category' => self::aqiCategory($h['us_aqi'])['key']];
            }
        }
        return $out;
    }

    /**
     * Sun and temperature now, and today's hourly solar forecast (Open-Meteo).
     *
     * @param array{payload: mixed, fetched_at: string, ok: int}|null $row
     * @return array{status: string, fetched_at: string|null, temperature_c: float|null, cloud_cover_pct: float|null,
     *               solar_w_m2: float|null, forecast: list<array{hour: string, solar_w_m2: float}>}
     */
    public static function weatherBlock(?array $row, DateTimeImmutable $now): array
    {
        $w = DashboardService::weather($row['payload'] ?? null);
        $f = self::freshness($row, $now, $w['temperature_c'] !== null);
        $forecast = [];
        $raw = is_array($row['payload'] ?? null) && is_array($row['payload']['forecast'] ?? null) ? $row['payload']['forecast'] : [];
        foreach ($raw as $h) {
            if (is_array($h) && is_string($h['hour'] ?? null) && (is_int($h['solar_w_m2'] ?? null) || is_float($h['solar_w_m2'] ?? null))) {
                $forecast[] = ['hour' => $h['hour'], 'solar_w_m2' => (float) $h['solar_w_m2']];
            }
        }
        return [
            'status' => $f['status'],
            'fetched_at' => $f['fetched_at'],
            'temperature_c' => $f['show'] ? $w['temperature_c'] : null,
            'cloud_cover_pct' => $f['show'] ? $w['cloud_cover_pct'] : null,
            'solar_w_m2' => $f['show'] ? $w['solar_w_m2'] : null,
            'forecast' => $f['show'] ? $forecast : [],
        ];
    }

    /**
     * Grid carbon (Electricity Maps). g_per_kwh is null when the value is too old to show (for example the
     * offline sample, which is marked as not live), so the board never passes a sample off as a reading.
     *
     * @param array{payload: mixed, fetched_at: string, ok: int}|null $row
     * @return array{status: string, fetched_at: string|null, g_per_kwh: int|null, estimated: bool|null}
     */
    public static function carbonBlock(?array $row, DateTimeImmutable $now): array
    {
        $value = DashboardService::carbonIntensity($row['payload'] ?? null);
        // The offline sample (scenarios/fallback-external.json) names no zone and was never fetched: not a reading.
        $sample = ($row['ok'] ?? 1) === 0 && !is_string($row['payload']['zone'] ?? null);
        $f = self::freshness($row, $now, $value !== null && !$sample);
        $est = is_array($row['payload'] ?? null) ? ($row['payload']['isEstimated'] ?? null) : null;
        return [
            'status' => $f['status'],
            'fetched_at' => $f['fetched_at'],
            'g_per_kwh' => $f['show'] ? $value : null,
            'estimated' => $f['show'] && is_bool($est) ? $est : null,
        ];
    }

    /** Average indoor PM2.5 over the rooms with a fresh reading (no room is named), or null. */
    private function indoorPm25(string $buildingTime): ?float
    {
        if ($this->climate === null) {
            return null;
        }
        $values = array_values(array_filter(array_column($this->climate->latest($buildingTime), 'pm25'), static fn ($v): bool => $v !== null));
        return $values === [] ? null : round(array_sum($values) / count($values), 1);
    }

    /**
     * Today's greenest rooms (SCRUM-86). "Today" is the simulated day, as in DashboardService,
     * and the day only runs up to the simulated clock, so nothing after "now" counts.
     *
     * @return list<array{rank: int, zone: string, kwh_per_occupied_hour: float}>
     */
    private function leaderboard(DateTimeImmutable $now): array
    {
        $day = $this->dashboard->simDay() ?? $now->format('Y-m-d');
        $until = $this->dashboard->simTime() ?? $now->format('Y-m-d H:i:s');
        $from = "$day 00:00:00";
        $dayEnd = (new DateTimeImmutable($from))->modify('+1 day')->format('Y-m-d H:i:s');
        $to = min($dayEnd, $until);

        $kwh = [];
        foreach ($this->dashboard->kwhByZone($from, $to) as $row) {
            $kwh[$row['zone']] = $row['kwh'];
        }
        $rows = [];
        foreach ($this->dashboard->occupiedMinutesByZone($from, $to) as $row) {
            $rows[] = [
                'zone' => $row['zone'],
                'kwh' => $kwh[$row['zone']] ?? 0.0,
                'occupied_minutes' => $row['minutes'],
            ];
        }
        return self::rankGreenest($rows);
    }

    /**
     * Pure ranking for the leaderboard (SCRUM-86). Score = kWh / occupied hours, rounded to 2 decimals.
     * Zones with fewer than LEADERBOARD_MIN_OCCUPIED_MINUTES occupied minutes are left out.
     * Lowest score ranks first, ties by zone name. Only the top LEADERBOARD_SIZE are returned.
     *
     * @param list<array{zone: string, kwh: float, occupied_minutes: int}> $zones
     * @return list<array{rank: int, zone: string, kwh_per_occupied_hour: float}>
     */
    public static function rankGreenest(array $zones): array
    {
        $scored = [];
        foreach ($zones as $zone) {
            if ($zone['occupied_minutes'] < self::LEADERBOARD_MIN_OCCUPIED_MINUTES) {
                continue;
            }
            $scored[] = [
                'zone' => $zone['zone'],
                'score' => round($zone['kwh'] / ($zone['occupied_minutes'] / 60), 2),
            ];
        }
        usort($scored, static fn (array $a, array $b): int => $a['score'] <=> $b['score'] ?: strcmp($a['zone'], $b['zone']));

        $board = [];
        foreach (array_slice($scored, 0, self::LEADERBOARD_SIZE) as $i => $row) {
            $board[] = ['rank' => $i + 1, 'zone' => $row['zone'], 'kwh_per_occupied_hour' => $row['score']];
        }
        return $board;
    }
}
