<?php
declare(strict_types=1);

namespace App\Services;

use App\Repositories\SavingsRepository;
use App\Repositories\SettingsRepository;
use App\Repositories\SimulationRepository;
use App\Simulation\SimulationEngineFactory;
use App\Simulation\ScenarioLoader;
use PDO;

/**
 * Builds the savings calculator for the API files (FR-16).
 * The automated replay runs the RuleEngine (SCRUM-26); the baseline runs NoRules.
 */
final class SavingsCalculatorFactory
{
    public static function create(PDO $pdo): SavingsCalculator
    {
        return new SavingsCalculator(
            new SimulationRepository($pdo),
            new ScenarioLoader(dirname(__DIR__, 2) . '/scenarios'),
            new SavingsRepository($pdo),
            new SettingsRepository($pdo),
            SimulationEngineFactory::rules($pdo),
        );
    }
}
