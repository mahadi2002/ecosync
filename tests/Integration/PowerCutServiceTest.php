<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Exceptions\ConflictException;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Models\User;
use App\Repositories\DeviceStateRepository;
use App\Repositories\StateChangeListener;
use App\Repositories\UserRepository;
use App\Services\PowerCutService;
use App\Services\SpaceScope;
use App\Simulation\PlaceClock;
use App\Simulation\SimulationEngineFactory;

/** The power-cut drill. In this process: the HTTP tests run in another one, which coverage does not see. */
final class PowerCutServiceTest extends DatabaseTestCase
{
    private User $uiu;

    protected function setUp(): void
    {
        $this->uiu = (new UserRepository($this->pdo()))->findByEmail('uiu@ecosync.local') ?? self::fail('seed');
        $this->pdo()->exec("UPDATE devices SET state = 'ON', override_until = NULL, in_power_cut = NULL");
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

    public function testAPowerCutFromStartToEnd(): void
    {
        $this->play(14 * 60 + 30);
        $service = PowerCutService::create($this->pdo(), PlaceClock::uiu(false));
        $plan = $service->plans(SpaceScope::of($this->uiu, $this->pdo()))[0];
        self::assertNull($plan['since']);
        self::assertGreaterThan($plan['kept_only']['kw'], $plan['everything_on']['kw']);

        $cut = $service->start($this->uiu, 1);
        self::assertSame($plan['kept_only'], $cut['kept_only'], 'as promised before');
        self::assertSame(['OFF', 'ON'], [$this->state(1), $this->state(9)]);
        $this->pdo()->exec("UPDATE devices SET state = 'ON', override_until = NULL WHERE id = 1");
        self::assertSame(['AC-301'], array_column($service->keepShedding('2026-12-21 14:45:00'), 'device'));
        $this->play(60);
        $row = $this->pdo()->query("SELECT SUM(import_w) AS bought, SUM(grid_down) AS minutes, SUM(unserved_w) AS unserved FROM site_energy_minutes WHERE site_id = 1 AND minute_at > '2026-12-21 14:30:00'")->fetch();
        self::assertSame([0.0, 60, 0.0], [(float) $row['bought'], (int) $row['minutes'], (float) $row['unserved']]);

        self::assertNull($service->end($this->uiu, 1)['since']);
        self::assertSame('ON', $this->state(1));
        $this->refused(ConflictException::class, fn () => $service->end($this->uiu, 1));
        $service->start($this->uiu, 1);
        $service->endForReset();
        self::assertSame('ON', $this->state(1));
    }

    public function testAPersonsChoiceWinsDuringTheCut(): void
    {
        $this->play(14 * 60 + 30);
        $service = PowerCutService::create($this->pdo(), PlaceClock::uiu(false));
        $kept = $service->start($this->uiu, 1)['kept_only']['kw'];
        self::assertSame('OFF', $this->state(1));
        (new DeviceStateRepository($this->pdo()))->changeState(1, 'OFF', 'ON', 'MANUAL', $this->uiu->id, 60, false);
        $this->play(15);
        self::assertSame('ON', $this->state(1), 'switched on by hand during the cut');
        $plan = $service->plans(SpaceScope::of($this->uiu, $this->pdo()), $this->uiu)[0];
        self::assertGreaterThan($kept, $plan['kept_only']['kw'], 'the time left counts it');
        self::assertTrue($plan['can_manage']);
        $service->end($this->uiu, 1);
        $service->start($this->uiu, 1);
        self::assertSame('OFF', $this->state(1), 'the next cut starts afresh');
        self::assertFalse($service->plans(SpaceScope::of($this->uiu, $this->pdo()))[0]['can_manage']);
    }

    public function testAPausedChargerStaysPaused(): void
    {
        $this->pdo()->exec("UPDATE devices SET state = 'PAUSED' WHERE id = 13");
        $service = PowerCutService::create($this->pdo());
        $service->start($this->uiu, 1);
        self::assertSame('PAUSED', $this->state(13));
        $service->end($this->uiu, 1);
        self::assertSame('PAUSED', $this->state(13), 'it does not start to charge when the grid is back');
    }

    public function testManyChangesAreSavedTogetherOrNotAtAll(): void
    {
        $heard = new class implements StateChangeListener {
            /** @var list<string> */
            public array $changes = [];

            public function stateChanged(int $deviceId, string $state): void
            {
                $this->changes[] = "$deviceId $state";
            }
        };
        $devices = new DeviceStateRepository($this->pdo(), $heard);
        $off = static fn (int $id): bool => $devices->changeState($id, 'ON', 'OFF', 'MANUAL', null, 0, false);
        $this->refused(ConflictException::class, fn () => $devices->together(static function () use ($off): void {
            $off(1);
            throw new ConflictException('half way');
        }));
        self::assertSame(['ON', []], [$this->state(1), $heard->changes]);
        $devices->together(static function () use ($off, $heard): void {
            $off(1);
            $off(2);
            self::assertSame([], $heard->changes, 'real devices switch only after the commit');
        });
        self::assertSame(['1 OFF', '2 OFF'], $heard->changes);
        $devices->changeState(1, 'OFF', 'ON', 'MANUAL', null, 0, false);
        self::assertCount(3, $heard->changes, 'and a single change works as before');
    }

    public function testWhatTheOwnerMayChoose(): void
    {
        $service = PowerCutService::create($this->pdo());
        self::assertSame(['device_id' => 1, 'in_power_cut' => 'KEEP'], $service->choose($this->uiu, 1, 'KEEP'));
        $service->start($this->uiu, 1);
        self::assertSame('ON', $this->state(1), 'the owner keeps this AC');
        $this->refused(ConflictException::class, fn () => $service->start($this->uiu, 1));
        $this->refused(ConflictException::class, fn () => $service->choose($this->uiu, 9, 'SHED'));
        $this->refused(ValidationException::class, fn () => $service->choose($this->uiu, '1', 'KEEP'));
        $this->refused(NotFoundException::class, fn () => $service->choose($this->uiu, 999, 'KEEP'));
        $this->refused(NotFoundException::class, fn () => $service->start($this->uiu, 999));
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
