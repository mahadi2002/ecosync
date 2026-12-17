<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Repositories\OccupancyRepository;
use App\Services\OccupancyService;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class OccupancyServiceTest extends TestCase
{
    private const TOKEN = '0123456789abcdef0123456789abcdef';
    private const ZONE = ['id' => 7, 'name' => 'Room 301', 'floor' => '3', 'occupied' => false];

    public function testLookupGivesTheRoomWithoutItsId(): void
    {
        $repo = $this->createMock(OccupancyRepository::class);
        $repo->method('findZoneByToken')->with(self::TOKEN)->willReturn(self::ZONE);

        $result = (new OccupancyService($repo))->lookup(self::TOKEN);

        self::assertSame(['zone' => ['name' => 'Room 301', 'floor' => '3', 'occupied' => false]], $result);
    }

    public function testCheckInUsesTheSimulatedClock(): void
    {
        $repo = $this->createMock(OccupancyRepository::class);
        $repo->method('findZoneByToken')->willReturn(self::ZONE);
        $repo->method('simTime')->willReturn('2026-12-21 08:45:00');
        $repo->expects(self::once())->method('checkIn')->with(7, true, '2026-12-21 08:45:00');

        $result = (new OccupancyService($repo))->checkIn(self::TOKEN, true);

        self::assertTrue($result['zone']['occupied']);
        self::assertSame('2026-12-21 08:45:00', $result['sim_time']);
    }

    public function testCheckInFallsBackToRealTimeWithoutASimulation(): void
    {
        $repo = $this->createMock(OccupancyRepository::class);
        $repo->method('findZoneByToken')->willReturn(['occupied' => true] + self::ZONE);
        $repo->method('simTime')->willReturn(null);
        $repo->expects(self::once())->method('checkIn')->with(7, false, '2026-12-17 10:00:00');

        $clock = static fn (): DateTimeImmutable => new DateTimeImmutable('2026-12-17 10:00:00');
        $result = (new OccupancyService($repo, $clock))->checkIn(self::TOKEN, false);

        self::assertFalse($result['zone']['occupied']);
    }

    /** @return array<string, array{mixed}> */
    public static function badTokens(): array
    {
        return [
            'missing' => [null],
            'number' => [12345],
            'too short' => ['abc'],
            'too long' => [self::TOKEN . 'a'],
            'not letters or digits' => ["0123456789abcdef0123456789abcde'"],
        ];
    }

    #[DataProvider('badTokens')]
    public function testBadTokenIsNotFoundWithoutAQuery(mixed $token): void
    {
        $repo = $this->createMock(OccupancyRepository::class);
        $repo->expects(self::never())->method('findZoneByToken');

        $this->expectException(NotFoundException::class);
        $this->expectExceptionMessage(OccupancyService::BAD_TOKEN);
        (new OccupancyService($repo))->lookup($token);
    }

    public function testUnknownTokenGetsTheSameAnswer(): void
    {
        $repo = $this->createMock(OccupancyRepository::class);
        $repo->method('findZoneByToken')->willReturn(null);
        $repo->expects(self::never())->method('checkIn');

        $this->expectException(NotFoundException::class);
        $this->expectExceptionMessage(OccupancyService::BAD_TOKEN);
        (new OccupancyService($repo))->checkIn(self::TOKEN, true);
    }

    public function testOccupiedMustBeTrueOrFalse(): void
    {
        $repo = $this->createMock(OccupancyRepository::class);
        $repo->expects(self::never())->method('checkIn');

        $this->expectException(ValidationException::class);
        (new OccupancyService($repo))->checkIn(self::TOKEN, 'yes');
    }
}
