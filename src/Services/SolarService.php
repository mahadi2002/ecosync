<?php
declare(strict_types=1);

namespace App\Services;

use App\Repositories\ClockRepository;
use App\Simulation\PlaceClock;
use App\AppMode;
use App\Database;
use App\Devices\EnergyBasis;
use App\Exceptions\NotFoundException;
use App\Exceptions\UnauthorizedException;
use App\Exceptions\ValidationException;
use App\Models\User;
use App\Repositories\DashboardRepository;
use App\Repositories\SimulationRepository;
use App\Repositories\SiteRepository;
use App\Repositories\SolarRepository;
use App\Simulation\ScenarioLevels;
use App\Simulation\SimulationEngineFactory;
use App\Solar\SolarMath;
use DateTimeImmutable;
use PDO;

/**
 * Rooftop solar per site (SCRUM-124): its size (kW) and optional battery (kWh), what it gives now,
 * and the readings of a real inverter.
 *
 * Now: an inverter reading from the last EnergyBasis::WINDOW_MINUTES is "measured". Otherwise the
 * power is estimated from the size and the radiation the dashboard shows (the running scenario's
 * value, else the weather API's), with SolarMath::PERFORMANCE_RATIO.
 *
 * Radiation history: each time the dashboard asks (and on every live tick), the radiation of the
 * simulated hours passed so far today is saved in solar_radiation_hours, so the reports can estimate
 * past days. A scenario that sets solar gives its whole curve up to the clock; otherwise in live mode
 * the weather API's hourly values up to now, and in the simulation only the current value for the
 * current hour. Weather that is stale, from a failed fetch or the fallback file, or not for today is
 * not saved (weatherIsFresh()).
 */
final class SolarService
{
    public const MAX_KW = 5000.0;
    public const MAX_BATTERY_KWH = 5000.0;
    /** Inverter watts above this break migration 018's CHECK (watts <= 10000000), so it caps the limit. */
    public const MAX_READING_WATTS = 10_000_000.0;
    /** Cached weather older than this is not saved as the radiation of the current hours. */
    public const WEATHER_MAX_AGE_MINUTES = 60;

    public function __construct(
        private readonly SolarRepository $solar,
        private readonly SiteRepository $sites,
        private readonly SimulationRepository $simulation,
        private readonly DashboardRepository $dashboard,
        private readonly ?ScenarioLevels $levels = null,
        private readonly ?bool $live = null,
    ) {
    }

    /** @param PlaceClock|null $clock whose time and sunlight (CR-007); null: UIU's */
    public static function create(?PDO $pdo = null, ?PlaceClock $clock = null): self
    {
        $pdo ??= Database::connection();
        return new self(
            new SolarRepository($pdo),
            new SiteRepository($pdo),
            new SimulationRepository($pdo, $clock),
            new DashboardRepository($pdo),
            SimulationEngineFactory::levels($pdo, $clock),
            $clock?->isReal() ?? false ? true : null,
        );
    }

    /**
     * A size in kW (or kWh) from the input: null, "" and 0 mean none.
     *
     * @throws ValidationException 400 for anything but a number from 0 to $max
     */
    public static function amount(mixed $raw, string $label, float $max): ?float
    {
        if ($raw === null || $raw === '') {
            return null;
        }
        $value = is_int($raw) || is_float($raw) ? (float) $raw
            : (is_string($raw) && is_numeric(trim($raw)) ? (float) trim($raw) : null);
        if ($value === null || !is_finite($value) || $value < 0 || $value > $max) {
            throw new ValidationException("$label must be a number from 0 to " . (int) $max . '.');
        }
        $value = round($value, 2);
        return $value > 0 ? $value : null;
    }

    /**
     * PATCH api/sites.php?id=N: changes the solar size and/or the battery. A key left out keeps its value.
     *
     * @param array<string, mixed> $input {solar_kw?, battery_kwh?}
     * @return array{site_id: int, solar_kw: ?float, battery_kwh: ?float}
     */
    public function updateSettings(int $siteId, array $input, User $actor): array
    {
        $site = $this->sites->findSite($siteId);
        if ($site === null || !SiteService::canManage($actor, $site['created_by'])) {
            throw new NotFoundException('Site not found.'); // somebody else's looks the same as none
        }
        if (!array_key_exists('solar_kw', $input) && !array_key_exists('battery_kwh', $input)) {
            throw new ValidationException('Send solar_kw, battery_kwh or both.');
        }
        $current = array_column($this->solar->sites(), null, 'id')[$siteId];
        $kw = array_key_exists('solar_kw', $input) ? self::amount($input['solar_kw'], 'Rooftop solar (kW)', self::MAX_KW) : $current['solar_kw'];
        $battery = array_key_exists('battery_kwh', $input) ? self::amount($input['battery_kwh'], 'Battery (kWh)', self::MAX_BATTERY_KWH) : $current['battery_kwh'];
        $this->solar->setSolar($siteId, $kw, $battery);
        return ['site_id' => $siteId, 'solar_kw' => $kw, 'battery_kwh' => $battery];
    }

