<?php
declare(strict_types=1);

namespace App\Simulation;

use App\AppMode;
use App\Repositories\ClockRepository;
use App\Services\SpaceScope;
use DateTimeImmutable;
use PDO;
use Throwable;

/** The two clocks (CR-007) for the pages: which one a viewer sees, and the tick of an open dashboard. */
final class Clocks
{
    /** The engine whose clock the viewer's dashboard shows. */
    public static function engineFor(PDO $pdo, SpaceScope $scope): SimulationEngine
    {
        return SimulationEngineFactory::create($pdo, clock: (new ClockRepository($pdo))->forScope($scope));
    }

    /**
     * Ticks the clock the dashboard shows. For a viewer of UIU and another place the real clock too, once a minute;
     * its answer is not shown, and if it fails the building's day plays on.
     *
     * @return array<string, mixed>
     */
    public static function tick(PDO $pdo, SpaceScope $scope): array
    {
        $clocks = new ClockRepository($pdo);
        $state = self::engineFor($pdo, $scope)->tick();
        if (!AppMode::isLive() && $clocks->hasBoth($scope)
            && (string) $clocks->time(PlaceClock::real()) < (new DateTimeImmutable())->format('Y-m-d H:i:00')) {
            try {
                SimulationEngineFactory::create($pdo, clock: PlaceClock::real())->tick();
            } catch (Throwable $e) {
                error_log('EcoSync: the real clock did not tick: ' . $e->getMessage());
            }
        }
        return $state;
    }
}
