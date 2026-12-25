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
    private const ZONE = ['id' => 7, 'name' => 'Room 301', 'floor' => '3', 'floor_name' => null, 'occupied' => false, 'owner_id' => 1, 'is_default' => false, 'site_id' => 3, 'caretaker_code' => null];

    public function testLookupGivesTheRoomWithoutItsId(): void
    {
        $repo = $this->createMock(OccupancyRepository::class);
        $repo->method('findZoneByToken')->with(self::TOKEN)->willReturn(self::ZONE);
        $repo->method('simTime')->willReturn(null);

        $result = (new OccupancyService($repo))->lookup(self::TOKEN);

        self::assertSame(['zone' => ['name' => 'Room 301', 'floor' => '3', 'floor_name' => null, 'occupied' => false], 'leave' => null, 'caretaker' => null], $result);
    }

    public function testLookupReadsOccupancyAtTheSimulatedTime(): void
    {
        $repo = $this->createMock(OccupancyRepository::class);
        $repo->method('findZoneByToken')->willReturn(self::ZONE); // zones.occupied says empty
        $repo->method('simTime')->willReturn('2026-12-21 08:45:00');
        $repo->method('occupiedAt')->with(7, '2026-12-21 08:45:00')->willReturn(true);

        self::assertTrue((new OccupancyService($repo))->lookup(self::TOKEN)['zone']['occupied']);
    }

    public function testLookupWithNoLogRowIsEmpty(): void
    {
        $repo = $this->createMock(OccupancyRepository::class);
        $repo->method('findZoneByToken')->willReturn(['occupied' => true] + self::ZONE);
        $repo->method('simTime')->willReturn('2026-12-21 08:45:00');
        $repo->method('occupiedAt')->willReturn(null);

        self::assertFalse((new OccupancyService($repo))->lookup(self::TOKEN)['zone']['occupied']);
    }

    public function testCheckInReturnsTheTimeTheRepositoryWrote(): void
    {
        $repo = $this->createMock(OccupancyRepository::class);
        $repo->method('findZoneByToken')->willReturn(self::ZONE);
        $repo->expects(self::once())->method('checkIn')
            ->with(7, true, '2026-12-17 10:00:00')
            ->willReturn('2026-12-21 08:45:00');

        $clock = static fn (): DateTimeImmutable => new DateTimeImmutable('2026-12-17 10:00:00');
        $result = (new OccupancyService($repo, $clock))->checkIn(self::TOKEN, true);

        self::assertTrue($result['zone']['occupied']);
        self::assertSame('2026-12-21 08:45:00', $result['sim_time']);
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
