<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Services\DashboardService;
use App\Services\SavingsCalculator;
use PHPUnit\Framework\TestCase;

/** SCRUM-36 (FR-16): kWh saved to kg CO2 and BDT, and the dashboard's carbon-saved card. No database needed. */
final class SavingsMathTest extends TestCase
{
    public function testSavingsUseTheCarbonFactorAndTariff(): void
    {
        $result = SavingsCalculator::compare(100.0, 80.0, 0.55, 8.0);

        self::assertSame(100.0, $result['baseline_kwh']);
        self::assertSame(80.0, $result['automated_kwh']);
        self::assertSame(20.0, $result['saved_kwh']);
        self::assertSame(11.0, $result['co2_saved_kg']);
        self::assertSame(160.0, $result['bdt_saved']);
    }

    public function testNoAutomationMeansNoSavings(): void
    {
        $result = SavingsCalculator::compare(52.5, 52.5, 0.55, 8.0);

        self::assertSame(0.0, $result['saved_kwh']);
        self::assertSame(0.0, $result['co2_saved_kg']);
        self::assertSame(0.0, $result['bdt_saved']);
    }

    public function testUsingMoreThanTheBaselineIsANegativeSaving(): void
    {
        $result = SavingsCalculator::compare(10.0, 12.0, 0.55, 8.0);

        self::assertSame(-2.0, $result['saved_kwh']);
        self::assertSame(-1.1, $result['co2_saved_kg']);
        self::assertSame(-16.0, $result['bdt_saved']);
    }

    public function testValuesAreRoundedLikeTheTableColumns(): void
    {
        $result = SavingsCalculator::compare(10.12345, 9.0, 0.55, 8.0);

        self::assertSame(10.123, $result['baseline_kwh']);
        self::assertSame(1.123, $result['saved_kwh']);
        self::assertSame(0.618, $result['co2_saved_kg']);
        self::assertSame(8.99, $result['bdt_saved']);
    }

    public function testCo2CountedByTimeOfDayReplacesTheFlatFactor(): void
    {
        $result = SavingsCalculator::compare(100.0, 80.0, 0.55, 8.0, 12.34567);

        self::assertSame(20.0, $result['saved_kwh']);
        self::assertSame(12.346, $result['co2_saved_kg']);
        self::assertSame(160.0, $result['bdt_saved'], 'money stays kWh x tariff');
    }

    public function testStoredRowIsReturnedWithNumbersAndSavedKwh(): void
    {
        $row = SavingsCalculator::runRow([
            'id' => '3', 'scenario_id' => '1', 'scenario_name' => 'UIU weekday',
            'baseline_kwh' => '50.250', 'automated_kwh' => '40.000',
            'co2_saved_kg' => '5.638', 'bdt_saved' => '82.00', 'created_at' => '2026-12-17 10:00:00',
        ]);

        self::assertSame(3, $row['id']);
        self::assertSame(['id' => 1, 'name' => 'UIU weekday'], $row['scenario']);
        self::assertSame(10.25, $row['saved_kwh']);
        self::assertSame(82.0, $row['bdt_saved']);
    }

    public function testCarbonSavedCardIsEmptyUntilTheFirstRun(): void
    {
        self::assertSame(['kg' => null, 'run_at' => null], DashboardService::carbonSaved(null));
        self::assertSame(
            ['kg' => 7.01, 'run_at' => '2026-12-17 10:00:00'],
            DashboardService::carbonSaved(['co2_saved_kg' => '7.013', 'created_at' => '2026-12-17 10:00:00'])
        );
    }
}
