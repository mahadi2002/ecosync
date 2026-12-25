<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Exceptions\ValidationException;
use App\Models\User;
use App\Repositories\AfterHoursRepository;
use App\Repositories\SettingsRepository;
use App\Repositories\DeviceStateRepository;
use App\Repositories\SiteRepository;
use App\Repositories\SolarRepository;
use App\Repositories\ZoneRepository;
use App\Services\AfterHoursService;
use App\Services\PlacePlanService;
use App\Services\SolarReportService;
use App\Services\ZoneService;
use App\Services\SpaceScope;
use App\Energy\FlowDays;

/** What the new-user walkthrough of 25 December found (docs/testing/walkthrough-2026-12-25.md, section 2). */
final class WalkthroughFindingsTest extends DatabaseTestCase
{
    private User $owner;
    private int $site;
    private int $floor;
    private int $unit;

    protected function setUp(): void
    {
        parent::setUp();
        $this->clean();
        $pdo = $this->pdo();
        $pdo->exec("INSERT INTO users (full_name, email, password_hash, role, status) VALUES ('Walk User', 'owner@walk.test', 'x', 'USER', 'ACTIVE')");
        $this->owner = new User((int) $pdo->lastInsertId(), 'Walk User', 'owner@walk.test', 'x', User::USER, User::ACTIVE, '2026-12-22 00:00:00');
        $pdo->exec("INSERT INTO sites (name, type, created_by) VALUES ('Walk home', 'HOME', {$this->owner->id})");
        $this->site = (int) $pdo->lastInsertId();
        $pdo->exec("INSERT INTO floors (site_id, label, sort_order) VALUES ($this->site, 'Main floor', 1)");
        $this->floor = (int) $pdo->lastInsertId();
        $pdo->exec("INSERT INTO units (floor_id, site_id, name, type) VALUES ($this->floor, $this->site, 'Home', 'OTHER')");
        $this->unit = (int) $pdo->lastInsertId();
        $this->room('Bedroom');
    }

    protected function tearDown(): void
    {
        $this->clean();
        parent::tearDown();
    }

    private function clean(): void
    {
        $pdo = $this->pdo();
        $sites = "SELECT id FROM (SELECT s.id FROM sites s JOIN users u ON u.id = s.created_by WHERE u.email LIKE '%@walk.test') x";
        $pdo->exec("DELETE FROM devices WHERE zone_id IN (SELECT id FROM zones WHERE site_id IN ($sites))");
        foreach (['zones', 'units', 'floors'] as $table) {
            $pdo->exec("DELETE FROM $table WHERE site_id IN ($sites)");
        }
        $pdo->exec("DELETE FROM sites WHERE parked_for IS NOT NULL AND id IN ($sites)");
        $pdo->exec("DELETE FROM sites WHERE id IN ($sites)");
        $pdo->exec("DELETE FROM users WHERE email LIKE '%@walk.test'");
        $pdo->exec("DELETE FROM solar_radiation_hours WHERE hour_start LIKE '2031-%'");
    }

    /** @return array<string, mixed> */
    private function room(string $name, mixed $floor = 1): array
    {
        return (new ZoneService(new ZoneRepository($this->pdo())))->create(['name' => $name, 'type' => 'HOME_ROOM', 'floor' => $floor, 'site_id' => $this->site], $this->owner);
    }

    /** @return array<string, mixed> */
    private function change(string $level, ?int $keepRoom = null): array
    {
        return (new PlacePlanService($this->pdo()))->change(['site_id' => $this->site, 'level' => $level] + ($keepRoom === null ? [] : ['keep_room_id' => $keepRoom]), $this->owner);
    }

    public function testARoomTakesTheNameOfItsFloor(): void // B-6
    {
        $room = $this->room('Kitchen', 'Main floor');
        self::assertSame([$this->site, $this->floor, $this->unit, 1], [$room['site_id'], $room['floor_id'], $room['unit_id'], $room['floor']]);
        $same = (new ZoneService(new ZoneRepository($this->pdo())))->update($room['id'], ['name' => 'Kitchen', 'type' => 'HOME_ROOM', 'floor' => 'main floor'], $this->owner);
        self::assertSame([$this->unit, 1], [$same['unit_id'], $same['floor']]);
        $this->expectException(ValidationException::class);
        $this->room('Attic', 'No such floor');
    }

