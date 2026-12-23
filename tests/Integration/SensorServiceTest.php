<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Exceptions\ConflictException;
use App\Exceptions\NotFoundException;
use App\Exceptions\TooManyRequestsException;
use App\Exceptions\UnauthorizedException;
use App\Exceptions\ValidationException;
use App\Repositories\SensorRepository;
use App\Services\SensorService;
use App\Services\SpaceScope;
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
        $pdo->exec("DELETE d FROM devices d JOIN zones z ON z.id = d.zone_id JOIN sites s ON s.id = z.site_id WHERE s.name LIKE 'Home _'");
        $pdo->exec("DELETE z FROM zones z JOIN sites s ON s.id = z.site_id WHERE s.name LIKE 'Home _'");
        $pdo->exec("DELETE FROM sites WHERE name LIKE 'Home _'");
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

    /** J-4: two places can each have an "AC" and a "Bedroom"; the place in the topic decides, and nothing is guessed. */
    public function testABrokerReadingGoesToThePlaceInItsTopicOnly(): void
    {
        [$a, $b] = [$this->home('Home a'), $this->home('Home b')];
        $this->service->recordFromBroker('device', 'AC', 700.0, $this->now, $b['site']);
        $this->service->recordFromBroker('zone', 'Bedroom', true, $this->now, $b['site']);
        self::assertSame([$b['device']], array_map(intval(...), $this->pdo()->query('SELECT device_id FROM energy_readings')->fetchAll(\PDO::FETCH_COLUMN)));
        self::assertNull($this->pdo()->query("SELECT sensor_seen_at FROM zones WHERE id = {$a['zone']}")->fetchColumn());
        self::assertNotNull($this->pdo()->query("SELECT sensor_seen_at FROM zones WHERE id = {$b['zone']}")->fetchColumn());

        foreach ([['device', 'AC', 1.0, null], ['zone', 'Bedroom', true, null], ['device', 'AC-301', 1.0, $b['site']]] as [$kind, $name, $value, $site]) {
            try {
                $this->service->recordFromBroker($kind, $name, $value, $this->now, $site);
                self::fail("accepted $kind $name");
            } catch (NotFoundException) { // an old topic means the UIU building, which has no "AC"
                self::assertSame(1, (int) $this->pdo()->query('SELECT COUNT(*) FROM energy_readings')->fetchColumn());
            }
        }
        $this->pdo()->exec("INSERT INTO devices (zone_id, name, category, rated_watt) VALUES ({$b['zone']}, 'AC', 'HVAC', 900)");
        $this->expectException(ConflictException::class);
        $this->service->recordFromBroker('device', 'AC', 1.0, $this->now, $b['site']);
    }

    /** J-3: a key belongs to one device by its id, so the same name in another place changes nothing. */
    public function testAKeyWritesOnlyToTheDeviceItWasMadeForWhenTwoPlacesUseTheSameName(): void
    {
        [$a, $b] = [$this->home('Home a'), $this->home('Home b')];
        $key = 'Bearer ' . $this->service->createKey(['device_id' => $b['device']])['key'];
        $this->service->record($key, ['device' => 'AC', 'watts' => 640], $this->now);
        self::assertSame([$b['device']], array_map(intval(...), $this->pdo()->query('SELECT device_id FROM energy_readings')->fetchAll(\PDO::FETCH_COLUMN)));
        self::assertNull($this->pdo()->query("SELECT sensor_seen_at FROM devices WHERE id = {$a['device']}")->fetchColumn());
        // By name it is not clear which one is meant, unless the place is given too.
        self::assertSame($a['site'], $this->service->createKey(['device' => 'AC'], $a['site'])['site_id']);
        $this->expectException(ValidationException::class);
        $this->service->createKey(['device' => 'AC']);
    }

    public function testAnAccountHasALimitOfWorkingKeysAndOfNewKeysAnHour(): void
    {
        $home = $this->home('Home a');
        $mine = new SensorService(new SensorRepository($this->pdo(), SpaceScope::sites([$home['site']])));
        $insert = fn (int $n, string $made, string $revoked) => $this->pdo()->exec('INSERT INTO sensor_keys (device_id, key_hash, created_at, revoked_at) VALUES '
            . implode(', ', array_map(static fn (int $i): string => "({$home['device']}, '" . hash('sha256', "$made$i") . "', $made, $revoked)", range(1, $n))));
        $insert(SensorService::MAX_ACTIVE_KEYS - 1, 'NOW() - INTERVAL 2 DAY', 'NULL');
        $mine->createKey(['device_id' => $home['device']]);
        try {
            $mine->createKey(['device_id' => $home['device']]);
            self::fail('one key too many');
        } catch (ConflictException) {
            $this->pdo()->exec('DELETE FROM sensor_keys');
        }
        $insert(SensorService::MAX_NEW_KEYS_PER_HOUR, 'NOW()', 'NOW()'); // making and revoking keys in a loop
        $this->expectException(TooManyRequestsException::class);
        $mine->createKey(['device_id' => $home['device']]);
    }

    /** M2: the bridge refuses a name that is used twice in a place, so no topic is offered for one. */
    public function testATopicIsGivenOnlyWhenTheNameIsUniqueInThePlace(): void
    {
        $home = $this->home('Home a');
        $this->home('Home b'); // the same names in another place change nothing
        $made = $this->service->createKey(['device_id' => $home['device']]);
        self::assertSame(["ecosync/place-{$home['site']}/AC/watts", null], [$made['topic'], $made['topic_note']]);
        $this->pdo()->exec("INSERT INTO devices (zone_id, name, category, rated_watt) VALUES ({$home['zone']}, 'AC', 'HVAC', 900)");
        $made = $this->service->createKey(['device_id' => $home['device']]);
        self::assertSame([null, 'this place has more than one device with this name'], [$made['topic'], $made['topic_note']]);
        self::assertSame('AC', $this->service->record("Bearer {$made['key']}", ['device' => 'AC', 'watts' => 5], $this->now)['target'], 'the key works either way');
    }

    /** L2: over HTTP and over MQTT. A place without an owner keeps working. */
    public function testSensorsOfAnOwnerWhoIsNotActiveAreRefused(): void
    {
        $pdo = $this->pdo();
        $home = $this->home('Home a');
        $key = 'Bearer ' . $this->service->createKey(['device_id' => $home['device']])['key'];
        $pdo->exec("DELETE FROM users WHERE email = 'keys-off@test.local'");
        $pdo->exec("INSERT INTO users (full_name, email, password_hash, role, status) VALUES ('Off', 'keys-off@test.local', 'x', 'USER', 'ACTIVE')");
        $owner = (int) $pdo->lastInsertId();
        $http = fn () => $this->service->record($key, ['device' => 'AC', 'watts' => 5], $this->now);
        $mqtt = fn () => $this->service->recordFromBroker('device', 'AC', 5.0, $this->now, $home['site']);
        foreach (['no owner' => 'NULL', 'an active one' => (string) $owner] as $owned) {
            $pdo->exec("UPDATE sites SET created_by = $owned WHERE id = {$home['site']}");
            self::assertSame(['AC', 'AC'], [$http()['target'], $mqtt()['target']]);
        }
        $pdo->exec("UPDATE users SET status = 'INACTIVE' WHERE id = $owner");
        foreach (['HTTP' => $http, 'MQTT' => $mqtt] as $way => $send) {
            try {
                $send();
                self::fail("$way: accepted");
            } catch (UnauthorizedException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    /** L4: a sensor that repeats itself writes one row, and is still "heard from" at its last reading. */
    public function testOccupancyIsLoggedOnlyWhenItChanges(): void
    {
        $home = $this->home('Home a');
        $key = 'Bearer ' . $this->service->createKey(['zone_id' => $home['zone']])['key'];
        foreach ([true, true, true, false, false, true] as $minute => $occupied) {
            $now = $this->now->modify("+$minute minutes");
            $this->service->record($key, ['zone' => 'Bedroom', 'occupied' => $occupied], $now);
        }
        $rows = $this->pdo()->query("SELECT CONCAT(TIME_FORMAT(sim_time, '%H:%i'), ' ', occupied) FROM occupancy_log WHERE zone_id = {$home['zone']} ORDER BY id")->fetchAll(\PDO::FETCH_COLUMN);
        self::assertSame(['09:30 1', '09:33 0', '09:35 1'], $rows);
        $this->service->record($key, ['zone' => 'Bedroom', 'occupied' => true], $this->now->modify('+20 minutes'));
        self::assertSame('2027-01-05 09:50:40', $this->pdo()->query("SELECT sensor_seen_at FROM zones WHERE id = {$home['zone']}")->fetchColumn(), 'not silent');
        // Another source in between: the sensor's next word counts again.
        $this->pdo()->exec("INSERT INTO occupancy_log (zone_id, occupied, source, sim_time) VALUES ({$home['zone']}, 0, 'QR', '2027-01-05 09:51:00')");
        $this->service->record($key, ['zone' => 'Bedroom', 'occupied' => true], $this->now->modify('+22 minutes'));
        self::assertSame(5, (int) $this->pdo()->query("SELECT COUNT(*) FROM occupancy_log WHERE zone_id = {$home['zone']}")->fetchColumn());
    }

    /** @return array{site: int, zone: int, device: int} a place with a Bedroom and its AC */
    private function home(string $name): array
    {
        $pdo = $this->pdo();
        $pdo->exec("INSERT INTO sites (name, type) VALUES ('$name', 'HOME')");
        $site = (int) $pdo->lastInsertId();
        $pdo->exec("INSERT INTO zones (site_id, name, floor, type, qr_token) VALUES ($site, 'Bedroom', '1', 'HOME_ROOM', MD5(RAND()))");
        $zone = (int) $pdo->lastInsertId();
        $pdo->exec("INSERT INTO devices (zone_id, name, category, rated_watt) VALUES ($zone, 'AC', 'HVAC', 1000)");
        return ['site' => $site, 'zone' => $zone, 'device' => (int) $pdo->lastInsertId()];
    }

    public function testRevokeNeedsAPositiveId(): void
    {
        $this->expectException(ValidationException::class);
        $this->service->revokeKey('3', $this->now);
    }
}
