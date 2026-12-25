<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\AfterHours\WorkingHours;
use PHPUnit\Framework\TestCase;

/** SCRUM-122: per-site working hours, with days, a shift past midnight and the settings defaults. */
final class WorkingHoursTest extends TestCase
{
    private const WEEK = ['MON', 'TUE', 'WED', 'THU', 'FRI', 'SAT', 'SUN'];

    public function testNineToSixStartIsInsideAndEndIsAfterHours(): void
    {
        $h = new WorkingHours('09:00', '18:00', self::WEEK, 30);
        // 2026-12-21 is a Monday.
        self::assertTrue($h->isAfterHours('2026-12-21 08:59:59'));
        self::assertFalse($h->isAfterHours('2026-12-21 09:00:00'));
        self::assertFalse($h->isAfterHours('2026-12-21 17:59:59'));
        self::assertTrue($h->isAfterHours('2026-12-21 18:00:00'));
        self::assertTrue($h->isAfterHours('2026-12-21 18:30:00'));
    }

    public function testADayThatIsNotChosenIsAfterHoursAllDay(): void
    {
        $sunToThu = new WorkingHours('09:00', '17:00', ['SUN', 'MON', 'TUE', 'WED', 'THU'], 30);
        self::assertFalse($sunToThu->isAfterHours('2026-12-21 10:00:00'), 'Monday');
        self::assertTrue($sunToThu->isAfterHours('2026-12-25 10:00:00'), 'Friday');
        self::assertTrue($sunToThu->isAfterHours('2026-12-26 10:00:00'), 'Saturday');
        self::assertFalse($sunToThu->isAfterHours('2026-12-27 10:00:00'), 'Sunday');
    }

    public function testANightShiftRunsPastMidnightAndBelongsToItsStartDay(): void
    {
        $nights = new WorkingHours('22:00', '06:00', ['MON'], 30);
        self::assertTrue($nights->isAfterHours('2026-12-21 21:59:00'));
        self::assertFalse($nights->isAfterHours('2026-12-21 22:00:00'), 'Monday night');
        self::assertFalse($nights->isAfterHours('2026-12-22 05:59:00'), 'into Tuesday morning');
        self::assertTrue($nights->isAfterHours('2026-12-22 06:00:00'));
        self::assertTrue($nights->isAfterHours('2026-12-22 23:00:00'), 'Tuesday is not chosen');
        self::assertTrue($nights->isAfterHours('2026-12-21 03:00:00'), 'Sunday night was not chosen');
    }

    public function testOtherHoursHaveTheirOwnDaysAndABreakIsAfterHours(): void
    {
        $h = new WorkingHours('09:00', '13:00', ['MON'], 30, [['15:00', '20:00', ['MON']], ['10:00', '12:00', ['FRI']]]);
        self::assertFalse($h->isAfterHours('2026-12-21 10:00:00'));
        self::assertTrue($h->isAfterHours('2026-12-21 14:00:00'), 'the break');
        self::assertFalse($h->isAfterHours('2026-12-21 19:59:00'));
        self::assertFalse($h->isAfterHours('2026-12-25 11:00:00'), 'Friday');
        self::assertTrue($h->isAfterHours('2026-12-25 16:00:00'), 'Friday has only its own hours');
        self::assertSame('2026-12-21 15:00:00', $h->nextStart('2026-12-21 14:00:00'));
        self::assertSame('2026-12-25 10:00:00', $h->nextStart('2026-12-21 21:00:00'));
    }

    public function testDefaultsComeFromTheSettingsAndBadValuesFallBack(): void
    {
        $h = WorkingHours::fromSettings([
            'working_hours_start' => '08:30', 'working_hours_end' => '17:30',
            'working_days' => 'sun, mon,TUE,xyz', 'after_hours_grace_minutes' => '45',
        ]);
        self::assertSame(['08:30', '17:30', ['MON', 'TUE', 'SUN'], 45], [$h->start, $h->end, $h->days, $h->graceMinutes]);

        $fallback = WorkingHours::fromSettings(['working_hours_start' => '9am', 'working_days' => '', 'after_hours_grace_minutes' => '-5']);
        self::assertSame(['09:00', '18:00', self::WEEK, 30], [$fallback->start, $fallback->end, $fallback->days, $fallback->graceMinutes]);
        self::assertSame(1440, WorkingHours::fromSettings(['after_hours_grace_minutes' => '99999'])->graceMinutes);
    }

    public function testAStartEqualToTheEndFallsBackToNineToSix(): void
    {
        $h = WorkingHours::fromSettings(['working_hours_start' => '09:00', 'working_hours_end' => '09:00']);
        self::assertSame(['09:00', '18:00'], [$h->start, $h->end], 'equal times would never be after hours');
        self::assertTrue($h->isAfterHours('2026-12-21 20:00:00'));
        $onlyEnd = WorkingHours::fromSettings(['working_hours_end' => '09:00']); // start falls back to 09:00 too
        self::assertSame(['09:00', '18:00'], [$onlyEnd->start, $onlyEnd->end]);
        $eightToFour = WorkingHours::fromSettings(['working_hours_start' => '08:00', 'working_hours_end' => '16:00']);
        self::assertSame(['08:00', '16:00'], [$eightToFour->start, $eightToFour->end], 'different times are kept');
    }

    public function testNextStartSkipsDaysWithoutWork(): void
    {
        $sunToThu = new WorkingHours('09:00', '17:00', ['SUN', 'MON', 'TUE', 'WED', 'THU'], 30);
        self::assertSame('2026-12-22 09:00:00', $sunToThu->nextStart('2026-12-21 18:30:00'), 'Monday evening: Tuesday');
        self::assertSame('2026-12-21 09:00:00', $sunToThu->nextStart('2026-12-21 07:00:00'), 'early Monday: today');
        self::assertSame('2026-12-27 09:00:00', $sunToThu->nextStart('2026-12-24 18:00:00'), 'Thursday evening: Sunday');
    }

    public function testTimeAndDayParsing(): void
    {
        self::assertTrue(WorkingHours::isTime('00:00'));
        self::assertTrue(WorkingHours::isTime('23:59'));
        self::assertFalse(WorkingHours::isTime('24:00'));
        self::assertFalse(WorkingHours::isTime('9:00'));
        self::assertSame(['MON', 'SUN'], WorkingHours::parseDays('SUN,MON'));
        self::assertFalse((new WorkingHours('09:00', '18:00', self::WEEK, 30))->isAfterHours('not a time'));
    }
}
