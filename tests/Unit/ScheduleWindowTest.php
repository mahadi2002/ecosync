<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Schedules\ScheduleWindow;
use App\Schedules\SunTimes;
use PHPUnit\Framework\TestCase;

/**
 * SCRUM-121: what a device schedule wants at a moment (ON inside a window, nothing outside it), the
 * window that ended last, and the sun times DUSK and DAWN stand for.
 */
final class ScheduleWindowTest extends TestCase
{
    private const WEEK = ['MON', 'TUE', 'WED', 'THU', 'FRI', 'SAT', 'SUN'];

    /** Dusk at 17:20 and dawn at 06:30 every day, so the tests do not depend on the date. */
    private function window(): ScheduleWindow
    {
        return new ScheduleWindow(static fn (string $event, string $date): int => $event === 'DUSK' ? 17 * 60 + 20 : 6 * 60 + 30);
    }

    public function testEveningWindowIsOnFromTheOnTimeUntilTheOffTimeAndFreeAroundIt(): void
    {
        $w = $this->window();
        // 2026-12-21 is a Monday. Outside the window the schedule has no say: the rules and people decide.
        self::assertNull($w->wanted(self::WEEK, '18:00', '23:00', '2026-12-21 17:59:00'));
        self::assertSame('ON', $w->wanted(self::WEEK, '18:00', '23:00', '2026-12-21 18:00:00'));
        self::assertSame('ON', $w->wanted(self::WEEK, '18:00', '23:00', '2026-12-21 22:59:59'));
        self::assertNull($w->wanted(self::WEEK, '18:00', '23:00', '2026-12-21 23:00:00'));
        self::assertNull($w->wanted(self::WEEK, '18:00', '23:00', '2026-12-22 02:00:00'));
    }

    public function testDuskToDawnTurnsOnAtSunsetAndRunsThroughTheNight(): void
    {
        $w = $this->window();
        self::assertNull($w->wanted(self::WEEK, 'DUSK', 'DAWN', '2026-12-21 17:19:00'));
        self::assertSame('ON', $w->wanted(self::WEEK, 'DUSK', 'DAWN', '2026-12-21 17:20:00'), 'sunset is 17:20');
        self::assertSame('ON', $w->wanted(self::WEEK, 'DUSK', 'DAWN', '2026-12-22 03:00:00'), 'still night');
        self::assertNull($w->wanted(self::WEEK, 'DUSK', 'DAWN', '2026-12-22 06:30:00'), 'dawn: the window is over');
        self::assertNull($w->wanted(self::WEEK, 'DUSK', 'DAWN', '2026-12-22 12:00:00'), 'the day is free for the rules');
    }

    public function testDaysAreTheDaysAWindowStartsOn(): void
    {
        $w = $this->window();
        $weekdays = ['MON', 'TUE', 'WED', 'THU', 'FRI'];
        // Saturday 2026-12-26: not chosen, so the schedule has no say and the device is free.
        self::assertNull($w->wanted($weekdays, '18:00', '23:00', '2026-12-26 19:00:00'));
        // Friday night's overnight window runs into Saturday morning, then lets go.
        self::assertSame('ON', $w->wanted($weekdays, '22:00', '06:00', '2026-12-26 05:00:00'));
        self::assertNull($w->wanted($weekdays, '22:00', '06:00', '2026-12-26 07:00:00'), 'the morning after a chosen night');
        // Monday morning: Sunday was not chosen, so no window runs into it.
        self::assertNull($w->wanted($weekdays, '22:00', '06:00', '2026-12-28 05:00:00'));
        // Sunday: not chosen and Saturday not either: free.
        self::assertNull($w->wanted($weekdays, '22:00', '06:00', '2026-12-27 12:00:00'));
    }