    public function testThePlanTellsThePriceAndTheSafetyCriticalDevices(): void // B-3, B-4
    {
        $server = $this->room('Server corner')['id'];
        $this->pdo()->exec("INSERT INTO devices (zone_id, name, category, rated_watt, safety_critical, state) VALUES ($server, 'Server', 'IT_LOAD', 300, 1, 'ON')");
        $place = (new PlacePlanService($this->pdo()))->overview($this->owner)['places'][0];
        self::assertSame(['Bedroom' => [], 'Server corner' => ['Server']], array_column($place['rooms'], 'safety', 'name'));
        self::assertStringContainsString('BDT 8.00', $place['prices']['HOME']);
        self::assertStringContainsString('BDT 13.82', $place['prices']['FLOOR']);
        self::assertStringContainsString('18.43', $place['prices']['BUILDING']);

        $bedroom = (int) $this->pdo()->query("SELECT id FROM zones WHERE site_id = $this->site AND name = 'Bedroom'")->fetchColumn();
        self::assertSame(['Server'], $this->change('ROOM', $bedroom)['set_aside']['safety']);
        self::assertSame([], $this->change('HOME')['set_aside']['safety']);
    }

    public function testAHomeIsNotAskedAboutWorkingHoursInTheEvening(): void // B-8
    {
        $hours = fn (): array => (new AfterHoursService(new AfterHoursRepository($this->pdo()), new SettingsRepository($this->pdo()), new DeviceStateRepository($this->pdo()), sites: new SiteRepository($this->pdo())))->siteSettings($this->site, $this->owner);
        self::assertSame(['06:00', '23:00', false], [$hours()['work_start'], $hours()['work_end'], $hours()['own_hours']]);
        $this->pdo()->exec("UPDATE sites SET type = 'OFFICE_FLOOR' WHERE id = $this->site");
        self::assertSame(['09:00', '18:00'], [$hours()['work_start'], $hours()['work_end']]);
    }

    public function testSolarIsEstimatedFromTheMomentItsSizeWasEntered(): void // B-11
    {
        $pdo = $this->pdo();
        $solar = new SolarRepository($pdo);
        $solar->setSolar($this->site, 2.0, null);
        $since = (string) $pdo->query("SELECT solar_since FROM sites WHERE id = $this->site")->fetchColumn();
        self::assertEqualsWithDelta(time(), strtotime($since), 120);
        $solar->setSolar($this->site, 3.0, 5.0);
        self::assertSame($since, $pdo->query("SELECT solar_since FROM sites WHERE id = $this->site")->fetchColumn(), 'another size keeps the start');

        $pdo->exec("UPDATE sites SET solar_since = '2031-03-01 11:30:00' WHERE id = $this->site");
        foreach (['10', '11', '12'] as $hour) {
            $pdo->exec("INSERT INTO solar_radiation_hours (hour_start, w_m2, minutes, source) SELECT '2031-03-01 $hour:00:00', 500, 60, source FROM (SELECT 'SCENARIO' AS source) x");
        }
        $kwh = function () use ($pdo): float {
            $scope = SpaceScope::everything();
            $sites = (new SolarReportService(new SolarRepository($pdo, $scope), FlowDays::create($pdo, $scope)))->period('2031-03-01 00:00:00', '2031-03-01 23:59:59', 0.55)['sites'];
            return array_column($sites, 'solar_kwh', 'site_id')[$this->site];
        };
        $from1130 = $kwh();
        $pdo->exec("UPDATE sites SET solar_since = NULL WHERE id = $this->site");
        self::assertEqualsWithDelta($kwh() / 2, $from1130, 0.002, 'half of 11:00 and all of 12:00, of three hours');

        $solar->setSolar($this->site, null, null);
        self::assertNull($pdo->query("SELECT solar_since FROM sites WHERE id = $this->site")->fetchColumn());
    }
}
