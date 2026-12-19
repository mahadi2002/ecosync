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

/** Weather and carbon fetching, caching and fallback (FR-09, NFR-05). No network, no database. */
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
        $cache->expects($this->exactly(2))->method('saveGood');
        $cache->expects($this->never())->method('markFailed');
        $cache->expects($this->once())->method('unlock');

        $client = new class () implements JsonClient {
            /** @var list<array{string, array<string, string>}> */
            public array $calls = [];
            public function get(string $url, array $headers = [], int $timeoutSeconds = 5): array
            {
                $this->calls[] = [$url, $headers];
                return str_contains($url, 'open-meteo')
                    ? ['current' => ['temperature_2m' => 24.0, 'cloud_cover' => 5, 'shortwave_radiation' => 400]]
                    : ['zone' => 'BD', 'data' => ['value' => 550]];
            }
        };

        $result = $this->service($cache, $client, 'secret-key')->refreshIfDue(new DateTimeImmutable(self::NOW));

        $this->assertSame(['WEATHER' => 'REFRESHED', 'CARBON' => 'REFRESHED'], $result);
        $this->assertSame(['auth-token' => 'secret-key'], $client->calls[1][1]);
        $this->assertStringStartsWith('https://', $client->calls[0][0]);
    }

    public function testFailureKeepsTheLastGoodValue(): void
    {
        $old = ['fetched_at' => '2026-12-17 14:00:00', 'ok' => 1, 'last_attempt_at' => '2026-12-17 14:00:00'];
        $cache = $this->createMock(ExternalCacheRepository::class);
        $cache->method('states')->willReturn(['WEATHER' => $old, 'CARBON' => $old]);
        $cache->method('tryLock')->willReturn(true);
        $cache->expects($this->never())->method('saveGood');
        $cache->expects($this->never())->method('saveFallback');
        $cache->expects($this->exactly(2))->method('markFailed');

        $result = $this->service($cache, $this->failingClient(), 'key')->refreshIfDue(new DateTimeImmutable(self::NOW));
        $this->assertSame(['WEATHER' => 'FAILED', 'CARBON' => 'FAILED'], $result);
    }

    public function testFirstRunWithoutNetworkStoresTheFallbackFile(): void
    {
        $cache = $this->createMock(ExternalCacheRepository::class);
        $cache->method('states')->willReturn([]);
        $cache->method('tryLock')->willReturn(true);
        $cache->expects($this->exactly(2))->method('saveFallback')
            ->with($this->anything(), $this->isType('array'), '2026-12-17 12:00:00', $this->anything());

        $this->service($cache, $this->failingClient(), 'key')->refreshIfDue(new DateTimeImmutable(self::NOW));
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

    public function testBusyLockMeansNoFetch(): void
    {
        $cache = $this->createMock(ExternalCacheRepository::class);
        $cache->method('states')->willReturn([]);
        $cache->method('tryLock')->willReturn(false);
        $cache->expects($this->never())->method('unlock');
        $result = $this->service($cache, $this->failingClient(), 'key')->refreshIfDue(new DateTimeImmutable(self::NOW));
        $this->assertSame(['WEATHER' => 'BUSY', 'CARBON' => 'BUSY'], $result);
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
