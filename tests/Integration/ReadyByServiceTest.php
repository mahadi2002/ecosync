<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Charging\ReadyByRunner;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Models\User;
use App\Repositories\UserRepository;
use App\Services\ChargeJobService;
use App\Services\PowerCutService;
use App\Services\SpaceScope;
use App\Simulation\PlaceClock;
use App\Simulation\SimulationEngineFactory;

/** "Ready by" requests on the UIU weekday. In this process: the HTTP tests run in another one, which coverage does not see. */
final class ReadyByServiceTest extends DatabaseTestCase
{
    private User $uiu;

    protected function setUp(): void
    {
        $this->uiu = (new UserRepository($this->pdo()))->findByEmail('uiu@ecosync.local') ?? self::fail('seed');
        $this->pdo()->exec("UPDATE devices SET state = 'ON', override_until = NULL");
        $this->pdo()->exec('DELETE FROM charge_jobs');
        $this->pdo()->exec('UPDATE sites SET power_cut_since = NULL');
        $this->play('reset');
    }

    private function play(string|int $what): void
    {
        $engine = SimulationEngineFactory::create($this->pdo(), false, PlaceClock::uiu(false));
        if (is_string($what)) {
            $engine->reset();
            return;
        }
        for (; $what > 0; $what -= 240) {
            $engine->step(min(240, $what));
        }
    }

    private function state(int $id): string
    {
        return (string) $this->pdo()->query("SELECT state FROM devices WHERE id = $id")->fetchColumn();
    }

    public function testReadyBy(): void
    {
        $this->play(16 * 60);
        $service = ChargeJobService::create($this->pdo());
        $scope = SpaceScope::of($this->uiu, $this->pdo());
        $service->set($this->uiu, 13, 20, '21:00');
        $this->play(105);
        self::assertSame('PAUSED', $this->state(13));
        $this->play(90);
        self::assertSame('ON', $this->state(13), 'no slack left at 19:15');
        self::assertTrue($service->list($this->uiu, $scope)[0]['job']['must_run']);
        $this->play(105);
        $job = $service->list($this->uiu, $scope)[0]['job'];
        self::assertSame('DONE', $job['status']);
        self::assertEqualsWithDelta(20.4, $job['delivered_kwh'], 0.05);
        self::assertGreaterThan($job['carbon']['kg'], $job['carbon']['kg_at_once']);
        self::assertSame('OFF', $this->state(13));
        $this->play(15);
        self::assertSame(['ENDED', false], [$service->list($this->uiu, $scope)[0]['job']['status'], $this->state(13) === 'OFF'], 'the charger is given back');

        $service->set($this->uiu, 13, 2.5, '22:00');
        ReadyByRunner::create($this->pdo(), PlaceClock::uiu(false))->endForReset('2026-12-21 21:15:00');
        self::assertNull($service->list($this->uiu, $scope)[0]['job']);
        $service->set($this->uiu, 13, 2.5, '22:00');
        $service->cancel($this->uiu, 13);
        self::assertNull($service->list($this->uiu, $scope)[0]['job']);
        $this->refused(ValidationException::class, fn () => $service->set($this->uiu, 13, 'much', '22:00'));
        $this->refused(ValidationException::class, fn () => $service->set($this->uiu, 13, 5, 'late'));
        $this->refused(ValidationException::class, fn () => $service->set($this->uiu, 13, 100, '22:00'));
        $this->refused(NotFoundException::class, fn () => $service->set($this->uiu, 6, 5, '22:00'));
    }

    public function testARequestBeforeTheCarComesIsComparedFromItsArrival(): void
    {
        $this->play(14 * 60 + 30); // the car comes at 16:00
        $service = ChargeJobService::create($this->pdo());
        $service->set($this->uiu, 13, 20, '21:00');
        $this->play(6 * 60 + 30);
        $job = $service->list($this->uiu, SpaceScope::of($this->uiu, $this->pdo()))[0]['job'];
        self::assertSame('DONE', $job['status']);
        self::assertGreaterThan($job['carbon']['kg'], $job['carbon']['kg_at_once'], 'the clean hours before the car came do not count');
    }

    public function testADoneChargerIsGivenBackByAResetAndAMissedCarIsSaid(): void
    {
        $this->play(16 * 60);
        $service = ChargeJobService::create($this->pdo());
        $service->set($this->uiu, 13, 1, '21:00');
        $this->play(30);
        self::assertSame('OFF', $this->state(13));
        ReadyByRunner::create($this->pdo(), PlaceClock::uiu(false))->endForReset('2026-12-21 16:30:00');
        self::assertSame('ON', $this->state(13));

        $service->set($this->uiu, 13, 3, '17:30');
        $this->pdo()->exec("UPDATE devices SET state = 'OFF', override_until = '2026-12-21 23:00:00' WHERE id = 13"); // somebody pulled the plug
        $this->play(60);
        self::assertSame('MISSED', $service->list($this->uiu, SpaceScope::of($this->uiu, $this->pdo()))[0]['job']['status']);
    }

    public function testAPowerCutHoldsTheRequestAndItGoesOnWhenTheGridIsBack(): void
    {
        $this->play(18 * 60);
        $service = ChargeJobService::create($this->pdo());
        $scope = SpaceScope::of($this->uiu, $this->pdo());
        $cuts = PowerCutService::create($this->pdo());
        $service->set($this->uiu, 13, 10, '20:00');
        $this->play(30); // no time left: it charges although carbon is high
        self::assertSame('ON', $this->state(13));
        $cuts->start($this->uiu, 1);
        $log = fn (): int => (int) $this->pdo()->query('SELECT COUNT(*) FROM device_state_log WHERE device_id = 13')->fetchColumn();
        $before = $log();
        $this->play(30);
        self::assertSame('OFF', $this->state(13), 'the cut switched it off, although its time is short');
        self::assertSame($before, $log(), 'and it is not switched on and off every minute');
        self::assertTrue($service->list($this->uiu, $scope)[0]['job']['no_grid']);
        $cuts->end($this->uiu, 1);
        $this->play(15);
        self::assertSame('ON', $this->state(13));
    }

    public function testAnOwnSwitchOffRuleOnlyPausesTheChargerWhileThereIsTime(): void
    {
        $this->play(16 * 60);
        $this->pdo()->exec('UPDATE rules SET enabled = 0');
        $this->pdo()->exec("INSERT INTO rules (name, condition_key, action_key, priority, grace_minutes, enabled, target_device_id) VALUES ('Charger off', 'ALWAYS', 'TURN_OFF', 1, 0, 1, 13)");
        try {
            ChargeJobService::create($this->pdo())->set($this->uiu, 13, 10, '19:00');
            $this->play(30);
            self::assertSame('PAUSED', $this->state(13));
            $this->play(75);
            self::assertSame('ON', $this->state(13), 'the time is short: the request wins');
        } finally {
            $this->pdo()->exec("DELETE FROM rules WHERE name = 'Charger off'");
            $this->pdo()->exec('UPDATE rules SET enabled = 1');
        }
    }

    public function testCancellingGivesTheChargerBackAsItWas(): void
    {
        $this->play(16 * 60);
        $this->pdo()->exec("UPDATE devices SET state = 'OFF' WHERE id = 13");
        $service = ChargeJobService::create($this->pdo());
        $service->set($this->uiu, 13, 5, '21:00');
        $this->play(15);
        self::assertSame('ON', $this->state(13));
        $service->set($this->uiu, 13, 8, '21:00'); // a changed request still knows that the charger was off
        $service->cancel($this->uiu, 13);
        self::assertSame('OFF', $this->state(13));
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
