<?php
declare(strict_types=1);

namespace App\Services;

use App\External\ExternalFetchException;
use App\External\JsonClient;
use App\Repositories\ExternalCacheRepository;
use DateTimeImmutable;
use ErrorException;

/**
 * Fetches weather (Open-Meteo, no key) and grid carbon (Electricity Maps, key in .env)
 * from the backend only, and caches each answer for 5 minutes (FR-09, NFR-05).
 *
 * XAMPP has no background jobs, so GET /api/dashboard.php calls refreshIfDue() and
 * bin/refresh-external.php can be run by hand or by Windows Task Scheduler.
 * A failed fetch keeps the last good value; the dashboard then shows it with its time.
 * With no value yet and no network, scenarios/fallback-external.json is stored instead.
 */
final class ExternalDataService
{
    public const WEATHER = 'WEATHER';
    public const CARBON = 'CARBON';

    /** A good answer is reused for this long. */
    public const CACHE_MINUTES = 5;
    /** After any try, good or not, wait this long before the next one. */
    public const RETRY_SECONDS = 60;
    private const TIMEOUT_SECONDS = 5;

    private const WEATHER_URL = 'https://api.open-meteo.com/v1/forecast';
    private const CARBON_URL = 'https://api.electricitymaps.com/v5/carbon-intensity/actuals/latest';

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
     * @return array<string, string> source => REFRESHED, FAILED, SKIPPED or BUSY
     */
    public function refreshIfDue(DateTimeImmutable $now): array
    {
        $states = $this->cache->states();
        $due = array_values(array_filter(
            [self::WEATHER, self::CARBON],
            static fn (string $source): bool => self::isDue($states[$source] ?? null, $now)
        ));
        $result = [self::WEATHER => 'SKIPPED', self::CARBON => 'SKIPPED'];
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
                $result[$source] = $this->refresh($source, $now, isset($states[$source]));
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

    private function refresh(string $source, DateTimeImmutable $now, bool $hasRow): string
    {
        try {
            $payload = $source === self::WEATHER ? $this->fetchWeather() : $this->fetchCarbon();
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
    private function fetchWeather(): array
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
        $data = $this->client->get($url, [], self::TIMEOUT_SECONDS);
        return self::normalizeWeather($data);
    }

    /** @return array{zone: string|null, carbonIntensity: int, datetime: string|null, isEstimated: bool|null} */
    private function fetchCarbon(): array
    {
        if ($this->carbonApiKey === '') {
            throw new ExternalFetchException('CARBON_API_KEY is empty in .env');
        }
        $url = self::CARBON_URL . '?' . http_build_query(['lat' => $this->latitude, 'lon' => $this->longitude]);
        $data = $this->client->get($url, ['auth-token' => $this->carbonApiKey], self::TIMEOUT_SECONDS);
        return self::normalizeCarbon($data);
    }

    /**
     * Keeps only what the dashboard reads, and checks it is there.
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
        if (!is_array($current) || !self::isNumber($current['temperature_2m'] ?? null)) {
            throw new ExternalFetchException('Weather answer has no current temperature');
        }
        $number = static fn (mixed $v): ?float => self::isNumber($v) ? (float) $v : null;
        return ['current' => [
            'time' => $current['time'] ?? null,
            'temperature_2m' => (float) $current['temperature_2m'],
            'cloud_cover' => $number($current['cloud_cover'] ?? null),
            'shortwave_radiation' => $number($current['shortwave_radiation'] ?? null),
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
            $value = array_values($values)[$i] ?? null;
            if (is_string($time) && preg_match('/T(\d{2}):00$/', $time, $m) === 1 && self::isNumber($value)) {
                $out[] = ['hour' => $m[1] . ':00', 'solar_w_m2' => (float) $value];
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
        $value = $point['value'] ?? $point['carbonIntensity'] ?? null;
        if (!self::isNumber($value) || $value < 0) {
            throw new ExternalFetchException('Carbon answer has no carbon intensity');
        }
        return [
            'zone' => is_string($data['zone'] ?? null) ? $data['zone'] : null,
            'carbonIntensity' => (int) round((float) $value),
            'datetime' => is_string($point['datetime'] ?? null) ? $point['datetime'] : null,
            'isEstimated' => is_bool($point['isEstimated'] ?? null) ? $point['isEstimated'] : null,
        ];
    }

    private function storeFallback(string $source, DateTimeImmutable $now): void
    {
        $json = is_file($this->fallbackFile) ? json_decode((string) file_get_contents($this->fallbackFile), true) : null;
        if (!is_array($json) || !is_array($json[$source] ?? null)) {
            return;
        }
        $recordedAt = is_string($json['recorded_at'] ?? null) ? $json['recorded_at'] : $now->format('Y-m-d H:i:s');
        $this->cache->saveFallback($source, $json[$source], $recordedAt, $now);
    }

    private static function isNumber(mixed $value): bool
    {
        return is_int($value) || is_float($value);
    }
}
