<?php
declare(strict_types=1);

namespace App\Simulation;

use App\Repositories\SimulationRepository;
use PDO;

/** Builds the engine for the API files. Swap NoRules for the RuleEngine when SCRUM-26 lands. */
final class SimulationEngineFactory
{
    public static function create(PDO $pdo): SimulationEngine
    {
        return new SimulationEngine(
            new SimulationRepository($pdo),
            new ScenarioLoader(dirname(__DIR__, 2) . '/scenarios'),
            new NoRules(),
        );
    }
}
