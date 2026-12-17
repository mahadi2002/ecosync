<?php
declare(strict_types=1);

namespace App\Services;

use App\Repositories\SavingsRepository;
use App\Repositories\SettingsRepository;
use App\Repositories\SimulationRepository;
use App\Simulation\NoRules;
use App\Simulation\ScenarioLoader;
use PDO;

/**
 * Builds the savings calculator for the API files (FR-16).
 * The automated replay uses NoRules until the RuleEngine (SCRUM-26) lands, so every
 * run saves 0 kWh for now and says automation_available: false. Pass the RuleEngine here then.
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
            new NoRules(),
        );
    }
}
