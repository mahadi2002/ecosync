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

    public function testAPausedChargerIsReportedAsChargeHeldBackAndNotAsASaving(): void
    {
        $row = SavingsCalculator::runRow([
            'id' => '6', 'scenario_id' => '1', 'scenario_name' => 'UIU weekday', 'created_at' => '2026-12-24 10:31:31',
            'baseline_kwh' => '204.332', 'automated_kwh' => '140.724', 'co2_saved_kg' => '39.597', 'bdt_saved' => '508.87',
            'by_rule' => '{"rules":[{"rule_id":11,"name":"AC","decisions":4,"kwh":33.824,"kg":20.074,"bdt":270.59},'
                . '{"rule_id":1,"name":"EV","decisions":1,"kwh":20.4,"kg":13.872,"bdt":163.2}],"combined":null}',
            'pause_rules' => '1,9',
        ]);

        self::assertSame([43.208, 25.725, 345.67], [$row['saved_kwh'], $row['co2_saved_kg'], $row['bdt_saved']]);
        self::assertSame(['kwh' => 20.4, 'kg' => 13.872, 'bdt' => 163.2], $row['held_back']);
        self::assertSame([204.332, 140.724], [$row['baseline_kwh'], $row['automated_kwh']], 'the replays themselves do not change');
    }

    /** With only the charger rule on, everything is held back: the page said "-0.00 kWh". */
    public function testNothingSavedIsAPlainZero(): void
    {
        $saved = SavingsCalculator::savedAndHeldBack(
            ['baseline_kwh' => 204.332, 'automated_kwh' => 177.132, 'co2_saved_kg' => 18.496, 'bdt_saved' => 217.6],
            ['rules' => [['rule_id' => 1, 'kwh' => 27.2, 'kg' => 18.496, 'bdt' => 217.6]]],
            [1]
        );

        self::assertSame('[0,0,0]', json_encode([$saved['saved_kwh'], $saved['co2_saved_kg'], $saved['bdt_saved']]));
    }

    public function testARunWithoutASplitKeepsItsTotal(): void
    {
        $saved = SavingsCalculator::savedAndHeldBack(['baseline_kwh' => 10.0, 'automated_kwh' => 8.0, 'co2_saved_kg' => 1.1, 'bdt_saved' => 16.0], null, [1]);

        self::assertSame([2.0, 0.0], [$saved['saved_kwh'], $saved['held_back']['kwh']]);
    }

    public function testCarbonSavedCardIsEmptyUntilTheFirstRun(): void
    {
        self::assertSame(['kg' => null, 'run_at' => null], DashboardService::carbonSaved(null));
        self::assertSame(
            ['kg' => 7.01, 'run_at' => '2026-12-17 10:00:00'],
            DashboardService::carbonSaved(['baseline_kwh' => '20', 'automated_kwh' => '10', 'bdt_saved' => '80', 'co2_saved_kg' => '7.013', 'created_at' => '2026-12-17 10:00:00'])
        );
    }
}
