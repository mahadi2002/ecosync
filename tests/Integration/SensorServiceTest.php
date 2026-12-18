<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Exceptions\NotFoundException;
use App\Exceptions\TooManyRequestsException;
use App\Exceptions\UnauthorizedException;
use App\Exceptions\ValidationException;
use App\Repositories\SensorRepository;
use App\Services\SensorService;
use DateTimeImmutable;

/** CR-001 (SCRUM-99): SensorService in-process, next to the HTTP checks in ReadingsApiTest. */
final class SensorServiceTest extends DatabaseTestCase
{
    private SensorService $service;
    private DateTimeImmutable $now;

    protected function setUp(): void
    {
        $pdo = $this->pdo();
        foreach (['sensor_keys', 'energy_readings'] as $table) {
            $pdo->exec("DELETE FROM $table");
        }
        $pdo->exec("DELETE FROM occupancy_log WHERE source = 'SENSOR'");
        $this->service = new SensorService(new SensorRepository($pdo));
        $this->now = new DateTimeImmutable('2027-01-05 09:30:40');
    }

    /** @param array<string, mixed> $input */
    private function expect(string $class, string $authorization, array $input): void
    {
        try {
            $this->service->record($authorization, $input, $this->now);
            self::fail("expected $class");
        } catch (\Throwable $e) {
            self::assertInstanceOf($class, $e, $e->getMessage());
        }
    }

    public function testKeysAreForExactlyOneKnownDeviceOrZone(): void
    {
        foreach ([[], ['device' => 'AC-301', 'zone' => 'Room 301'], ['device' => 5], ['device' => 'Nope'], ['zone' => 'Nope']] as $input) {
            try {
                $this->service->createKey($input);
                self::fail('accepted ' . json_encode($input));
            } catch (ValidationException) {
                self::assertTrue(true);
            }
        }
        $made = $this->service->createKey(['zone' => 'Room 301']);
        self::assertMatchesRegularExpression('/^esk_[0-9a-f]{64}$/', $made['key']);
        self::assertSame(['zone', 'Room 301'], [$made['kind'], $made['target']]);
        self::assertSame('zone', $this->service->listKeys()[0]['kind']);
    }

    public function testRecordsWattsAndOccupancyAndRefusesWhatIsWrong(): void
    {
        $device = 'Bearer ' . $this->service->createKey(['device' => 'AC-301'])['key'];
        $zone = 'Bearer ' . $this->service->createKey(['zone' => 'Room 301'])['key'];

        $stored = $this->service->record($device, ['device' => 'AC-301', 'watts' => 1480.123], $this->now);
        self::assertSame('2027-01-05 09:30:00', $stored['stored_at']);
        self::assertSame('2027-01-05 09:30:00', $this->service->record($device, ['device' => 'AC-301', 'watts' => 1490, 'at' => '2027-01-05T03:30:10Z'], $this->now)['stored_at']);
        self::assertSame(1, (int) $this->pdo()->query('SELECT COUNT(*) FROM energy_readings')->fetchColumn());
        self::assertSame('2027-01-05 09:25:00', $this->service->record($zone, ['zone' => 'Room 301', 'occupied' => false, 'at' => '2027-01-05T09:25:00+06:00'], $this->now)['stored_at']);

        $this->expect(UnauthorizedException::class, '', ['device' => 'AC-301', 'watts' => 1]);
        $this->expect(UnauthorizedException::class, 'Bearer esk_' . str_repeat('a', 64), ['device' => 'AC-301', 'watts' => 1]);
        $this->expect(UnauthorizedException::class, $device, ['device' => 'AC-302', 'watts' => 1]);
        $this->expect(UnauthorizedException::class, $zone, ['zone' => 'Room 302', 'occupied' => true]);
        $this->expect(ValidationException::class, $device, ['device' => 'AC-301', 'watts' => 1500 * 3 + 1]);
        $this->expect(ValidationException::class, $device, ['device' => 'AC-301', 'watts' => null]);
        $this->expect(ValidationException::class, $device, ['device' => 'AC-301', 'watts' => 1, 'at' => '2027-01-05T09:33:00+06:00']);
        $this->expect(ValidationException::class, $device, ['device' => 'AC-301', 'watts' => 1, 'at' => '2027-01-05T08:00:00+06:00']);
        $this->expect(ValidationException::class, $device, ['device' => 'AC-301', 'watts' => 1, 'at' => '2027-02-30T09:30:00+06:00x']);
        $this->expect(ValidationException::class, $device, ['device' => 'AC-301', 'watts' => 1, 'at' => 12]);
        $this->expect(ValidationException::class, $zone, ['zone' => 'Room 301', 'occupied' => 1]);
    }

    public function testTheSixtyFirstReadingInAMinuteIsRefusedAndANewMinuteStartsAgain(): void
    {
        $key = 'Bearer ' . $this->service->createKey(['device' => 'AC-302'])['key'];
        for ($i = 0; $i < SensorService::RATE_PER_MINUTE; $i++) {
            $this->service->record($key, ['device' => 'AC-302', 'watts' => 100], $this->now);
        }
        $this->expect(TooManyRequestsException::class, $key, ['device' => 'AC-302', 'watts' => 100]);
        $this->now = $this->now->modify('+61 seconds');
        self::assertSame('AC-302', $this->service->record($key, ['device' => 'AC-302', 'watts' => 100], $this->now)['target']);
    }

    public function testRevokingAKey(): void
    {
        $made = $this->service->createKey(['device' => 'AC-301']);
        $this->service->revokeKey($made['id'], $this->now);
        $this->expect(UnauthorizedException::class, 'Bearer ' . $made['key'], ['device' => 'AC-301', 'watts' => 1]);
        self::assertNotNull($this->service->listKeys()[0]['revoked_at']);
        $this->expectException(NotFoundException::class);
        $this->service->revokeKey($made['id'], $this->now);
    }

    public function testReadingsFromTheBrokerUseTheSameChecks(): void
    {
        self::assertSame('2027-01-05 09:30:00', $this->service->recordFromBroker('device', 'AC-301', 1480.0, $this->now)['stored_at']);
        self::assertSame('Room 301', $this->service->recordFromBroker('zone', 'Room 301', true, $this->now)['target']);
        self::assertNotNull($this->pdo()->query("SELECT sensor_seen_at FROM zones WHERE name = 'Room 301'")->fetchColumn());
        foreach ([
            ['device', 'AC-301', 99999.0, ValidationException::class],
            ['device', 'AC-301', true, ValidationException::class],
            ['zone', 'Room 301', 1.0, ValidationException::class],
            ['device', 'Nope', 1.0, NotFoundException::class],
            ['zone', 'Nope', true, NotFoundException::class],
        ] as [$kind, $name, $value, $class]) {
            try {
                $this->service->recordFromBroker($kind, $name, $value, $this->now);
                self::fail("accepted $kind $name");
            } catch (\Throwable $e) {
                self::assertInstanceOf($class, $e);
            }
        }
    }

    public function testRevokeNeedsAPositiveId(): void
    {
        $this->expectException(ValidationException::class);
        $this->service->revokeKey('3', $this->now);
    }
}
