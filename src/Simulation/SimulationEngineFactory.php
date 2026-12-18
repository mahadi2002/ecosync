<?php
declare(strict_types=1);

namespace App\Simulation;

use App\Repositories\AlertRepository;
use App\Repositories\DashboardRepository;
use App\Repositories\DeviceStateRepository;
use App\Repositories\RuleEngineRepository;
use App\Repositories\SettingsRepository;
use App\Repositories\SimulationRepository;
use App\Services\AlertService;
use DateTimeImmutable;
use PDO;

/** Builds the engine for the API files. Runs the RuleEngine (SCRUM-26) and raises alerts (SCRUM-33). */
final class SimulationEngineFactory
{
    public static function create(PDO $pdo): SimulationEngine
    {
        $alerts = new AlertService(new AlertRepository($pdo), new SettingsRepository($pdo));
        return new SimulationEngine(
            new SimulationRepository($pdo),
            new ScenarioLoader(dirname(__DIR__, 2) . '/scenarios'),
            self::rules($pdo, static function (int $deviceId, string $ruleName, DateTimeImmutable $simTime) use ($alerts): void {
                $alerts->safetyBlocked($deviceId, $ruleName, $simTime->format('Y-m-d H:i:s'));
            }),
            alerts: $alerts,
        );
    }

    /** The rules use the carbon and solar the scenario sets (SCRUM-89), in the tick and in the savings replay alike. */
    public static function rules(PDO $pdo, ?\Closure $onSafetyBlocked = null): RuleEngine
    {
        $levels = self::levels($pdo);
        return new RuleEngine(
            new RuleEngineRepository($pdo),
            new DeviceStateRepository($pdo),
            new DashboardRepository($pdo),
            $onSafetyBlocked,
            scenarioLevels: static fn (string $simTime): array => $levels->at($simTime),
        );
    }

    public static function levels(PDO $pdo): ScenarioLevels
    {
        return new ScenarioLevels(new SimulationRepository($pdo), new ScenarioLoader(dirname(__DIR__, 2) . '/scenarios'));
    }
}
