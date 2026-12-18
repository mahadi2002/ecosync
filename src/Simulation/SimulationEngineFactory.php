<?php
declare(strict_types=1);

namespace App\Simulation;

use App\Repositories\DashboardRepository;
use App\Repositories\DeviceStateRepository;
use App\Repositories\RuleEngineRepository;
use App\Repositories\SimulationRepository;
use PDO;

/** Builds the engine for the API files. Runs the RuleEngine (SCRUM-26). */
final class SimulationEngineFactory
{
    public static function create(PDO $pdo): SimulationEngine
    {
        return new SimulationEngine(
            new SimulationRepository($pdo),
            new ScenarioLoader(dirname(__DIR__, 2) . '/scenarios'),
            self::rules($pdo),
        );
    }

    public static function rules(PDO $pdo, ?\Closure $onSafetyBlocked = null): RuleEngine
    {
        return new RuleEngine(new RuleEngineRepository($pdo), new DeviceStateRepository($pdo), new DashboardRepository($pdo), $onSafetyBlocked);
    }
}
