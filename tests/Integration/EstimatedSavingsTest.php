<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Exceptions\ValidationException;
use App\Repositories\DeviceStateRepository;
use App\Services\DeviceToggleService;
use App\Services\EstimatedSavingsService;
use App\Services\SpaceScope;

/** The estimated savings of a place without a comparison, from the real switch history. */
final class EstimatedSavingsTest extends DatabaseTestCase
{
    private int $site;
    private int $zone;

    protected function setUp(): void
    {
        [$this->site, $this->zone] = $this->place('Flat', 'FLAT');
    }

    public function testSwitchOffsAreCountedByWhatDidThem(): void
    {
        $light = $this->device('Light', 'LIGHTING', 100);
        $this->switched($light, '2026-11-03 10:00:00', 'ON', 'MANUAL');
        $this->switched($light, '2026-11-03 12:00:00', 'OFF', 'RULE');           // 0.1 kWh
        $this->switched($light, '2026-11-03 18:00:00', 'ON', 'MANUAL');
        $this->switched($light, '2026-11-03 19:00:00', 'OFF', 'MANUAL', DeviceToggleService::EVERYONE_LEFT); // 0.05 kWh
        $this->switched($light, '2026-11-03 19:30:00', 'ON', 'MANUAL');
        $this->switched($light, '2026-11-03 20:00:00', 'OFF', 'MANUAL');         // a person: nothing
        $ac = $this->device('AC', 'HVAC', 1000, 26.0);
        $this->switched($ac, '2026-10-31 23:00:00', 'ON', 'MANUAL');             // the month before
        $this->switched($ac, '2026-11-01 09:00:00', 'OFF', 'SCHEDULE');          // 0.88 kWh at 26 °C

        $all = $this->month('2026-11');
        $place = $all['places'][0];
        self::assertSame(['SCHEDULE', 'RULE', 'EVERYONE_LEFT'], array_column($place['by'], 'by'), 'most first');
        self::assertEqualsWithDelta([0.88, 0.1, 0.05], array_column($place['by'], 'kwh'), 0.0001);
        self::assertEqualsWithDelta(1.03, $place['kwh'], 0.0001);
        self::assertEqualsWithDelta(1.03 * 8, $place['bdt'], 0.011, 'the average home price');
        self::assertEqualsWithDelta(1.03 * 0.55, $all['totals']['co2_kg'], 0.001);
        self::assertSame(3, $all['totals']['switch_offs']);
        self::assertSame(0, $this->month('2026-10')['totals']['switch_offs'], 'the switch-off belongs to its own month');
    }

    public function testChargersAndFridgesCatchUpSoTheyAreLeftOut(): void
    {
        foreach (['EV_CHARGER', 'REFRIGERATION'] as $category) {
            $id = $this->device($category, $category, 2000);
            $this->switched($id, '2026-11-03 10:00:00', 'ON', 'MANUAL');
            $this->switched($id, '2026-11-03 11:00:00', 'OFF', 'RULE');
        }
        self::assertSame(0, $this->month('2026-11')['totals']['switch_offs']);
    }

    public function testAnOfficePaysItsPeakPrice(): void
    {
        [$this->site, $this->zone] = $this->place('Office', 'OFFICE_FLOOR');
        $id = $this->device('Light', 'LIGHTING', 1000);
        $this->switched($id, '2026-11-03 10:00:00', 'ON', 'MANUAL');
        $this->switched($id, '2026-11-03 16:30:00', 'OFF', 'RULE');
        $price = $this->pdo()->query("SELECT off_peak_bdt, peak_bdt FROM tariffs WHERE place_type = 'OFFICE_FLOOR'")->fetch();
        self::assertEqualsWithDelta(((float) $price['off_peak_bdt'] + (float) $price['peak_bdt']) / 2, $this->month('2026-11')['totals']['bdt'], 0.011);
    }

    public function testARealSwitchCountsUpToNow(): void
    {
        $id = $this->device('Fan', 'FAN', 75, null, 'ON');
        self::assertTrue((new DeviceStateRepository($this->pdo()))->changeState($id, 'ON', 'OFF', 'SCHEDULE', null, null, false));
        self::assertNotNull($this->pdo()->query("SELECT sim_time FROM device_state_log WHERE device_id = $id")->fetchColumn(), 'the time of the place is in the history');
        self::assertLessThan(0.076, $this->month(null)['totals']['kwh'], 'the hour ahead is not counted yet');
    }

    public function testOnlyTheViewersPlacesAndNeverTheUiuBuilding(): void
    {
        self::assertSame([], EstimatedSavingsService::create($this->pdo(), SpaceScope::sites([]))->month(null)['places']);
        $all = EstimatedSavingsService::create($this->pdo(), SpaceScope::everything())->month('2026-11')['places'];
        self::assertContains($this->site, array_column($all, 'site_id'));
        $uiu = (int) $this->pdo()->query('SELECT MIN(id) FROM sites')->fetchColumn();
        self::assertNotContains($uiu, array_column($all, 'site_id'));
        $this->expectException(ValidationException::class);
        $this->month('soon');
    }

    /** @return array<string, mixed> */
    private function month(?string $month): array
    {
        return EstimatedSavingsService::create($this->pdo(), SpaceScope::sites([$this->site]))->month($month);
    }

    /** @return array{0: int, 1: int} */
    private function place(string $name, string $type): array
    {
        $this->pdo()->prepare('INSERT INTO sites (name, type) VALUES (?, ?)')->execute([$name, $type]);
        $site = (int) $this->pdo()->lastInsertId();
        $this->pdo()->prepare("INSERT INTO zones (site_id, name, floor, type, qr_token) VALUES (?, 'Room', '1', 'HOME_ROOM', MD5(?))")->execute([$site, "saved-$site"]);
        return [$site, (int) $this->pdo()->lastInsertId()];
    }

    private function device(string $name, string $category, int $watts, ?float $setpoint = null, string $state = 'OFF'): int
    {
        $this->pdo()->prepare('INSERT INTO devices (zone_id, name, category, rated_watt, setpoint_c, state) VALUES (?, ?, ?, ?, ?, ?)')
            ->execute([$this->zone, $name, $category, $watts, $setpoint, $state]);
        return (int) $this->pdo()->lastInsertId();
    }

    private function switched(int $device, string $at, string $to, string $source, ?string $reason = null): void
    {
        $this->pdo()->prepare('INSERT INTO device_state_log (device_id, from_state, to_state, source, sim_time, reason) VALUES (?, ?, ?, ?, ?, ?)')
            ->execute([$device, $to === 'ON' ? 'OFF' : 'ON', $to, $source, $at, $reason]);
    }
}
