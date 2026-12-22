<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Services\EcoBoardService;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

/** The Eco Board's outside figures (air, sun, grid carbon) and where the load goes. No database, no network. */
final class EcoBoardOutsideTest extends TestCase
{
    private const NOW = '2026-12-22 15:00:00';

    /** @return array{payload: mixed, fetched_at: string, ok: int} */
    private static function row(mixed $payload, string $fetchedAt, int $ok = 1): array
    {
        return ['payload' => $payload, 'fetched_at' => $fetchedAt, 'ok' => $ok];
    }

    private static function now(): DateTimeImmutable
    {
        return new DateTimeImmutable(self::NOW);
    }

    public function testAqiCategoriesFollowTheUsEpaBands(): void
    {
        $cases = [0 => 'good', 50 => 'good', 51 => 'moderate', 100 => 'moderate', 101 => 'sensitive', 150 => 'sensitive',
            151 => 'unhealthy', 200 => 'unhealthy', 201 => 'very-unhealthy', 300 => 'very-unhealthy', 301 => 'hazardous', 999 => 'hazardous'];
        foreach ($cases as $aqi => $key) {
            self::assertSame($key, EcoBoardService::aqiCategory($aqi)['key'], (string) $aqi);
        }
        self::assertSame('Unhealthy for sensitive groups', EcoBoardService::aqiCategory(120)['label']);
    }

    public function testFreshAirIsLiveWithItsCategory(): void
    {
        $air = EcoBoardService::air(self::row(['time' => '2026-12-22T15:00', 'us_aqi' => 168, 'pm2_5' => 88.6, 'pm10' => 120.0,
            'hourly' => [['hour' => '06:00', 'us_aqi' => 45], ['hour' => 'x'], ['hour' => '07:00', 'us_aqi' => 101]]], '2026-12-22 14:57:00'), self::now());
        self::assertSame([
            'status' => 'LIVE', 'fetched_at' => '2026-12-22 14:57:00', 'observed_at' => '2026-12-22T15:00',
            'us_aqi' => 168, 'pm2_5' => 88.6, 'pm10' => 120.0, 'category' => ['key' => 'unhealthy', 'label' => 'Unhealthy'],
            'hourly' => [['hour' => '06:00', 'us_aqi' => 45, 'category' => 'good'], ['hour' => '07:00', 'us_aqi' => 101, 'category' => 'sensitive']],
        ], $air);
    }

    public function testAnAirValueAFewHoursOldIsStaleButShown(): void
    {
        $air = EcoBoardService::air(self::row(['us_aqi' => 90, 'pm2_5' => 30.0], '2026-12-22 13:00:00', 0), self::now());
        self::assertSame('STALE', $air['status']);
        self::assertSame(90, $air['us_aqi']);
    }

    public function testOldOrEmptyAirIsNotShown(): void
    {
        $old = EcoBoardService::air(self::row(['us_aqi' => 90], '2026-12-22 11:59:00', 0), self::now());
        self::assertSame('STALE', $old['status']);
        self::assertNull($old['us_aqi']);
        self::assertNull($old['category']);

        foreach ([null, self::row([], self::NOW, 0)] as $row) {
            $none = EcoBoardService::air($row, self::now());
            self::assertSame('NO_DATA', $none['status']);
            self::assertNull($none['fetched_at']);
            self::assertNull($none['us_aqi']);
        }
    }

    public function testTheOfflineCarbonSampleIsNeverShownAsAReading(): void
    {
        // scenarios/fallback-external.json is stored with its own old recorded_at and ok = 0
        $sample = EcoBoardService::carbonBlock(self::row(['carbonIntensity' => 550, 'isEstimated' => true], '2026-12-17 12:00:00', 0), self::now());
        self::assertSame(['status' => 'STALE', 'fetched_at' => '2026-12-17 12:00:00', 'g_per_kwh' => null, 'estimated' => null], $sample);

        $live = EcoBoardService::carbonBlock(self::row(['carbonIntensity' => 612, 'isEstimated' => false], '2026-12-22 14:58:00'), self::now());
        self::assertSame(['status' => 'LIVE', 'fetched_at' => '2026-12-22 14:58:00', 'g_per_kwh' => 612, 'estimated' => false], $live);
    }

    public function testWeatherKeepsTheForecastOnlyWhileFresh(): void
    {
        $payload = ['current' => ['temperature_2m' => 26.5, 'cloud_cover' => 10, 'shortwave_radiation' => 420],
            'forecast' => [['hour' => '11:00', 'solar_w_m2' => 600], ['hour' => 'x'], 'bad', ['hour' => '12:00', 'solar_w_m2' => 650.5]]];
        $fresh = EcoBoardService::weatherBlock(self::row($payload, '2026-12-22 14:56:00'), self::now());
        self::assertSame('LIVE', $fresh['status']);
        self::assertSame(26.5, $fresh['temperature_c']);
        self::assertSame(420.0, $fresh['solar_w_m2']);
        self::assertSame([['hour' => '11:00', 'solar_w_m2' => 600.0], ['hour' => '12:00', 'solar_w_m2' => 650.5]], $fresh['forecast']);

        $old = EcoBoardService::weatherBlock(self::row($payload, '2026-12-21 14:56:00', 0), self::now());
        self::assertSame(['status' => 'STALE', 'fetched_at' => '2026-12-21 14:56:00', 'temperature_c' => null,
            'cloud_cover_pct' => null, 'solar_w_m2' => null, 'forecast' => []], $old);
    }

    public function testLoadGroupsExplainWhatRunsWithNobodyIn(): void
    {
        $d = static fn (string $category, int $watts, string $state = 'ON', int $safety = 0): array
            => ['category' => $category, 'rated_watt' => $watts, 'state' => $state, 'safety_critical' => $safety];
        $groups = EcoBoardService::loadGroups([
            $d('EV_CHARGER', 7000), $d('HVAC', 1500), $d('FAN', 75), $d('LIGHTING', 240),
            $d('IT_LOAD', 1200, 'ON', 1), $d('IT_LOAD', 4500, 'OFF'), $d('EV_CHARGER', 7000, 'PAUSED'), $d('REFRIGERATION', 150),
        ]);
        self::assertSame([
            ['key' => 'ev', 'label' => 'EV charging', 'kw' => 7.0],
            ['key' => 'cooling', 'label' => 'Cooling and fans', 'kw' => 1.58],
            ['key' => 'always_on', 'label' => 'Always on (safety)', 'kw' => 1.2],
            ['key' => 'lighting', 'label' => 'Lighting', 'kw' => 0.24],
            ['key' => 'other', 'label' => 'Other appliances', 'kw' => 0.15],
        ], $groups);
        self::assertSame([], EcoBoardService::loadGroups([$d('HVAC', 1500, 'OFF')]));
    }
}