    /**
     * GET api/solar.php: the radiation now and every site with its settings and, where it has a
     * solar size or inverter readings, what the panels give now.
     *
     * @return array{radiation_w_m2: ?float, radiation_source: ?string, performance_ratio: float, sites: list<array<string, mixed>>}
     */
    public function now(User $viewer, DateTimeImmutable $now): array
    {
        [$radiation, $source] = $this->radiationNow();
        $since = $now->modify('-' . EnergyBasis::WINDOW_MINUTES . ' minutes')->format('Y-m-d H:i:s');
        $loads = $this->solar->loadNow($since);
        $sites = [];
        $scope = $this->sites->scopeFor($viewer); // CR-002: only the viewer's Spaces
        foreach ($this->solar->sites() as $site) {
            if (!$scope->includes($site['id'])) {
                continue;
            }
            $sites[] = [
                'site_id' => $site['id'],
                'name' => $site['name'],
                'can_manage' => SiteService::canManage($viewer, $site['created_by']),
                'solar_kw' => $site['solar_kw'],
                'battery_kwh' => $site['battery_kwh'],
                'last_reading_at' => $site['last_reading_at'],
                'now' => self::siteNow($site, $loads[$site['id']] ?? ['watts' => 0, 'all_measured' => true], $radiation, $now),
            ];
        }
        return ['radiation_w_m2' => $radiation, 'radiation_source' => $source, 'performance_ratio' => SolarMath::PERFORMANCE_RATIO, 'sites' => $sites];
    }

    /**
     * What one site's panels give now. Null for a site with no solar size and no inverter readings.
     * Load is the rated watts of its devices that are ON (the dashboard's Active load). Used from
     * solar and taken from the grid are "measured" only when the solar is measured and every device
     * that is on has a sensor reporting; otherwise "estimated".
     *
     * @param array{solar_kw: ?float, last_reading_at: ?string, last_reading_watts: ?float} $site
     * @param array{watts: int, all_measured: bool} $load
     * @return array<string, mixed>|null
     */
    public static function siteNow(array $site, array $load, ?float $radiation, DateTimeImmutable $now): ?array
    {
        if ($site['solar_kw'] === null && $site['last_reading_at'] === null) {
            return null;
        }
        $measured = EnergyBasis::now($site['last_reading_at'], $now) === EnergyBasis::MEASURED;
        $solarKw = $measured
            ? (float) $site['last_reading_watts'] / 1000
            : ($site['solar_kw'] === null ? null : SolarMath::estimateKw($site['solar_kw'], $radiation));
        $loadKw = $load['watts'] / 1000;
        $basis = $measured ? EnergyBasis::MEASURED : EnergyBasis::ESTIMATED;
        $flowBasis = $measured && $load['all_measured'] ? EnergyBasis::MEASURED : EnergyBasis::ESTIMATED;
        return [
            'solar_kw' => $solarKw === null ? null : round($solarKw, 3),
            'solar_basis' => $basis,
            'load_kw' => round($loadKw, 3),
            'used_from_solar_kw' => $solarKw === null ? null : round(min($solarKw, $loadKw), 3),
            'grid_kw' => round(max(0.0, $loadKw - ($solarKw ?? 0.0)), 3),
            'flow_basis' => $flowBasis,
        ];
    }

    /**
     * The radiation the dashboard shows: the running scenario's value, else the weather API's.
     *
     * @return array{0: ?float, 1: ?string} W/m2 and "scenario" or "api"
     */
    public function radiationNow(): array
    {
        $scenario = $this->levels?->now()['solar'] ?? null;
        if ($scenario !== null) {
            return [(float) $scenario, 'scenario'];
        }
        $api = DashboardService::weather($this->dashboard->externalCache()['WEATHER']['payload'] ?? null)['solar_w_m2'];
        return [$api, $api === null ? null : 'api'];
    }

    /**
     * recordRadiation() for the places on the real clock (CR-007). There is one sunlight value for each hour of a
     * date, so on the very date of UIU's simulated day the scenario's stay.
     */
    public static function recordRealRadiation(PDO $pdo, DateTimeImmutable $now): void
    {
        $building = (new ClockRepository($pdo))->time(PlaceClock::uiu());
        if (AppMode::isLive() || substr((string) $building, 0, 10) === $now->format('Y-m-d')) {
            return;
        }
        self::create($pdo, PlaceClock::real())->recordRadiation($now);
    }

