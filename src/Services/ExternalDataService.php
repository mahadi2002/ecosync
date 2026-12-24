<?php
declare(strict_types=1);

namespace App\Services;

use App\External\ExternalFetchException;
use App\External\JsonClient;
use App\Repositories\ExternalCacheRepository;
use DateTimeImmutable;
use ErrorException;
use PDOException;

/**
 * Fetches weather and outdoor air quality (Open-Meteo, no key) and grid carbon (Electricity Maps,
 * key in .env) from the backend only, and caches each answer for 5 minutes (FR-09, NFR-05).
 *
 * XAMPP has no background jobs, so GET /api/dashboard.php calls refreshIfDue() and
 * bin/refresh-external.php can be run by hand or by Windows Task Scheduler.
 * A failed fetch keeps the last good value; the dashboard then shows it with its time.
 * With no value yet and no network, scenarios/fallback-external.json is stored instead.
 * A value no real place can have (RANGES) is refused like a failed fetch, so it is never shown or used by a rule.
 * One caller at a time refreshes, the others get the last value at once; and that one caller waits at most its budget
 * for all sources together (A-8), the source that was tried longest ago first, so a dead one never keeps the others out.
 */
final class ExternalDataService
{
    public const WEATHER = 'WEATHER';
    public const CARBON = 'CARBON';
    /** Outdoor air at the site: US AQI, PM2.5 and PM10 from the Open-Meteo Air Quality API (CAMS model). */
    public const AIR = 'AIR';
    public const SOURCES = [self::WEATHER, self::CARBON, self::AIR];

    /** A good answer is reused for this long. */
    public const CACHE_MINUTES = 5;
    /** After any try, good or not, wait this long before the next one. */
    public const RETRY_SECONDS = 60;
    /** The longest wait for one source, and for all of them together: for a cron job or after the page has its answer... */
    private const TIMEOUT_SECONDS = 5;
    public const PATIENT_SECONDS = 15;
    /** ...and while a person waits for the page. */
    private const QUICK_TIMEOUT_SECONDS = 2;
    public const QUICK_SECONDS = 3;

    /** The lowest and highest value a real place can have: °C, %, W/m2 at the ground, US AQI, ug/m3, g CO2/kWh. */
    private const RANGES = [
        'temperature_2m' => [-60, 60],
        'cloud_cover' => [0, 100],
        'shortwave_radiation' => [0, 1500],
        'us_aqi' => [0, 1000],
        'pm2_5' => [0, 2000],
        'pm10' => [0, 5000],
        'carbon' => [0, 2000],
    ];

    private const WEATHER_URL = 'https://api.open-meteo.com/v1/forecast';
    private const CARBON_URL = 'https://api.electricitymaps.com/v5/carbon-intensity/actuals/latest';
    private const AIR_URL = 'https://air-quality-api.open-meteo.com/v1/air-quality';

    public function __construct(
        private readonly ExternalCacheRepository $cache,
        private readonly JsonClient $client,
        private readonly string $latitude,
        private readonly string $longitude,
        private readonly string $carbonApiKey,
        private readonly string $fallbackFile,
    ) {
    }

