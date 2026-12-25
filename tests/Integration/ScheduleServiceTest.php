<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Models\User;
use App\Repositories\ScheduleRepository;
use App\Repositories\ClockRepository;
use App\Repositories\SiteRepository;
use App\Schedules\SunTimes;
use App\Services\ScheduleService;

/**
 * SCRUM-121: who may set a device schedule (the site's creator and the Super Admin), what a valid
 * schedule is, one schedule per device, and the list with dawn and dusk on the simulated day.
 */
final class ScheduleServiceTest extends DatabaseTestCase
{
    private User $owner;
    private User $other;
    private User $superAdmin;
    private int $ownSite;
    private int $ownLamp;

    protected function setUp(): void
    {
        $pdo = $this->pdo();
        $pdo->exec('DELETE FROM device_schedules');
        $pdo->exec("DELETE FROM devices WHERE name LIKE 'Test %'");
        $pdo->exec('DELETE FROM zones WHERE id > 5');
        $pdo->exec('DELETE FROM units WHERE site_id > 1');
        $pdo->exec('DELETE FROM floors WHERE site_id > 1');
        $pdo->exec('DELETE FROM sites WHERE id > 1');
        $pdo->exec("UPDATE sim_state SET sim_time = '2026-12-21 00:00:00' WHERE id = 1");
        $this->owner = $this->user('owner@schedules.test');
        $this->other = $this->user('other@schedules.test');
        $this->superAdmin = new User(2, 'UIU Building', 'uiu@ecosync.local', 'x', User::USER, User::ACTIVE, '2026-12-17 00:00:00'); // CR-002: the UIU account runs the UIU Space

        $sites = new SiteRepository($pdo);
        $this->ownSite = $sites->createSite('Owner flat', 'FLAT', $this->owner->id);
        $floor = $sites->createFloor($this->ownSite, 'Main floor', 1);
        $unit = $sites->createUnit($floor, 'Owner flat', 'FLAT');
        $pdo->prepare("INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) VALUES (?, ?, 'Test Balcony', '1', 'HOME_ROOM', '', MD5(RAND()))")
            ->execute([$this->ownSite, $unit]);
        $zone = (int) $pdo->lastInsertId();
        $pdo->prepare("INSERT INTO devices (zone_id, name, category, rated_watt, state) VALUES (?, 'Test Balcony lamp', 'LIGHTING', 20, 'OFF')")
            ->execute([$zone]);
        $this->ownLamp = (int) $pdo->lastInsertId();
    }

    protected function tearDown(): void
    {
        $this->pdo()->exec('DELETE FROM device_schedules');
    }

    private function user(string $email): User
    {
        $pdo = $this->pdo();
        $pdo->prepare('DELETE FROM users WHERE email = ?')->execute([$email]);
        $pdo->prepare("INSERT INTO users (full_name, email, password_hash, role, status) VALUES ('Schedule User', ?, 'x', 'USER', 'ACTIVE')")
            ->execute([$email]);
        return new User((int) $pdo->lastInsertId(), 'Schedule User', $email, 'x', User::USER, User::ACTIVE, '2026-12-17 00:00:00');
    }

    private function service(): ScheduleService
    {
        $pdo = $this->pdo();
        return new ScheduleService(
            new ScheduleRepository($pdo),
            new SunTimes(23.7978, 90.4497),
            new ClockRepository($pdo),
            new SiteRepository($pdo),
        );
    }

    private function seedDevice(string $name): int
    {
        $stmt = $this->pdo()->prepare('SELECT id FROM devices WHERE name = ?');
        $stmt->execute([$name]);
        return (int) $stmt->fetchColumn();
    }

    /** @return array<string, mixed> */
    private static function body(array $days = ['MON', 'TUE'], string $on = '18:00', string $off = '23:00'): array
    {
        return ['days' => $days, 'on_at' => $on, 'off_at' => $off];
    }

    public function testTheSiteCreatorSavesAndReplacesTheirDevicesSchedule(): void
    {
        $saved = $this->service()->save($this->ownLamp, self::body(['FRI', 'MON'], 'dusk', 'DAWN'), $this->owner);
        self::assertSame(['MON', 'FRI'], $saved['days'], 'stored in week order');
        self::assertSame(['DUSK', 'DAWN', true], [$saved['on_at'], $saved['off_at'], $saved['enabled']]);
        self::assertSame('Owner flat', $saved['site']);

        $again = $this->service()->save($this->ownLamp, self::body(['SAT'], '07:00', '08:30') + ['enabled' => false], $this->owner);
        self::assertSame($saved['id'], $again['id'], 'one schedule per device: replaced, not added');
        self::assertSame(['SAT'], $again['days']);
        self::assertFalse($again['enabled']);
        self::assertSame(1, (int) $this->pdo()->query('SELECT COUNT(*) FROM device_schedules')->fetchColumn());
    }

