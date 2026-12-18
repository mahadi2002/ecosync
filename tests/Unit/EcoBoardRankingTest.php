<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Services\EcoBoardService;
use PHPUnit\Framework\TestCase;

/** SCRUM-86: the greenest-rooms ranking maths for the Eco Board. No database needed. */
final class EcoBoardRankingTest extends TestCase
{
    /** @return array{zone: string, kwh: float, occupied_minutes: int} */
    private static function zone(string $name, float $kwh, int $minutes): array
    {
        return ['zone' => $name, 'kwh' => $kwh, 'occupied_minutes' => $minutes];
    }

    public function testOrderIsLowestKwhPerOccupiedHourFirst(): void
    {
        $board = EcoBoardService::rankGreenest([
            self::zone('Mid', 3.0, 120),      // 1.50 kWh per occupied hour
            self::zone('High', 2.0, 60),      // 2.00
            self::zone('Low', 1.0, 240),      // 0.25
        ]);
        self::assertSame(['Low', 'Mid', 'High'], array_column($board, 'zone'));
        self::assertSame([0.25, 1.5, 2.0], array_column($board, 'kwh_per_occupied_hour'));
    }

    public function testTiesAreOrderedByZoneName(): void
    {
        $board = EcoBoardService::rankGreenest([
            self::zone('Room 302', 1.0, 60),
            self::zone('Room 301', 2.0, 120),
            self::zone('Lab', 1.0, 60),
        ]);
        self::assertSame(['Lab', 'Room 301', 'Room 302'], array_column($board, 'zone'));
        self::assertSame([1.0, 1.0, 1.0], array_column($board, 'kwh_per_occupied_hour'));
    }

    public function testZonesWithUnder60OccupiedMinutesAreLeftOut(): void
    {
        $board = EcoBoardService::rankGreenest([
            self::zone('Short stay', 0.0, 59),   // greener than anything, still not ranked
            self::zone('Exactly an hour', 1.0, 60),
        ]);
        self::assertSame(['Exactly an hour'], array_column($board, 'zone'));
    }

    public function testOnlyTheTopThreeAreReturnedWithRanksOneToThree(): void
    {
        $board = EcoBoardService::rankGreenest([
            self::zone('D', 4.0, 60),
            self::zone('A', 1.0, 60),
            self::zone('E', 5.0, 60),
            self::zone('C', 3.0, 60),
            self::zone('B', 2.0, 60),
        ]);
        self::assertSame(['A', 'B', 'C'], array_column($board, 'zone'));
        self::assertSame([1, 2, 3], array_column($board, 'rank'));
    }

    public function testScoresAreRoundedToTwoDecimals(): void
    {
        $board = EcoBoardService::rankGreenest([
            self::zone('Third', 1.0, 180),    // 1 / 3 = 0.3333...
            self::zone('Two thirds', 2.0, 180), // 2 / 3 = 0.6666...
        ]);
        self::assertSame([0.33, 0.67], array_column($board, 'kwh_per_occupied_hour'));
    }

    public function testEachEntryHasOnlyRankZoneAndScore(): void
    {
        $board = EcoBoardService::rankGreenest([self::zone('Room 301', 1.0, 60)]);
        self::assertSame(
            [['rank' => 1, 'zone' => 'Room 301', 'kwh_per_occupied_hour' => 1.0]],
            $board
        );
    }

    public function testNoZonesGivesAnEmptyBoard(): void
    {
        self::assertSame([], EcoBoardService::rankGreenest([]));
    }

    public function testNoZoneWithEnoughOccupancyGivesAnEmptyBoard(): void
    {
        self::assertSame([], EcoBoardService::rankGreenest([self::zone('Quiet', 0.5, 10)]));
    }
}
