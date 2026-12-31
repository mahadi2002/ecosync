<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Simulation\PlaceClock;
use App\Simulation\SimulationEngineFactory;

/** A charger that a rule resumes after the car has left, or on the day after an evening stop, must draw nothing. */
final class GhostChargingTest extends DatabaseTestCase
{
    private function play(int $minutes): void
    {
        $engine = SimulationEngineFactory::create($this->pdo(), false, PlaceClock::uiu(false));
        for (; $minutes > 0; $minutes -= 240) {
            $engine->step(min(240, $minutes));
        }
    }

    private function kwh(string $when): float
    {
        return round((float) $this->pdo()->query("SELECT COALESCE(SUM(watts), 0) / 60000 FROM energy_readings WHERE device_id = 13 AND TIME(sim_time) $when")->fetchColumn(), 2);
    }

    public function testNoCarNoCharging(): void
    {
        $engine = SimulationEngineFactory::create($this->pdo(), false, PlaceClock::uiu(false));
        $engine->reset();
        $this->play(1439);
        self::assertGreaterThan(6.0, $this->kwh("BETWEEN '16:00:00' AND '21:00:00'"), 'a car charged in the afternoon');
        self::assertSame(0.0, $this->kwh("> '21:00:00'"), 'it left at 21:00; the peak rule lets the charger go at 23:00');

        $engine->reset();
        $this->play(18 * 60 + 30); // stopped while the charger is paused, as in a rehearsal
        $engine->reset();
        $this->play(15 * 60);
        self::assertSame(0.0, $this->kwh("< '16:00:00'"), 'the next day starts without a car');
    }
}