    /**
     * Refreshes each source whose cache is older than 5 minutes. Never throws on an API failure.
     *
     * @param int $budgetSeconds the longest this may take: QUICK_SECONDS while a person waits, or PATIENT_SECONDS
     * @return array<string, string> source => REFRESHED, FAILED, SKIPPED (not due, or no time left: the next call takes it) or BUSY
     */
    public function refreshIfDue(DateTimeImmutable $now, int $budgetSeconds = self::QUICK_SECONDS): array
    {
        $giveUpAt = microtime(true) + $budgetSeconds;
        $states = $this->cache->states();
        $due = array_values(array_filter(
            self::SOURCES,
            static fn (string $source): bool => self::isDue($states[$source] ?? null, $now)
        ));
        usort($due, static fn (string $a, string $b): int => ($states[$a]['last_attempt_at'] ?? '') <=> ($states[$b]['last_attempt_at'] ?? ''));
        $result = array_fill_keys(self::SOURCES, 'SKIPPED');
        if ($due === []) {
            return $result;
        }
        if (!$this->cache->tryLock()) {
            foreach ($due as $source) {
                $result[$source] = 'BUSY';
            }
            return $result;
        }
        try {
            foreach ($due as $source) {
                $left = (int) round($giveUpAt - microtime(true));
                if ($left < 1) {
                    break;
                }
                $timeout = min($left, $budgetSeconds > self::QUICK_SECONDS ? self::TIMEOUT_SECONDS : self::QUICK_TIMEOUT_SECONDS);
                try {
                    $result[$source] = $this->refresh($source, $now, isset($states[$source]), $timeout);
                } catch (PDOException $e) {
                    // e.g. a database not yet migrated for a new source (020 for AIR): the others still refresh
                    error_log(sprintf('EcoSync: %s cache write failed: %s', $source, $e->getMessage()));
                    $result[$source] = 'FAILED';
                }
            }
        } finally {
            $this->cache->unlock();
        }
        return $result;
    }

    /** @param array{fetched_at: string, ok: int, last_attempt_at: string|null}|null $state */
    public static function isDue(?array $state, DateTimeImmutable $now): bool
    {
        if ($state === null) {
            return true;
        }
        $nowTs = $now->getTimestamp();
        $lastTry = $state['last_attempt_at'] ?? null;
        if ($lastTry !== null && $nowTs - (new DateTimeImmutable($lastTry))->getTimestamp() < self::RETRY_SECONDS) {
            return false;
        }
        if ($state['ok'] !== 1) {
            return true;
        }
        return $nowTs - (new DateTimeImmutable($state['fetched_at']))->getTimestamp() >= self::CACHE_MINUTES * 60;
    }

    private function refresh(string $source, DateTimeImmutable $now, bool $hasRow, int $timeout): string
    {
        try {
            $payload = match ($source) {
                self::WEATHER => $this->fetchWeather($timeout),
                self::AIR => $this->fetchAir($timeout),
                default => $this->fetchCarbon($timeout),
            };
            $this->cache->saveGood($source, $payload, $now);
            return 'REFRESHED';
        } catch (ExternalFetchException | ErrorException $e) {
            error_log(sprintf('EcoSync: %s fetch failed: %s', $source, $e->getMessage()));
            if ($hasRow) {
                $this->cache->markFailed($source, $now);
            } else {
                $this->storeFallback($source, $now);
            }
            return 'FAILED';
        }
    }

    /** @return array<mixed> Open-Meteo answer with its "current" block and today's hourly solar (SCRUM-85) */
    private function fetchWeather(int $timeout): array
    {
        $url = self::WEATHER_URL . '?' . http_build_query([
            'latitude' => $this->latitude,
            'longitude' => $this->longitude,
            'current' => 'temperature_2m,cloud_cover,shortwave_radiation',
            // the same single call also returns today's hourly solar forecast (SCRUM-85)
            'hourly' => 'shortwave_radiation',
            'forecast_days' => 1,
            'timezone' => 'Asia/Dhaka',
        ]);
        $data = $this->client->get($url, [], $timeout);
        return self::normalizeWeather($data);
    }

    /** @return array{time: string|null, us_aqi: int|null, pm2_5: float|null, pm10: float|null, hourly: list<array{hour: string, us_aqi: int}>} */
    private function fetchAir(int $timeout): array
    {
        $url = self::AIR_URL . '?' . http_build_query([
            'latitude' => $this->latitude,
            'longitude' => $this->longitude,
            'current' => 'us_aqi,pm2_5,pm10',
            // the same call returns today's hourly AQI (model values: past hours and forecast)
            'hourly' => 'us_aqi',
            'forecast_days' => 1,
            'timezone' => 'Asia/Dhaka',
        ]);
        return self::normalizeAir($this->client->get($url, [], $timeout));
    }

