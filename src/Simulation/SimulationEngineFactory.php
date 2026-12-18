<?php
declare(strict_types=1);

namespace App\Simulation;

use App\Repositories\AlertRepository;
use App\Repositories\SettingsRepository;
use App\Repositories\SimulationRepository;
use App\Services\AlertService;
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
            alerts: new AlertService(new AlertRepository($pdo), new SettingsRepository($pdo)),
        );
    }
}