    public function testAMorningWindowAndADawnStart(): void
    {
        $w = $this->window();
        self::assertSame('ON', $w->wanted(self::WEEK, '06:00', '09:00', '2026-12-21 08:00:00'));
        self::assertSame('ON', $w->wanted(self::WEEK, 'DAWN', '08:00', '2026-12-21 06:30:00'));
        self::assertNull($w->wanted(self::WEEK, 'DAWN', '08:00', '2026-12-21 06:29:00'));
    }

    public function testABadMomentHasNoOpinion(): void
    {
        self::assertNull($this->window()->wanted(self::WEEK, '18:00', '23:00', 'not a time'));
    }

    public function testValidTimesAndDayNames(): void
    {
        foreach (['00:00', '18:30', '23:59', 'DUSK', 'DAWN'] as $ok) {
            self::assertTrue(ScheduleWindow::isValidTime($ok), $ok);
        }
        foreach (['24:00', '7:00', '18:60', 'dusk', 'NOON', ''] as $bad) {
            self::assertFalse(ScheduleWindow::isValidTime($bad), $bad);
        }
        self::assertSame('MON', ScheduleWindow::dayOf('2026-12-21'));
        self::assertSame('SUN', ScheduleWindow::dayOf('2026-12-27'));
    }

    public function testSunTimesForDhakaComeFromTheSunsPosition(): void
    {
        $dhaka = new SunTimes(23.7978, 90.4497);
        // Published tables for Dhaka on 21 December give sunrise 06:38 and sunset 17:17; the
        // calculation uses the sun's centre, so a few minutes' difference is expected.
        self::assertEqualsWithDelta(6 * 60 + 36, $dhaka->minuteOf('DAWN', '2026-12-21'), 5);
        self::assertEqualsWithDelta(17 * 60 + 17, $dhaka->minuteOf('DUSK', '2026-12-21'), 5);
        // June: earlier sunrise, later sunset.
        self::assertLessThan($dhaka->minuteOf('DAWN', '2026-12-21'), $dhaka->minuteOf('DAWN', '2026-06-21'));
        self::assertGreaterThan($dhaka->minuteOf('DUSK', '2026-12-21'), $dhaka->minuteOf('DUSK', '2026-06-21'));
    }

    public function testPolarNightFallsBackToSixAndEighteen(): void
    {
        $northPole = new SunTimes(89.9, 0.0);
        self::assertSame(6 * 60, $northPole->minuteOf('DAWN', '2026-12-21'));
        self::assertSame(18 * 60, $northPole->minuteOf('DUSK', '2026-12-21'));
    }

    public function testWithSunUsesTheSiteSunTimes(): void
    {
        $w = ScheduleWindow::withSun(new SunTimes(23.7978, 90.4497));
        self::assertNull($w->wanted(self::WEEK, 'DUSK', 'DAWN', '2026-12-21 17:00:00'));
        self::assertSame('ON', $w->wanted(self::WEEK, 'DUSK', 'DAWN', '2026-12-21 17:30:00'));
    }

    public function testTheLastEndedWindowIsTheLatestOneOverAtThatMoment(): void
    {
        $w = $this->window();
        self::assertSame(['start' => '2026-12-21 18:00:00', 'end' => '2026-12-21 23:00:00'],
            $w->lastEnded(self::WEEK, '18:00', '23:00', '2026-12-21 23:00:00'), 'ends exactly now');
        self::assertSame(['start' => '2026-12-20 18:00:00', 'end' => '2026-12-20 23:00:00'],
            $w->lastEnded(self::WEEK, '18:00', '23:00', '2026-12-21 20:00:00'), 'today\'s is still running: yesterday\'s');
        self::assertSame(['start' => '2026-12-21 17:20:00', 'end' => '2026-12-22 06:30:00'],
            $w->lastEnded(self::WEEK, 'DUSK', 'DAWN', '2026-12-22 09:00:00'), 'an overnight window ends the next morning');
        self::assertNull($w->lastEnded(['THU'], '18:00', '23:00', '2026-12-21 12:00:00'), 'none in the last two days');
        self::assertNull($w->lastEnded(self::WEEK, '18:00', '23:00', 'not a time'));
    }
}
