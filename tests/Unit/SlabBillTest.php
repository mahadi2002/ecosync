<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Energy\SlabBill;
use App\Services\HomeBillService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SlabBillTest extends TestCase
{
    private static function bill(): SlabBill
    {
        $slab = static fn (float $upto, float $rate): array => ['upto' => $upto, 'rate' => $rate];
        return new SlabBill([$slab(75, 5.26), $slab(200, 8.50), $slab(300, 9.10), $slab(400, 9.62), $slab(600, 15.01), $slab(9999999, 17.35)], $slab(50, 4.63));
    }

    /** @return array<string, array{float, float}> */
    public static function months(): array
    {
        return [ // worked out by hand from the price list
            'nothing' => [0, 0.0], 'the lifeline limit' => [50, 231.50], 'just over it' => [51, 268.26], 'step 1' => [75, 394.50], 'into step 2' => [76, 403.00],
            'step 2' => [200, 1457.00], 'step 3' => [300, 2367.00], 'step 4' => [400, 3329.00], 'into step 5' => [401, 3344.01], 'step 5' => [600, 6331.00], 'into step 6' => [601, 6348.35],
        ];
    }

    #[DataProvider('months')]
    public function testTheEnergyChargeOfAMonth(float $kwh, float $bdt): void
    {
        self::assertEqualsWithDelta($bdt, self::bill()->energy($kwh), 0.001);
    }

    public function testTheAverageTheAppUsesForAHomeIsThisBillAt320Kwh(): void
    {
        self::assertEqualsWithDelta(8.0, self::bill()->energy(320) / 320, 0.005); // tariffs.note of LT-A says so
    }

    public function testTheSharesAddUpAndTheHeavyUserPaysForTheDearStep(): void
    {
        $shares = self::bill()->shares([300, 50, 50]);
        self::assertEqualsWithDelta([2641.0, 344.0, 344.0], $shares, 0.001);
        self::assertEqualsWithDelta(3329.0, array_sum($shares), 0.001);
        self::assertEqualsWithDelta(344.0, self::bill()->shares([900, 50, 50])[1], 0.001, 'what room 1 does beyond its lead does not touch room 2');
        self::assertSame([0.0, 0.0], self::bill()->shares([0, 0]));
        self::assertEqualsWithDelta([92.6, 92.6], self::bill()->shares([20, 20]), 0.001, 'a lifeline month');
    }

    public function testPaisaAddUp(): void
    {
        self::assertSame([33.34, 33.33, 33.33], SlabBill::toPaisa([100 / 3, 100 / 3, 100 / 3], 100.0));
        self::assertSame([10.01, 10.0], SlabBill::toPaisa([10.0025, 10.0025], 20.01), 'half a paisa goes up when the shown total does');
        self::assertSame([10.0, 10.0], SlabBill::toPaisa([10.0025, 10.0025], 20.0), 'and stays down when it does not');
        mt_srand(7);
        for ($i = 0; $i < 200; $i++) {
            $kwh = array_map(static fn (): float => mt_rand(0, 4000) / 10, range(1, mt_rand(1, 9)));
            $shares = self::bill()->shares($kwh);
            self::assertEqualsWithDelta(self::bill()->energy(array_sum($kwh)), array_sum($shares), 0.0001);
            $total = round(array_sum($shares), 2);
            self::assertEqualsWithDelta($total, array_sum(SlabBill::toPaisa($shares, $total)), 0.0001);
        }
    }

    public function testTheForecastNamesTheDayOfTheNextStep(): void
    {
        // 201 kWh in 10.05 days: 20 a day, so 300 kWh are reached 5 days later
        $f = HomeBillService::forecast(self::bill(), 201, '2026-12-01 00:00:00', '2026-12-11 01:12:00', '2026-12-31 23:59:59');
        self::assertEqualsWithDelta(20.0, $f['per_day_kwh'], 0.01);
        self::assertSame(['at' => 300.0, 'rate' => 9.62, 'on' => '2026-12-16'], array_slice($f['next_step'], 0, 3));
        self::assertEqualsWithDelta(620, $f['kwh'], 1);
        self::assertNull(HomeBillService::forecast(self::bill(), 700, '2026-12-01 00:00:00', '2026-12-11 00:00:00', '2026-12-31 23:59:59')['next_step']);
        self::assertNull(HomeBillService::forecast(self::bill(), 10, '2026-12-01 00:00:00', '2026-12-31 00:00:00', '2026-12-31 23:59:59')['next_step']['on'], 'not this month');
    }

    public function testTheLifelineLimitIsAStepToo(): void
    {
        self::assertSame(['at' => 50.0, 'rate' => 5.26, 'whole' => true], self::bill()->next(40));
        self::assertSame(['at' => 75.0, 'rate' => 8.5, 'whole' => false], self::bill()->next(51));
        // 2 kWh a day: past 50 kWh on day 26, and from then all of the month costs the normal price
        $f = HomeBillService::forecast(self::bill(), 20, '2026-12-01 00:00:00', '2026-12-11 00:00:00', '2026-12-31 23:59:59');
        self::assertSame(['2026-12-26', true], [$f['next_step']['on'] ?? null, $f['next_step']['whole'] ?? null]);
    }

    public function testNegativeUseIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        self::bill()->shares([10, -1]);
    }
}