    /** @return array{zone: string|null, carbonIntensity: int, datetime: string|null, isEstimated: bool|null} */
    private function fetchCarbon(int $timeout): array
    {
        if ($this->carbonApiKey === '') {
            throw new ExternalFetchException('CARBON_API_KEY is empty in .env');
        }
        $url = self::CARBON_URL . '?' . http_build_query(['lat' => $this->latitude, 'lon' => $this->longitude]);
        $data = $this->client->get($url, ['auth-token' => $this->carbonApiKey], $timeout);
        return self::normalizeCarbon($data);
    }

    /**
     * Keeps only what the dashboard reads, and checks it is there and possible.
     *
     * @param array<mixed> $data
     * The hourly block becomes forecast: [{hour: "11:00", solar_w_m2: 610}, ...] (SCRUM-85); an answer
     * without a usable hourly block gives an empty forecast, not an error.
     *
     * @return array{current: array{time: mixed, temperature_2m: float, cloud_cover: float|null, shortwave_radiation: float|null},
     *               forecast: list<array{hour: string, solar_w_m2: float}>}
     */
    public static function normalizeWeather(array $data): array
    {
        $current = $data['current'] ?? null;
        $temperature = is_array($current) ? self::possible('temperature_2m', $current['temperature_2m'] ?? null) : null;
        if ($temperature === null) {
            throw new ExternalFetchException('Weather answer has no possible current temperature');
        }
        $sun = $current['shortwave_radiation'] ?? null;
        if (self::isNumber($sun) && self::possible('shortwave_radiation', $sun) === null) {
            throw new ExternalFetchException('Weather answer has an impossible solar radiation'); // the solar figures and rules use it: keep the last one
        }
        return ['current' => [
            'time' => $current['time'] ?? null,
            'temperature_2m' => $temperature,
            'cloud_cover' => self::possible('cloud_cover', $current['cloud_cover'] ?? null),
            'shortwave_radiation' => self::possible('shortwave_radiation', $sun),
        ], 'forecast' => self::hourlySolar($data['hourly'] ?? null)];
    }

    /**
     * Open-Meteo's hourly block ({time: ["2026-12-19T00:00", ...], shortwave_radiation: [0, ...]}) as a
     * list of hours. Pairs with a bad time or value are skipped; at most 24 hours are kept.
     *
     * @return list<array{hour: string, solar_w_m2: float}>
     */
    private static function hourlySolar(mixed $hourly): array
    {
        $times = is_array($hourly) ? ($hourly['time'] ?? null) : null;
        $values = is_array($hourly) ? ($hourly['shortwave_radiation'] ?? null) : null;
        if (!is_array($times) || !is_array($values)) {
            return [];
        }
        $out = [];
        foreach (array_values($times) as $i => $time) {
            $value = self::possible('shortwave_radiation', array_values($values)[$i] ?? null);
            if (is_string($time) && preg_match('/T(\d{2}):00$/', $time, $m) === 1 && $value !== null) {
                $out[] = ['hour' => $m[1] . ':00', 'solar_w_m2' => $value];
            }
        }
        return array_slice($out, 0, 24);
    }

    /**
     * Electricity Maps v5 puts the value in data.value; v3/v4 used carbonIntensity at the top.
     * Both become the flat shape DashboardService reads.
     *
     * @param array<mixed> $data
     * @return array{zone: string|null, carbonIntensity: int, datetime: string|null, isEstimated: bool|null}
     */
    public static function normalizeCarbon(array $data): array
    {
        $point = is_array($data['data'] ?? null) ? $data['data'] : $data;
        $value = self::possible('carbon', $point['value'] ?? $point['carbonIntensity'] ?? null);
        if ($value === null) {
            throw new ExternalFetchException('Carbon answer has no possible carbon intensity');
        }
        return [
            'zone' => is_string($data['zone'] ?? null) ? $data['zone'] : null,
            'carbonIntensity' => (int) round($value),
            'datetime' => is_string($point['datetime'] ?? null) ? $point['datetime'] : null,
            'isEstimated' => is_bool($point['isEstimated'] ?? null) ? $point['isEstimated'] : null,
        ];
    }

