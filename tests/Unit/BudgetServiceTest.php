<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Services\BudgetService;
use PHPUnit\Framework\TestCase;

final class BudgetServiceTest extends TestCase
{
    public function testTheWarningLevels(): void
    {
        self::assertSame([0, 0, 0, 80, 80, 100, 100], array_map(BudgetService::level(...), [null, 0, 79, 80, 99, 100, 350]));
    }

    public function testTheForecastSaysWhenTheBudgetIsUsedUp(): void
    {
        // 500 used in 10 days, 1,500 at the end of 30: 50 a day, so 800 is reached 6 days from now.
        $f = BudgetService::forecast(500, 1500, 800, 10, '2027-01-11 00:00:00', '2027-01-31 00:00:00');
        self::assertSame(['bdt' => 1500.0, 'days' => 10, 'budget_on' => '2027-01-17', 'per_day_bdt' => 50.0, 'stay_under_per_day_bdt' => 15.0], $f);
    }

    public function testNoAdviceToUseNothing(): void
    {
        self::assertNull(BudgetService::forecast(19, 800, 23, 1, '2027-01-01 07:00:00', '2027-01-31 23:59:59')['stay_under_per_day_bdt']);
    }

    public function testNoDayWhenTheBudgetLastsOrIsUsedUpAlready(): void
    {
        $at = ['2027-01-11 00:00:00', '2027-01-31 00:00:00'];
        self::assertNull(BudgetService::forecast(500, 1500, 2000, 10, ...$at)['budget_on']);
        $over = BudgetService::forecast(900, 2700, 800, 10, ...$at);
        self::assertSame([null, null], [$over['budget_on'], $over['stay_under_per_day_bdt']]);
        self::assertNull(BudgetService::forecast(500, 1500, null, 10, ...$at)['budget_on'], 'no budget set');
        self::assertSame(0.0, BudgetService::forecast(500, 500, 800, 31, '2027-01-31 23:59:59', '2027-01-31 23:59:59')['per_day_bdt'], 'the last second of the month');
    }
}
