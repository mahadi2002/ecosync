<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Exceptions\ValidationException;
use App\Models\User;
use App\Repositories\UserRepository;
use App\Services\HomeBillService;
use App\Services\SpaceScope;

/** The home bill by price steps. In this process: the HTTP tests run in another one, which coverage does not see. */
final class HomeBillServiceTest extends DatabaseTestCase
{
    private User $uiu;

    protected function setUp(): void
    {
        $this->uiu = (new UserRepository($this->pdo()))->findByEmail('uiu@ecosync.local') ?? self::fail('seed');
    }

    public function testTheHomeBill(): void
    {
        $service = HomeBillService::create($this->pdo());
        $split = $service->split('300,50,50', '0', '2');
        self::assertEqualsWithDelta(3583.65, $split['total_bdt'], 0.001);
        self::assertEqualsWithDelta([2802.45, 390.60, 390.60], array_column($split['rooms'], 'fair_bdt'), 0.001);
        $this->refused(ValidationException::class, fn () => $service->split('5,x', '0', '0'));
        $this->refused(ValidationException::class, fn () => $service->split(implode(',', array_fill(0, 21, '1')), '0', '0'));

        mt_srand(11);
        for ($i = 0; $i < 60; $i++) {
            $kwh = implode(',', array_map(static fn (): string => (string) (mt_rand(0, 4000) / 10), range(1, mt_rand(1, 6))));
            $some = $service->split($kwh, '0.5', '1.5');
            self::assertEqualsWithDelta($some['total_bdt'], array_sum(array_column($some['rooms'], 'fair_bdt')), 0.0001, $kwh);
            self::assertEqualsWithDelta($some['total_bdt'], array_sum(array_column($some['rooms'], 'by_kwh_bdt')), 0.0001, $kwh);
        }

        $pdo = $this->pdo();
        $pdo->prepare("INSERT INTO sites (name, type, created_by) VALUES ('Mess', 'FLAT', ?)")->execute([$this->uiu->id]);
        $site = (int) $pdo->lastInsertId();
        $pdo->exec("INSERT INTO zones (site_id, name, floor, type, qr_token) VALUES ($site, 'Room A', '1', 'HOME_ROOM', MD5('a'))");
        $pdo->exec('INSERT INTO devices (zone_id, name, category, rated_watt) VALUES (' . $pdo->lastInsertId() . ", 'Fan', 'FAN', 75)");
        $pdo->exec("INSERT INTO device_energy_hours (hour_start, device_id, watt_minutes) VALUES (DATE_FORMAT(NOW(), '%Y-%m-01 00:00:00'), " . $pdo->lastInsertId() . ', 6000000)');
        $home = $service->month(SpaceScope::of($this->uiu, $pdo), null)[0];
        self::assertSame(['Room A', 100.0], [$home['rooms'][0]['name'], (float) $home['kwh']]);
        self::assertNotNull($home['forecast']);
    }

    /** @param class-string<\Throwable> $with */
    private function refused(string $with, callable $do): void
    {
        try {
            $do();
        } catch (\Throwable $e) {
            self::assertInstanceOf($with, $e);
            return;
        }
        self::fail("$with expected");
    }
}