    /**
     * Open-Meteo Air Quality's "current" block. The US AQI is an integer (its bands end at 500); PM in micrograms per m3.
     * An answer with neither an AQI nor a PM2.5 value is refused.
     *
     * Its hourly block becomes hourly: [{hour: "13:00", us_aqi: 158}, ...] (at most 24; bad pairs skipped).
     *
     * @param array<mixed> $data
     * @return array{time: string|null, us_aqi: int|null, pm2_5: float|null, pm10: float|null, hourly: list<array{hour: string, us_aqi: int}>}
     */
    public static function normalizeAir(array $data): array
    {
        $current = is_array($data['current'] ?? null) ? $data['current'] : [];
        $aqi = self::possible('us_aqi', $current['us_aqi'] ?? null);
        $pm25 = self::possible('pm2_5', $current['pm2_5'] ?? null);
        $pm10 = self::possible('pm10', $current['pm10'] ?? null);
        if ($aqi === null && $pm25 === null) {
            throw new ExternalFetchException('Air quality answer has no AQI or PM2.5');
        }
        return [
            'time' => is_string($current['time'] ?? null) ? $current['time'] : null,
            'us_aqi' => $aqi === null ? null : (int) round($aqi),
            'pm2_5' => $pm25 === null ? null : round($pm25, 1),
            'pm10' => $pm10 === null ? null : round($pm10, 1),
            'hourly' => self::hourlyAqi($data['hourly'] ?? null),
        ];
    }

    /** @return list<array{hour: string, us_aqi: int}> */
    private static function hourlyAqi(mixed $hourly): array
    {
        $times = is_array($hourly) ? ($hourly['time'] ?? null) : null;
        $values = is_array($hourly) ? ($hourly['us_aqi'] ?? null) : null;
        if (!is_array($times) || !is_array($values)) {
            return [];
        }
        $values = array_values($values);
        $out = [];
        foreach (array_values($times) as $i => $time) {
            $value = self::possible('us_aqi', $values[$i] ?? null);
            if (is_string($time) && preg_match('/T(\d{2}):00$/', $time, $m) === 1 && $value !== null) {
                $out[] = ['hour' => $m[1] . ':00', 'us_aqi' => (int) round($value)];
            }
        }
        return array_slice($out, 0, 24);
    }

    private function storeFallback(string $source, DateTimeImmutable $now): void
    {
        $json = is_file($this->fallbackFile) ? json_decode((string) file_get_contents($this->fallbackFile), true) : null;
        if (!is_array($json) || !is_array($json[$source] ?? null)) {
            // No recorded value for this source (outdoor air has none on purpose: a sample AQI would
            // read as a real one). An empty row marks the try, so it is retried once a minute, not on
            // every request, and readers show "not available".
            $this->cache->saveFallback($source, [], $now->format('Y-m-d H:i:s'), $now);
            return;
        }
        $recordedAt = is_string($json['recorded_at'] ?? null) ? $json['recorded_at'] : $now->format('Y-m-d H:i:s');
        $this->cache->saveFallback($source, $json[$source], $recordedAt, $now);
    }

    /** The number, or null when it is missing or outside its RANGES. */
    private static function possible(string $what, mixed $value): ?float
    {
        [$low, $high] = self::RANGES[$what];
        return self::isNumber($value) && $value >= $low && $value <= $high ? (float) $value : null;
    }

    private static function isNumber(mixed $value): bool
    {
        return is_int($value) || is_float($value);
    }
}
