<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Charging\ReadyBy;
use PHPUnit\Framework\TestCase;

final class ReadyByTest extends TestCase
{
    public function testTheChargerWaitsWhileThereIsSlackAndRunsWhenThereIsNone(): void
    {
        // 13.6 kWh at 6.8 kW take 120 minutes; with the margin of 15 it must start at 18:45
        self::assertSame(120, ReadyBy::minutesNeeded(13.6, 6800));
        self::assertFalse(ReadyBy::mustRun(13.6, 6800, '2026-12-21 18:44:00', '2026-12-21 21:00:00'));
        self::assertTrue(ReadyBy::mustRun(13.6, 6800, '2026-12-21 18:45:00', '2026-12-21 21:00:00'));
        self::assertTrue(ReadyBy::mustRun(6.8, 6800, '2026-12-21 19:45:00', '2026-12-21 21:00:00'), 'and stays on: the need shrinks with the time');
    }

    public function testNothingMissingOrTooLateIsNoReasonToRun(): void
    {
        self::assertFalse(ReadyBy::mustRun(0.0, 6800, '2026-12-21 20:59:00', '2026-12-21 21:00:00'));
        self::assertFalse(ReadyBy::mustRun(5.0, 6800, '2026-12-21 21:00:00', '2026-12-21 21:00:00'));
        self::assertTrue(ReadyBy::mustRun(5.0, 0.0, '2026-12-21 20:00:00', '2026-12-21 21:00:00'), 'unknown power: do not wait');
    }

    public function testReachableAndNextTime(): void
    {
        self::assertSame(35.0, ReadyBy::reachableKwh(7000, '2026-12-21 16:00:00', '2026-12-21 21:00:00'));
        self::assertSame('2026-12-21 21:00:00', ReadyBy::next('2026-12-21 16:00:00', '21:00'));
        self::assertSame('2026-12-22 07:00:00', ReadyBy::next('2026-12-21 16:00:00', '07:00'), 'tomorrow morning');
    }
}
