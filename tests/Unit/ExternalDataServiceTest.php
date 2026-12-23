<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\External\ExternalFetchException;
use App\External\JsonClient;
use App\Repositories\ExternalCacheRepository;
use App\Services\DashboardService;
use App\Services\ExternalDataService;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

/** Weather, carbon and outdoor air fetching, caching and fallback (FR-09, NFR-05). No network, no database. */
final class ExternalDataServiceTest extends TestCase
{
    private const NOW = '2026-12-17 15:00:00';

    public function testElectricityMapsV5AnswerIsFlattened(): void
    {
        $out = ExternalDataService::normalizeCarbon([
            'zone' => 'BD',
            'unit' => 'gCO2eq/kWh',
            'data' => ['datetime' => '2026-12-17T09:00:00.000Z', 'value' => 612.4, 'isEstimated' => true],
        ]);
        $this->assertSame(['zone' => 'BD', 'carbonIntensity' => 612, 'datetime' => '2026-12-17T09:00:00.000Z', 'isEstimated' => true], $out);
    }

    public function testOlderCarbonIntensityShapeIsAccepted(): void
    {
        $out = ExternalDataService::normalizeCarbon(['zone' => 'BD', 'carbonIntensity' => 480, 'datetime' => 'x']);
        $this->assertSame(480, $out['carbonIntensity']);
    }

    public function testCarbonAnswerWithoutValueIsRefused(): void
    {
        $this->expectException(ExternalFetchException::class);
        ExternalDataService::normalizeCarbon(['zone' => 'BD', 'data' => ['value' => null]]);
    }

    public function testWeatherKeepsOnlyTheCurrentBlock(): void
    {
        $out = ExternalDataService::normalizeWeather([
            'latitude' => 23.8,
            'current' => ['time' => '2026-12-17T15:00', 'temperature_2m' => 25.1, 'cloud_cover' => 10, 'shortwave_radiation' => 310.0],
        ]);
        $this->assertSame(25.1, $out['current']['temperature_2m']);
        $this->assertSame(10.0, $out['current']['cloud_cover']);
        $this->assertSame(310.0, $out['current']['shortwave_radiation']);
        $this->assertArrayNotHasKey('latitude', $out);
    }

    public function testWeatherKeepsTodaysHourlySolarAsTheForecast(): void
    {
        $out = ExternalDataService::normalizeWeather([
            'current' => ['time' => '2026-12-17T15:00', 'temperature_2m' => 25.1],
            'hourly' => [
                'time' => ['2026-12-17T00:00', '2026-12-17T11:00', 'bad', '2026-12-17T12:00'],
                'shortwave_radiation' => [0, 610.5, 500, 'x'],
            ],
        ]);
        $this->assertSame([['hour' => '00:00', 'solar_w_m2' => 0.0], ['hour' => '11:00', 'solar_w_m2' => 610.5]], $out['forecast']);
    }

    public function testWeatherWithoutHourlyHasAnEmptyForecast(): void
    {
        foreach ([[], ['hourly' => 'x'], ['hourly' => ['time' => ['2026-12-17T11:00']]]] as $extra) {
            $out = ExternalDataService::normalizeWeather(['current' => ['temperature_2m' => 25.1]] + $extra);
            $this->assertSame([], $out['forecast']);
        }
    }

    public function testFreshCacheIsNotDue(): void
    {
        $now = new DateTimeImmutable(self::NOW);
        $this->assertFalse(ExternalDataService::isDue(['fetched_at' => '2026-12-17 14:57:00', 'ok' => 1, 'last_attempt_at' => '2026-12-17 14:57:00'], $now));
        $this->assertTrue(ExternalDataService::isDue(['fetched_at' => '2026-12-17 14:54:59', 'ok' => 1, 'last_attempt_at' => '2026-12-17 14:54:59'], $now));
        $this->assertTrue(ExternalDataService::isDue(null, $now));
    }

    public function testFailingSourceIsRetriedOncePerMinute(): void
    {
        $now = new DateTimeImmutable(self::NOW);
        $this->assertFalse(ExternalDataService::isDue(['fetched_at' => '2026-12-17 10:00:00', 'ok' => 0, 'last_attempt_at' => '2026-12-17 14:59:30'], $now));
        $this->assertTrue(ExternalDataService::isDue(['fetched_at' => '2026-12-17 10:00:00', 'ok' => 0, 'last_attempt_at' => '2026-12-17 14:58:59'], $now));
    }