    public function testOnlyTheOwnerOfTheSpaceMayChangeSchedules(): void
    {
        foreach ([$this->other, $this->superAdmin] as $stranger) {
            try {
                $this->service()->save($this->ownLamp, self::body(), $stranger);
                self::fail('someone else changed the owner\'s schedule');
            } catch (NotFoundException) {
            }
        }
        $saved = $this->service()->save($this->ownLamp, self::body(), $this->owner);

        // CR-002: the UIU pilot site belongs to the UIU account.
        $lights = $this->seedDevice('Lights-301');
        try {
            $this->service()->save($lights, self::body(), $this->owner);
            self::fail('an admin changed a pilot device schedule');
        } catch (NotFoundException) {
        }
        $pilot = $this->service()->save($lights, self::body(), $this->superAdmin);

        try {
            $this->service()->delete($pilot['id'], $this->owner);
            self::fail('an admin deleted a pilot device schedule');
        } catch (NotFoundException) {
        }
        $this->service()->delete($saved['id'], $this->owner);
        self::assertNull((new ScheduleRepository($this->pdo()))->find($saved['id']));
    }

    public function testListSaysWhichSitesTheViewerMayManageAndGivesDawnAndDusk(): void
    {
        $this->service()->save($this->ownLamp, self::body(), $this->owner);
        $forOwner = $this->service()->list($this->owner);
        self::assertSame([$this->ownSite], $forOwner['can_manage_sites']);
        self::assertSame(['Test Balcony lamp'], array_column($forOwner['schedules'], 'device'));
        self::assertContains($forOwner['sun']['date'], [date('Y-m-d'), date('Y-m-d', time() - 60)], 'the real day of a home (CR-007)');
        $sun = $this->service()->list($this->superAdmin)['sun'];
        self::assertSame('2026-12-21', $sun['date'], "UIU's simulated day");
        self::assertMatchesRegularExpression('/^06:[23]\d$/', $sun['dawn']);
        self::assertMatchesRegularExpression('/^17:1\d$/', $sun['dusk']);

        self::assertSame([], $this->service()->list($this->other)['can_manage_sites']);
        self::assertContains(1, $this->service()->list($this->superAdmin)['can_manage_sites']);
        self::assertSame([], $this->service()->list($this->other, 1)['schedules'], 'site filter: none on the pilot');
        self::assertSame([], $this->service()->list($this->other, null, $this->ownLamp)['schedules'], "CR-002: not another User's schedule");
        self::assertSame([], $this->service()->list($this->superAdmin)['schedules'], 'the UIU account sees no schedule of the owner');
        self::assertSame([], $this->service()->list($this->other, null, $this->seedDevice('Lights-301'))['schedules']);
    }

    /** @return iterable<string, array{array<string, mixed>, string}> */
    public static function badBodies(): iterable
    {
        yield 'no days' => [['days' => [], 'on_at' => '18:00', 'off_at' => '23:00'], 'Choose at least one day.'];
        yield 'days not a list' => [['days' => 'MON', 'on_at' => '18:00', 'off_at' => '23:00'], 'Choose at least one day.'];
        yield 'unknown day' => [['days' => ['MONDAY'], 'on_at' => '18:00', 'off_at' => '23:00'], 'Days must be MON, TUE, WED, THU, FRI, SAT or SUN.'];
        yield 'bad on time' => [['days' => ['MON'], 'on_at' => '25:00', 'off_at' => '23:00'], 'The on time must be a time such as 18:00, or DUSK or DAWN.'];
        yield 'missing off time' => [['days' => ['MON'], 'on_at' => '18:00'], 'The off time must be a time such as 18:00, or DUSK or DAWN.'];
        yield 'same times' => [['days' => ['MON'], 'on_at' => 'DUSK', 'off_at' => 'dusk'], 'The on time and the off time must be different.'];
        yield 'enabled not a bool' => [['days' => ['MON'], 'on_at' => '18:00', 'off_at' => '23:00', 'enabled' => 'yes'], 'enabled must be true or false.'];
    }

    /** @param array<string, mixed> $body */
    #[\PHPUnit\Framework\Attributes\DataProvider('badBodies')]
    public function testABadScheduleIsRefusedWithAClearMessage(array $body, string $message): void
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage($message);
        $this->service()->save($this->ownLamp, $body, $this->owner);
    }

    public function testASafetyCriticalDeviceCannotHaveASchedule(): void
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('Server Rack is safety-critical, so it cannot have a schedule');
        $this->service()->save($this->seedDevice('Server Rack'), self::body(), $this->superAdmin);
    }

    public function testUnknownDeviceAndScheduleAre404(): void
    {
        try {
            $this->service()->save(999999, self::body(), $this->superAdmin);
            self::fail('no 404 for an unknown device');
        } catch (NotFoundException) {
        }
        $this->expectException(NotFoundException::class);
        $this->service()->delete(999999, $this->superAdmin);
    }
}
