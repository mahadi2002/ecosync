<?php
declare(strict_types=1);

namespace Tests\Integration;

/** The home bill: the public calculator, and a home's own month. */
final class HomeBillApiTest extends HttpApiTestCase
{
    protected function setUp(): void
    {
        $this->pdo()->exec('DELETE FROM login_attempts');
        $this->startServer();
    }

    public function testThePublicSplitNeedsNoLoginAndKeepsNothing(): void
    {
        [$status, $headers, $body] = $this->call('GET', 'api/public/bill-split.php?kwh=300,50,50&common=0&load_kw=2');
        self::assertSame(200, $status);
        self::assertStringNotContainsStringIgnoringCase('Set-Cookie', $headers);
        self::assertEqualsWithDelta(3583.65, $body['data']['total_bdt'], 0.001);
        self::assertEqualsWithDelta([2802.45, 390.60, 390.60], array_column($body['data']['rooms'], 'fair_bdt'), 0.001);
        self::assertEqualsWithDelta(3583.65, array_sum(array_column($body['data']['rooms'], 'by_kwh_bdt')), 0.001);
        foreach (['', '?kwh=', '?kwh=5,x', '?kwh=-5', '?kwh=9000', '?kwh[]=5', '?kwh=' . implode(',', array_fill(0, 21, '1')), '?kwh=5&load_kw=900'] as $bad) {
            self::assertSame(400, $this->call('GET', 'api/public/bill-split.php' . $bad)[0], $bad);
        }
        self::assertSame(405, $this->call('POST', 'api/public/bill-split.php', [])[0]);
    }

    public function testAHomeSeesItsOwnMonth(): void
    {
        self::assertSame(401, $this->call('GET', 'api/home-bill.php')[0]);
        $this->addUser('home@bill.test', 'Home@Bill2026');
        $csrf = $this->logIn('home@bill.test', 'Home@Bill2026');
        self::assertSame([], $this->call('GET', 'api/home-bill.php')[2]['data']['homes']);
        $site = (int) $this->call('POST', 'api/sites.php', ['name' => 'Mess', 'type' => 'FLAT'], $csrf)[2]['data']['id'];
        $pdo = $this->pdo();
        foreach ([['Room A', 'HOME_ROOM', 300], ['Room B', 'HOME_ROOM', 50], ['Kitchen', 'COMMON', 20]] as [$name, $type, $kwh]) {
            $pdo->prepare('INSERT INTO zones (site_id, name, floor, type, qr_token) VALUES (?, ?, ?, ?, MD5(?))')->execute([$site, $name, '1', $type, $name . $site]);
            $zone = (int) $pdo->lastInsertId();
            $pdo->prepare("INSERT INTO devices (zone_id, name, category, rated_watt) VALUES (?, ?, 'OTHER', 100)")->execute([$zone, "Thing of $name"]);
            $pdo->prepare("INSERT INTO device_energy_hours (hour_start, device_id, watt_minutes) VALUES ('2026-11-05 10:00:00', ?, ?)")->execute([(int) $pdo->lastInsertId(), $kwh * 60000]);
        }
        $home = $this->call('GET', 'api/home-bill.php?month=2026-11')[2]['data']['homes'][0];
        self::assertSame(['Room A', 'Room B'], array_column($home['rooms'], 'name'), 'the kitchen is shared');
        self::assertEqualsWithDelta(370, $home['kwh'], 0.001);
        self::assertEqualsWithDelta($home['total_bdt'], array_sum(array_column($home['rooms'], 'fair_bdt')), 0.001);
        self::assertNull($home['forecast'], 'that month is over');
        self::assertSame(400, $this->call('GET', 'api/home-bill.php?month=soon')[0]);
    }

    public function testAHomeWithoutOwnRoomsOrWithOddFractionsStillAnswers(): void
    {
        $this->addUser('odd@bill.test', 'Home@Bill2026');
        $csrf = $this->logIn('odd@bill.test', 'Home@Bill2026');
        $pdo = $this->pdo();
        $place = function (string $name, array $rooms) use ($pdo, $csrf): void {
            $site = (int) $this->call('POST', 'api/sites.php', ['name' => $name, 'type' => 'HOME'], $csrf)[2]['data']['id'];
            foreach ($rooms as $i => [$type, $wattMinutes]) {
                $pdo->prepare("INSERT INTO zones (site_id, name, floor, type, qr_token) VALUES (?, ?, '1', ?, MD5(?))")->execute([$site, "Room $i", $type, "$site-$i"]);
                $pdo->prepare("INSERT INTO devices (zone_id, name, category, rated_watt) VALUES (?, 'Thing', 'OTHER', 100)")->execute([(int) $pdo->lastInsertId()]);
                $pdo->prepare("INSERT INTO device_energy_hours (hour_start, device_id, watt_minutes) VALUES ('2026-11-05 10:00:00', ?, ?)")->execute([(int) $pdo->lastInsertId(), $wattMinutes]);
            }
        };
        $place('Only a corridor', [['COMMON', 600000]]);
        $place('Thirds', [['HOME_ROOM', 6000], ['HOME_ROOM', 12000], ['HOME_ROOM', 18000], ['HOME_ROOM', 0]]); // 0.1 + 0.2 + 0.3
        $place('Empty', []);
        [$status, , $body] = $this->call('GET', 'api/home-bill.php?month=2026-11');
        self::assertSame(200, $status);
        self::assertSame(['Only a corridor', 'Thirds'], array_column($body['data']['homes'], 'name'), 'a place without rooms has no bill');
        self::assertEqualsWithDelta([48.62], array_column($body['data']['homes'][0]['rooms'], 'fair_bdt'), 0.001);
        self::assertEqualsWithDelta(0.0, $body['data']['homes'][1]['rooms'][3]['fair_bdt'], 0.001);
    }
}