    /** Saves the radiation of the simulated hours passed so far today (see the class comment). */
    public function recordRadiation(DateTimeImmutable $now): void
    {
        $simTime = $this->simulation->scenarioAndTime()['sim_time'] ?? $now->format('Y-m-d H:i:s');
        if (preg_match('/^(\d{4}-\d\d-\d\d) (\d\d):(\d\d)/', $simTime, $m) !== 1) {
            return;
        }
        [, $day, $hour, $minute] = $m;
        $current = (int) $hour;
        $lastHour = "$day $hour:00:00";
        $hours = [];
        $curve = $this->levels?->solarForecast();
        if ($curve !== null) {
            foreach ($curve['forecast'] as $h => $f) {
                if ($h <= $current) {
                    $hours[sprintf('%s %02d:00:00', $day, $h)] = ['w_m2' => (float) $f['solar_w_m2'], 'minutes' => $h < $current ? 60 : (int) $minute + 1];
                }
            }
            $this->solar->saveRadiation($day, $lastHour, $hours, 'SCENARIO');
            return;
        }
        // Stale or fallback weather saves no hours, but the call still clears the hours a reset undid.
        $weather = $this->dashboard->externalCache()['WEATHER'] ?? null;
        $payload = self::weatherIsFresh($weather, $now) ? $weather['payload'] : null;
        if ($this->live ?? AppMode::isLive()) {
            $forecast = is_array($payload) && is_array($payload['forecast'] ?? null) ? $payload['forecast'] : [];
            foreach ($forecast as $f) {
                $h = is_array($f) && is_string($f['hour'] ?? null) ? (int) substr($f['hour'], 0, 2) : 99;
                if ($h < $current && (is_int($f['solar_w_m2'] ?? null) || is_float($f['solar_w_m2'] ?? null))) {
                    $hours[sprintf('%s %02d:00:00', $day, $h)] = ['w_m2' => (float) $f['solar_w_m2'], 'minutes' => 60];
                }
            }
        }
        $value = DashboardService::weather($payload)['solar_w_m2'];
        if ($value !== null) {
            $hours[$lastHour] = ['w_m2' => $value, 'minutes' => (int) $minute + 1];
        }
        $this->solar->saveRadiation($day, $lastHour, $hours, 'API');
    }

    /**
     * Whether the cached weather may be saved as today's sunlight: the last fetch worked (ok = 1, not a
     * failed refresh or the fallback file), it is at most WEATHER_MAX_AGE_MINUTES old, and it is for
     * today's date (fetched today, and Open-Meteo's own "current.time" is today where it has one).
     * Otherwise an old or fallback answer would be written down as the radiation of the current hours.
     *
     * @param array{payload: mixed, fetched_at: string, ok: int}|null $row the external_cache WEATHER row
     */
    public static function weatherIsFresh(?array $row, DateTimeImmutable $now): bool
    {
        if ($row === null || (int) $row['ok'] !== 1 || !is_array($row['payload'])) {
            return false;
        }
        $fetched = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', (string) $row['fetched_at'], $now->getTimezone());
        if ($fetched === false) {
            return false;
        }
        $age = $now->getTimestamp() - $fetched->getTimestamp();
        $today = $now->format('Y-m-d');
        if ($age > self::WEATHER_MAX_AGE_MINUTES * 60 || $fetched->format('Y-m-d') !== $today) {
            return false;
        }
        $time = $row['payload']['current']['time'] ?? null;
        return !is_string($time) || preg_match('/^\d{4}-\d\d-\d\d/', $time) !== 1 || substr($time, 0, 10) === $today;
    }

    /**
     * POST api/solar-readings.php: one reading from a site's inverter, {"site", "watts", "at"?}. The
     * inverter uses a sensor key of any device or room in that site (SensorService checks the key,
     * the rate limit and "at"). watts: from 0 to 3 x the solar size (5 MW without a size), never above
     * MAX_READING_WATTS (10 MW, the database's limit). "at" is on the real clock, like api/readings.php,
     * so the readings line up with the reports' hours only in live mode (see docs/real-devices.md).
     *
     * @param array<string, mixed> $input
     * @return array{site: string, stored_at: string}
     */
    public function recordReading(SensorService $sensors, string $authorization, array $input, DateTimeImmutable $now): array
    {
        $key = $sensors->authenticate($authorization, $now);
        $site = $this->solar->siteOfSensor($key['device_id'], $key['zone_id']);
        if ($site === null || ($input['site'] ?? null) !== $site['name']) {
            throw new UnauthorizedException('This key is not for that site');
        }
        $watts = $input['watts'] ?? null;
        $max = min(
            self::MAX_READING_WATTS,
            $site['solar_kw'] === null ? self::MAX_KW * 1000 : $site['solar_kw'] * 1000 * SensorService::WATTS_FACTOR
        );
        if (!(is_int($watts) || is_float($watts)) || $watts < 0 || $watts > $max) {
            throw new ValidationException('watts must be a number from 0 to ' . round($max));
        }
        $at = $sensors->readTime($input['at'] ?? null, $now)->format('Y-m-d H:i:s');
        $this->solar->storeReading($site['id'], round((float) $watts, 1), $at);
        return ['site' => $site['name'], 'stored_at' => $at];
    }
}
