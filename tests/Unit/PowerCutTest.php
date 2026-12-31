<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Energy\EnergyFlow;
use App\Energy\PowerCut;
use PHPUnit\Framework\TestCase;

/** The arithmetic of a place without a grid. */
final class PowerCutTest extends TestCase
{
    public function testWhatStaysOn(): void
    {
        self::assertTrue(PowerCut::keeps('LIGHTING', false, null), 'light by default');
        self::assertFalse(PowerCut::keeps('HVAC', false, null));
        self::assertTrue(PowerCut::keeps('IT_LOAD', true, 'SHED'), 'safety-critical, whatever was chosen');
        self::assertFalse(PowerCut::keeps('FAN', false, 'SHED'));
        self::assertTrue(PowerCut::keeps('KITCHEN', false, 'KEEP'));
    }

    public function testTheGridIsDownFromTheMinuteItWentDown(): void
    {
        self::assertFalse(PowerCut::isDown(null, '2026-12-21 18:30:00'));
        self::assertTrue(PowerCut::isDown('2026-12-21 18:30:40', '2026-12-21 18:30:00'));
        self::assertFalse(PowerCut::isDown('2026-12-21 18:30:40', '2026-12-21 18:29:00'));
    }

    public function testTheBatteryGivesWhatTheSunDoesNotAndNothingIsBoughtOrSold(): void
    {
        $m = PowerCut::minute(500, 1500, 6000, 15000);
        self::assertEqualsWithDelta(1000, $m['discharge_w'], 0.001);
        self::assertSame([0.0, 0.0, 0.0], [$m['import_w'], $m['export_w'], $m['unserved_w']]);
        self::assertEqualsWithDelta(6000 - 1000 / 60, $m['soc_wh'], 0.001);
        self::assertEqualsWithDelta(8, PowerCut::minute(2000, 1500, 15000, 15000)['curtailed_w'] / 62.5, 0.001, 'a full battery: spare sun is lost');
    }

    public function testMoreThanTheInverterCanGiveIsUnserved(): void
    {
        self::assertEqualsWithDelta(2500, PowerCut::minute(0, 10000, 15000, 15000)['unserved_w'], 0.001, '15 kWh give 7.5 kW');
        self::assertEqualsWithDelta(400, PowerCut::minute(0, 1000, 10, 15000)['unserved_w'], 0.001, '10 Wh last for 600 W for a minute');
        self::assertEqualsWithDelta(300, PowerCut::minute(0, 300, 0, 0)['unserved_w'], 0.001, 'no battery');
    }

    public function testRuntime(): void
    {
        self::assertSame(478, PowerCut::runtimeMinutes(1360, 10850, 15000));
        self::assertSame(0, PowerCut::runtimeMinutes(7501, 15000, 15000), 'too much at once');
        self::assertNull(PowerCut::runtimeMinutes(0, 15000, 15000));
    }

    public function testABatteryBelowItsReserveIsNotFilledForFreeWhenTheGridIsBack(): void
    {
        $m = EnergyFlow::minute(0, 1000, 200, 15000, true, true);
        self::assertEqualsWithDelta(200, $m['soc_wh'], 0.001);
        self::assertEqualsWithDelta(1000, $m['import_w'], 0.001);
    }
}