    public function testGoodAnswersAreSaved(): void
    {
        $cache = $this->createMock(ExternalCacheRepository::class);
        $cache->method('states')->willReturn([]);
        $cache->method('tryLock')->willReturn(true);
        $cache->expects($this->exactly(3))->method('saveGood');
        $cache->expects($this->never())->method('markFailed');
        $cache->expects($this->once())->method('unlock');

        $client = new class () implements JsonClient {
            /** @var list<array{string, array<string, string>}> */
            public array $calls = [];
            public function get(string $url, array $headers = [], int $timeoutSeconds = 5): array
            {
                $this->calls[] = [$url, $headers];
                return match (true) {
                    str_contains($url, 'air-quality') => ['current' => ['us_aqi' => 152, 'pm2_5' => 58.4]],
                    str_contains($url, 'open-meteo') => ['current' => ['temperature_2m' => 24.0, 'cloud_cover' => 5, 'shortwave_radiation' => 400]],
                    default => ['zone' => 'BD', 'data' => ['value' => 550]],
                };
            }
        };

        $result = $this->service($cache, $client, 'secret-key')->refreshIfDue(new DateTimeImmutable(self::NOW));

        $this->assertSame(['WEATHER' => 'REFRESHED', 'CARBON' => 'REFRESHED', 'AIR' => 'REFRESHED'], $result);
        $this->assertSame(['auth-token' => 'secret-key'], $client->calls[1][1]);
        $this->assertSame([], $client->calls[2][1], 'Open-Meteo needs no key');
        foreach ($client->calls as [$url]) {
            $this->assertStringStartsWith('https://', $url);
        }
        $this->assertStringStartsWith('https://air-quality-api.open-meteo.com/v1/air-quality?', $client->calls[2][0]);
        $this->assertStringContainsString('current=us_aqi%2Cpm2_5%2Cpm10', $client->calls[2][0]);
        $this->assertStringContainsString('hourly=us_aqi', $client->calls[2][0]);
    }

    public function testFailureKeepsTheLastGoodValue(): void
    {
        $old = ['fetched_at' => '2026-12-17 14:00:00', 'ok' => 1, 'last_attempt_at' => '2026-12-17 14:00:00'];
        $cache = $this->createMock(ExternalCacheRepository::class);
        $cache->method('states')->willReturn(['WEATHER' => $old, 'CARBON' => $old, 'AIR' => $old]);
        $cache->method('tryLock')->willReturn(true);
        $cache->expects($this->never())->method('saveGood');
        $cache->expects($this->never())->method('saveFallback');
        $cache->expects($this->exactly(3))->method('markFailed');

        $result = $this->service($cache, $this->failingClient(), 'key')->refreshIfDue(new DateTimeImmutable(self::NOW));
        $this->assertSame(['WEATHER' => 'FAILED', 'CARBON' => 'FAILED', 'AIR' => 'FAILED'], $result);
    }

    public function testFirstRunWithoutNetworkStoresTheFallbackFile(): void
    {
        $cache = $this->createMock(ExternalCacheRepository::class);
        $cache->method('states')->willReturn([]);
        $cache->method('tryLock')->willReturn(true);
        $saved = [];
        $cache->expects($this->exactly(3))->method('saveFallback')
            ->willReturnCallback(function (string $source, array $payload, string $recordedAt) use (&$saved): void {
                $saved[$source] = [$payload, $recordedAt];
            });

        $this->service($cache, $this->failingClient(), 'key')->refreshIfDue(new DateTimeImmutable(self::NOW));

        $this->assertSame('2026-12-17 12:00:00', $saved['WEATHER'][1]);
        $this->assertSame('2026-12-17 12:00:00', $saved['CARBON'][1]);
        // No recorded air value exists on purpose: an empty row only marks the try, at the time of the try.
        $this->assertSame([[], self::NOW], $saved['AIR']);
    }

    public function testAirAnswerKeepsAqiAndParticles(): void
    {
        $out = ExternalDataService::normalizeAir([
            'latitude' => 23.8,
            'current' => ['time' => '2026-12-17T15:00', 'interval' => 3600, 'us_aqi' => 161.6, 'pm2_5' => 74.36, 'pm10' => 101.04],
        ]);
        $this->assertSame(['time' => '2026-12-17T15:00', 'us_aqi' => 162, 'pm2_5' => 74.4, 'pm10' => 101.0, 'hourly' => []], $out);
    }

