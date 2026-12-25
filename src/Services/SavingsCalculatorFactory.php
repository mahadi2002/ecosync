<?php
declare(strict_types=1);

namespace App\Services;

use App\Energy\Prices;
use App\Exceptions\ValidationException;
use App\Repositories\RuleRepository;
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
            Prices::create($pdo),
            SimulationEngineFactory::rules($pdo),
        );
    }

    /** A sanity limit on one what-if (SCRUM-83). The planner sends every enabled rule, so it must stay above what an operator adds. */
    public const WHAT_IF_MAX_RULES = 100;

    /**
     * A calculator whose rules-on replay runs only $ruleIds, enabled or not (SCRUM-83).
     *
     * @throws ValidationException 400 unless $ruleIds is a list of 0 to 100 ids of existing rules
     */
    public static function whatIf(PDO $pdo, mixed $ruleIds): SavingsCalculator
    {
        if (!is_array($ruleIds) || !array_is_list($ruleIds) || count($ruleIds) > self::WHAT_IF_MAX_RULES) {
            throw new ValidationException('rule_ids must be a list of at most ' . self::WHAT_IF_MAX_RULES . ' rule ids');
        }
        $ids = [];
        foreach ($ruleIds as $id) {
            if (!is_int($id) || $id < 1) {
                throw new ValidationException('rule_ids must hold whole numbers');
            }
            $ids[$id] = $id;
        }
        $rules = new RuleRepository($pdo);
        foreach ($ids as $id) {
            if ($rules->findById($id) === null) {
                throw new ValidationException("There is no rule with id $id");
            }
        }
        return new SavingsCalculator(
            new SimulationRepository($pdo),
            new ScenarioLoader(dirname(__DIR__, 2) . '/scenarios'),
            new SavingsRepository($pdo),
            new SettingsRepository($pdo),
            Prices::create($pdo),
            SimulationEngineFactory::rules($pdo, onlyRuleIds: array_values($ids)),
        );
    }
}
