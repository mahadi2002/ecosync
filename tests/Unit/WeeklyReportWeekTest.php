<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Exceptions\ValidationException;
use App\Services\WeeklyReportService;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** SCRUM-92: the week string is checked strictly, and the default week follows the simulated day. */
final class WeeklyReportWeekTest extends TestCase
{
    public function testValidWeekGivesMondayToSunday(): void
    {
        $w = WeeklyReportService::parseWeek('2026-W52');
        self::assertSame('2026-W52', $w['week']);
        self::assertSame('2026-12-21 00:00:00', $w['start']->format('Y-m-d H:i:s'));
        self::assertSame('2026-12-27 23:59:59', $w['end']->format('Y-m-d H:i:s'));
    }

    public function testEdgeWeeks(): void
    {
        $first = WeeklyReportService::parseWeek('2026-W01');
        self::assertSame('2025-12-29', $first['start']->format('Y-m-d'));
        self::assertSame('2026-01-04', $first['end']->format('Y-m-d'));
        $last = WeeklyReportService::parseWeek('2026-W53'); // 2026 has 53 ISO weeks
        self::assertSame('2026-12-28', $last['start']->format('Y-m-d'));
        self::assertSame('2027-01-03', $last['end']->format('Y-m-d'));
        self::assertSame('2020-W01', WeeklyReportService::parseWeek('2020-W01')['week']);
        self::assertSame('2100-W52', WeeklyReportService::parseWeek('2100-W52')['week']);
    }

    /** @return array<string, array{string}> */
    public static function badWeeks(): array
    {
        return [
            'week 54' => ['2026-W54'],
            'week 00' => ['2026-W00'],
            'no W' => ['2026-12'],
            'junk' => ['x'],
            'empty' => [''],
            'week 53 in a 52-week year' => ['2025-W53'],
            'year too early' => ['2019-W10'],
            'year too late' => ['2101-W10'],
            'one digit week' => ['2026-W5'],
            'lower case w' => ['2026-w05'],
            'trailing newline' => ["2026-W05\n"],
            'leading space' => [' 2026-W05'],
            'sql' => ["2026-W05' OR '1'='1"],
            'sql drop' => ['2026-W01; DROP TABLE alerts;--'],
            'date' => ['2026-12-21'],
        ];
    }

    #[DataProvider('badWeeks')]
    public function testBadWeeksAre400(string $week): void
    {
        try {
            WeeklyReportService::parseWeek($week);
            self::fail("Accepted: $week");
        } catch (ValidationException $e) {
            self::assertSame(400, $e->status);
        }
    }

    public function testDefaultWeekIsTheSimulatedDay(): void
    {
        $today = new DateTimeImmutable('2030-05-15 10:00:00', new DateTimeZone('Asia/Dhaka'));
        self::assertSame('2026-W52', WeeklyReportService::weekOf('2026-12-21 08:30:00', $today)); // Monday
        self::assertSame('2026-W52', WeeklyReportService::weekOf('2026-12-27 23:59:59', $today)); // Sunday
        self::assertSame('2026-W53', WeeklyReportService::weekOf('2026-12-28 00:00:00', $today));
        self::assertSame('2026-W01', WeeklyReportService::weekOf('2026-01-01 12:00:00', $today)); // Thursday
        self::assertSame('2020-W53', WeeklyReportService::weekOf('2021-01-03 12:00:00', $today)); // belongs to the old ISO year
    }

    public function testDefaultWeekFallsBackToToday(): void
    {
        $today = new DateTimeImmutable('2030-05-15 10:00:00', new DateTimeZone('Asia/Dhaka'));
        self::assertSame('2030-W20', WeeklyReportService::weekOf(null, $today));
        self::assertSame('2030-W20', WeeklyReportService::weekOf('', $today));
        self::assertSame('2030-W20', WeeklyReportService::weekOf('not a date', $today));
    }
}
