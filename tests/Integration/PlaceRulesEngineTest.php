<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Models\User;
use App\Repositories\DeviceStateRepository;
use App\Repositories\UserRepository;
use App\Services\PlaceRuleService;
use App\Simulation\RuleEngine;
use App\Simulation\SimulationEngineFactory;
use DateTimeImmutable;

/** Own rules in the engine: they act on their own place only, at their times, on their target. */
final class PlaceRulesEngineTest extends DatabaseTestCase
{
    private User $owner;
    private int $home;
    private int $room;
    private int $tv;

    protected function tearDown(): void
    {
        $this->clean();
        parent::tearDown();
    }

    private function clean(): void
    {
        $this->pdo()->exec('DELETE d FROM devices d JOIN zones z ON z.id = d.zone_id WHERE z.site_id > 1');
        $this->pdo()->exec('DELETE FROM zones WHERE site_id > 1');
        $this->pdo()->exec('DELETE FROM sites WHERE id > 1');
    }

    protected function setUp(): void
    {
        $this->clean();
        $this->pdo()->exec("DELETE FROM users WHERE email = 'own-rules@test.test'");
        $this->pdo()->exec("INSERT INTO users (full_name, email, password_hash, role, status) VALUES ('Own Rules', 'own-rules@test.test', 'x', 'USER', 'ACTIVE')");
        $this->owner = (new UserRepository($this->pdo()))->findByEmail('own-rules@test.test') ?? self::fail('user');
        $this->pdo()->exec("INSERT INTO sites (name, type, created_by) VALUES ('Own home', 'HOME', {$this->owner->id})");
        $this->home = (int) $this->pdo()->lastInsertId();
        $this->pdo()->exec("INSERT INTO zones (name, floor, type, qr_token, site_id) VALUES ('Own room', '1', 'HOME_ROOM', MD5(RAND()), {$this->home})");
        $this->room = (int) $this->pdo()->lastInsertId();
        $this->pdo()->exec("INSERT INTO devices (zone_id, name, category, rated_watt, state) VALUES ({$this->room}, 'Own TV', 'ENTERTAINMENT', 90, 'ON'), ({$this->room}, 'Own fan', 'FAN', 75, 'ON'), ({$this->room}, 'Own charger', 'EV_CHARGER', 3000, 'ON')");
        $this->tv = (int) $this->pdo()->query("SELECT id FROM devices WHERE name = 'Own TV'")->fetchColumn();
        $this->pdo()->exec("UPDATE devices SET state = 'ON', override_until = NULL");
    }

    /** @param array<string, mixed> $rule */
    private function add(array $rule): void
    {
        PlaceRuleService::create($this->pdo())->add($rule + ['site_id' => $this->home, 'name' => 'Rule ' . uniqid(), 'priority' => 50, 'condition_key' => 'ALWAYS', 'from_time' => '22:00', 'to_time' => '06:00'], $this->owner);
    }

    /** @return list<string> "device to" of what the rules did in the home */
    private function run_(string $time, bool $everyPlace = true): array
    {
        $done = SimulationEngineFactory::rules($this->pdo(), allPlaces: $everyPlace)->run(new DateTimeImmutable("2026-12-21 $time:00"));
        return array_values(array_map(static fn (array $d): string => "{$d['device']} {$d['to']}", array_filter($done, static fn (array $d): bool => str_starts_with($d['device'], 'Own '))));
    }

    private function state(string $name): string
    {
        return (string) $this->pdo()->query("SELECT state FROM devices WHERE name = '$name'")->fetchColumn();
    }

    public function testTheTimesOfADay(): void
    {
        self::assertTrue(RuleEngine::isTime(null, null, '12:00'));
        self::assertSame([true, true, false, false], array_map(static fn (string $t): bool => RuleEngine::isTime('22:00', '06:00', $t), ['22:00', '05:59', '06:00', '21:59']));
        self::assertSame([true, false, false], array_map(static fn (string $t): bool => RuleEngine::isTime('09:00', '17:00', $t), ['09:00', '17:00', '08:59']));
    }

    public function testARuleKeepsToItsTimeItsTargetAndItsPlace(): void
    {
        $uiuTv = $this->pdo()->query("SELECT COUNT(*) FROM devices d JOIN zones z ON z.id = d.zone_id WHERE z.site_id = 1 AND d.state <> 'ON'")->fetchColumn();
        $this->add(['action_key' => 'TURN_OFF', 'target_device_id' => $this->tv]);
        self::assertSame([], $this->run_('21:59'));
        self::assertSame([], $this->run_('23:00', false), 'the savings comparison is about the UIU building');
        self::assertSame(['Own TV OFF'], $this->run_('23:00'));
        self::assertSame('ON', $this->state('Own fan'));
        $reason = $this->pdo()->query("SELECT reason FROM device_state_log WHERE device_id = {$this->tv} ORDER BY id DESC LIMIT 1")->fetchColumn();
        self::assertSame('it was between 22:00 and 06:00', $reason);
        self::assertSame($uiuTv, $this->pdo()->query("SELECT COUNT(*) FROM devices d JOIN zones z ON z.id = d.zone_id WHERE z.site_id = 1 AND d.state <> 'ON' AND d.category NOT IN ('LIGHTING','HVAC','EV_CHARGER')")->fetchColumn());
    }

    public function testPausedByTheOwnerNothingRuns(): void
    {
        $this->add(['action_key' => 'TURN_OFF', 'target_category' => 'FAN']);
        $this->pdo()->exec("UPDATE sites SET auto_rules = 0 WHERE id = {$this->home}");
        self::assertSame([], $this->run_('23:00'));
        $this->pdo()->exec("UPDATE sites SET auto_rules = 1 WHERE id = {$this->home}");
        self::assertSame(['Own fan OFF'], $this->run_('23:00'));
    }

    public function testAnEmptyRoomAndAChargerThatIsPaused(): void
    {
        $this->add(['action_key' => 'TURN_OFF', 'target_category' => 'EV_CHARGER', 'condition_key' => 'ZONE_EMPTY', 'grace_minutes' => 10, 'zone_id' => $this->room, 'from_time' => null, 'to_time' => null]);
        $this->pdo()->exec("INSERT INTO occupancy_log (zone_id, occupied, sim_time, source) VALUES ({$this->room}, 0, '2026-12-21 12:00:00', 'SENSOR')");
        self::assertSame([], $this->run_('12:09'));
        self::assertSame(['Own charger PAUSED'], $this->run_('12:10'));
        self::assertSame([], $this->run_('12:20'), 'nothing more to do');
    }

    public function testSwitchingOnNeverUndoesAPerson(): void
    {
        $this->pdo()->exec("UPDATE devices SET state = 'OFF' WHERE id = {$this->tv}");
        $this->add(['action_key' => 'TURN_ON', 'target_device_id' => $this->tv]);
        self::assertSame(['Own TV ON'], $this->run_('23:00'));
        (new DeviceStateRepository($this->pdo()))->changeState($this->tv, 'ON', 'OFF', 'MANUAL', $this->owner->id, 0, false);
        self::assertSame([], $this->run_('23:01'));
    }
}
