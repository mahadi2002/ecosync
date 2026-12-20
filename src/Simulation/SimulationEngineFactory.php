<?php
declare(strict_types=1);

namespace App\Simulation;

use App\AppMode;
use App\Devices\DeviceDrivers;
use App\Repositories\AlertRepository;
use App\Repositories\DashboardRepository;
use App\Repositories\DeviceStateRepository;
use App\Repositories\RuleEngineRepository;
use App\Repositories\ScheduleRepository;
use App\Repositories\SettingsRepository;
use App\Repositories\SimulationRepository;
use App\Repositories\AfterHoursRepository;
use App\Services\AfterHoursService;
use App\Schedules\ScheduleRunner;
use App\Schedules\ScheduleWindow;
use App\Schedules\SunTimes;
use App\Services\AlertService;
use DateTimeImmutable;
use PDO;

/**
 * Builds the engine for the API files and the live tick. Each tick runs the device schedules
 * (SCRUM-121) and then the RuleEngine (SCRUM-26), and raises alerts (SCRUM-33).
 */
final class SimulationEngineFactory
{
    /** $live: null reads APP_MODE from .env (CR-001); tests pass it. */
    public static function create(PDO $pdo, ?bool $live = null): SimulationEngine
    {
        $alerts = new AlertService(new AlertRepository($pdo), self::afterHours($pdo));
        $schedules = self::schedules($pdo);
        $rules = self::rules(
            $pdo,
            static function (int $deviceId, string $ruleName, DateTimeImmutable $simTime) use ($alerts): void {
                $alerts->safetyBlocked($deviceId, $ruleName, $simTime->format('Y-m-d H:i:s'));
            },
            true,
            ownedElsewhere: static fn (string $now): array => $schedules->ownedAt($now),
        );
        return new SimulationEngine(
            new SimulationRepository($pdo),
            new ScenarioLoader(dirname(__DIR__, 2) . '/scenarios'),
            new SchedulesThenRules($schedules, $rules),
            alerts: $alerts,
            live: $live ?? AppMode::isLive(),
        );
    }

    /**
     * The rules use the carbon and solar the scenario sets (SCRUM-89), in the tick and in the savings replay alike.
     * $drive: also switch real devices (SCRUM-93). Only the live tick does; the savings replay stays simulated.
     */
    /**
     * @param list<int>|null $onlyRuleIds SCRUM-83 what-if: run exactly these rules
     * @param (\Closure(string): list<int>)|null $ownedElsewhere devices the rules skip (those a schedule owns, SCRUM-121)
     */
    public static function rules(
        PDO $pdo,
        ?\Closure $onSafetyBlocked = null,
        bool $drive = false,
        ?array $onlyRuleIds = null,
        ?\Closure $ownedElsewhere = null,
    ): RuleEngine {
        $levels = self::levels($pdo);
        return new RuleEngine(
            new RuleEngineRepository($pdo, $onlyRuleIds),
            new DeviceStateRepository($pdo, $drive ? DeviceDrivers::listener($pdo) : null),
            new DashboardRepository($pdo),
            $onSafetyBlocked,
            scenarioLevels: static fn (string $simTime): array => $levels->at($simTime),
            ownedElsewhere: $ownedElsewhere,
        );
    }

    /** The device schedules (SCRUM-121). They switch real devices too, like the tick's rules (SCRUM-93). */
    public static function schedules(PDO $pdo): ScheduleRunner
    {
        return new ScheduleRunner(
            new ScheduleRepository($pdo),
            new DeviceStateRepository($pdo, DeviceDrivers::listener($pdo)),
            ScheduleWindow::withSun(SunTimes::fromEnv()),
        );
    }

    /**
     * SCRUM-122: after-hours alerts and the switch-off when nobody answers. It switches real devices
     * too (SCRUM-93). Answering an alert is done by api/after-hours.php, with its own service.
     */
    public static function afterHours(PDO $pdo): AfterHoursService
    {
        $schedules = self::schedules($pdo);
        return new AfterHoursService(
            new AfterHoursRepository($pdo),
            new SettingsRepository($pdo),
            new DeviceStateRepository($pdo, DeviceDrivers::listener($pdo)),
            scheduledOn: static fn (string $now): array => $schedules->wantedOnAt($now), // SCRUM-121: on by schedule, on purpose
        );
    }

    public static function levels(PDO $pdo): ScenarioLevels
    {
        return new ScenarioLevels(new SimulationRepository($pdo), new ScenarioLoader(dirname(__DIR__, 2) . '/scenarios'));
    }
}