    public function testAirKeepsTodaysHourlyAqi(): void
    {
        $out = ExternalDataService::normalizeAir([
            'current' => ['us_aqi' => 150],
            'hourly' => ['time' => ['2026-12-17T00:00', '2026-12-17T01:00', 'bad', '2026-12-17T03:00', '2026-12-17T04:00'], 'us_aqi' => [171.4, null, 160, -5, 140]],
        ]);
        $this->assertSame([['hour' => '00:00', 'us_aqi' => 171], ['hour' => '04:00', 'us_aqi' => 140]], $out['hourly']);
    }

    public function testAirAnswerWithOnlyPm25IsKept(): void
    {
        $out = ExternalDataService::normalizeAir(['current' => ['pm2_5' => 12, 'us_aqi' => null, 'pm10' => -1]]);
        $this->assertSame(['time' => null, 'us_aqi' => null, 'pm2_5' => 12.0, 'pm10' => null, 'hourly' => []], $out);
    }

    public function testAirAnswerWithoutValuesIsRefused(): void
    {
        foreach ([[], ['current' => 'x'], ['current' => ['us_aqi' => 'bad', 'pm2_5' => null]], ['current' => ['us_aqi' => -3]]] as $data) {
            try {
                ExternalDataService::normalizeAir($data);
                $this->fail('accepted ' . json_encode($data));
            } catch (ExternalFetchException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    /** A-9: a provider that answers nonsense is refused, so the last good value stays. */
    public function testImpossibleValuesAreRefused(): void
    {
        $weather = static fn (array $current): array => ExternalDataService::normalizeWeather(['current' => $current + ['temperature_2m' => 25]]);
        foreach ([
            static fn (): array => $weather(['temperature_2m' => 9999]),
            static fn (): array => $weather(['temperature_2m' => -90]),
            static fn (): array => $weather(['shortwave_radiation' => 99999]),
            static fn (): array => $weather(['shortwave_radiation' => -500]),
            static fn (): array => ExternalDataService::normalizeCarbon(['data' => ['value' => 999999]]),
            static fn (): array => ExternalDataService::normalizeCarbon(['data' => ['value' => 1e999]]),
            static fn (): array => ExternalDataService::normalizeAir(['current' => ['us_aqi' => 999999, 'pm2_5' => 50000]]),
        ] as $i => $answer) {
            try {
                $out = $answer();
                $this->fail("answer $i accepted: " . json_encode($out));
            } catch (ExternalFetchException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->assertNull($weather(['cloud_cover' => 400])['current']['cloud_cover'], 'a side value is only left out');
        $air = ExternalDataService::normalizeAir(['current' => ['us_aqi' => 999999, 'pm2_5' => 60, 'pm10' => 70000]]);
        $this->assertSame([null, 60.0, null], [$air['us_aqi'], $air['pm2_5'], $air['pm10']]);
        $hours = ['time' => ['2026-12-17T10:00', '2026-12-17T11:00'], 'shortwave_radiation' => [70000, 500], 'us_aqi' => [70000, 150]];
        $this->assertSame([['hour' => '11:00', 'solar_w_m2' => 500.0]], ExternalDataService::normalizeWeather(['current' => ['temperature_2m' => 25], 'hourly' => $hours])['forecast']);
        $this->assertSame([['hour' => '11:00', 'us_aqi' => 150]], ExternalDataService::normalizeAir(['current' => ['us_aqi' => 150], 'hourly' => $hours])['hourly']);
    }

    /** A-8: three providers that hang together hold one page load for 3 seconds at most, and the one left out is first next time. */
    public function testHangingProvidersShareOneShortBudget(): void
    {
        $tried = static fn (string $time): array => ['fetched_at' => '2026-12-17 14:00:00', 'ok' => 0, 'last_attempt_at' => "2026-12-17 $time"];
        $cache = $this->createMock(ExternalCacheRepository::class);
        $cache->method('states')->willReturn(['WEATHER' => $tried('14:58:00'), 'CARBON' => $tried('14:57:00'), 'AIR' => $tried('14:56:00')]);
        $cache->method('tryLock')->willReturn(true);
        $cache->expects($this->once())->method('unlock');
        $client = new class () implements JsonClient {
            public function get(string $url, array $headers = [], int $timeoutSeconds = 5): array
            {
                usleep($timeoutSeconds * 1_000_000);
                throw new ExternalFetchException('timed out');
            }
        };
        $start = microtime(true);

        $result = $this->service($cache, $client, 'key')->refreshIfDue(new DateTimeImmutable(self::NOW));

        $this->assertLessThan(3.6, microtime(true) - $start);
        $this->assertSame(['WEATHER' => 'SKIPPED', 'CARBON' => 'FAILED', 'AIR' => 'FAILED'], $result);
    }

    public function testMissingKeyMakesNoCarbonCall(): void
    {
        $cache = $this->createMock(ExternalCacheRepository::class);
        $cache->method('states')->willReturn([]);
        $cache->method('tryLock')->willReturn(true);
        $client = new class () implements JsonClient {
            public int $carbonCalls = 0;
            public function get(string $url, array $headers = [], int $timeoutSeconds = 5): array
            {
                if (str_contains($url, 'electricitymaps')) {
                    $this->carbonCalls++;
                }
                return ['current' => ['temperature_2m' => 24.0]];
            }
        };
        $result = $this->service($cache, $client, '')->refreshIfDue(new DateTimeImmutable(self::NOW));
        $this->assertSame(0, $client->carbonCalls);
        $this->assertSame('FAILED', $result['CARBON']);
    }

    public function testACacheWriteErrorFailsOnlyThatSource(): void
    {
        $cache = $this->createMock(ExternalCacheRepository::class);
        $cache->method('states')->willReturn([]);
        $cache->method('tryLock')->willReturn(true);
        $cache->method('saveGood')->willReturnCallback(static function (string $source): void {
            if ($source === 'AIR') {
                throw new \PDOException('CONSTRAINT chk_external_cache_source failed');
            }
        });
        $cache->expects($this->once())->method('unlock');
        $client = new class () implements JsonClient {
            public function get(string $url, array $headers = [], int $timeoutSeconds = 5): array
            {
                return match (true) {
                    str_contains($url, 'air-quality') => ['current' => ['us_aqi' => 80]],
                    str_contains($url, 'open-meteo') => ['current' => ['temperature_2m' => 24.0]],
                    default => ['data' => ['value' => 500]],
                };
            }
        };
        $result = $this->service($cache, $client, 'key')->refreshIfDue(new DateTimeImmutable(self::NOW));
        $this->assertSame(['WEATHER' => 'REFRESHED', 'CARBON' => 'REFRESHED', 'AIR' => 'FAILED'], $result);
    }

    public function testBusyLockMeansNoFetch(): void
    {
        $cache = $this->createMock(ExternalCacheRepository::class);
        $cache->method('states')->willReturn([]);
        $cache->method('tryLock')->willReturn(false);
        $cache->expects($this->never())->method('unlock');
        $result = $this->service($cache, $this->failingClient(), 'key')->refreshIfDue(new DateTimeImmutable(self::NOW));
        $this->assertSame(['WEATHER' => 'BUSY', 'CARBON' => 'BUSY', 'AIR' => 'BUSY'], $result);
    }

    public function testFallbackFileHasBothSources(): void
    {
        $json = json_decode((string) file_get_contents(dirname(__DIR__, 2) . '/scenarios/fallback-external.json'), true);
        $this->assertIsArray($json);
        ExternalDataService::normalizeWeather($json['WEATHER']);
        ExternalDataService::normalizeCarbon($json['CARBON']);
        // SCRUM-85: offline, the best-window card still has a forecast to use
        $this->assertCount(24, $json['WEATHER']['forecast']);
        $this->assertSame(['from' => '11:00', 'to' => '13:00', 'avg_w_m2' => 545, 'reason' => 'most sun'],
            DashboardService::bestWindow($json['WEATHER']['forecast'], '09:00'));
        $this->assertNotFalse(DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $json['recorded_at']));
    }

    private function service(ExternalCacheRepository $cache, JsonClient $client, string $key): ExternalDataService
    {
        return new ExternalDataService($cache, $client, '23.7978', '90.4497', $key, dirname(__DIR__, 2) . '/scenarios/fallback-external.json');
    }

    private function failingClient(): JsonClient
    {
        return new class () implements JsonClient {
            public function get(string $url, array $headers = [], int $timeoutSeconds = 5): array
            {
                throw new ExternalFetchException('offline');
            }
        };
    }
}
