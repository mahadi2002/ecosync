<?php
declare(strict_types=1);

namespace App\Simulation;

use App\AppMode;
use App\Charging\ReadyByRunner;
use App\Devices\DeviceDrivers;
use App\Energy\EnergyRecorder;
use App\Energy\Prices;
use App\Repositories\EnergyFlowRepository;
use App\Services\DashboardService;
use App\Comfort\ComfortRunner;
use App\Repositories\AlertRepository;
use App\Repositories\ClimateRepository;
use App\Repositories\ComfortRepository;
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
use App\Services\PowerCutService;
use DateTimeImmutable;
use PDO;

/**
 * Builds the engine for the API files and the live tick. Each tick runs the device schedules
 * (SCRUM-121), the comfort rules on room temperature (SCRUM-123) and then the RuleEngine (SCRUM-26),
 * and raises alerts (SCRUM-33).
 */
final class SimulationEngineFactory
{
    /**
     * @param bool|null $live null reads APP_MODE from .env (CR-001); tests pass it
     * @param PlaceClock|null $clock whose places the engine runs (CR-007); null: UIU's, in live mode everybody's
     * @param (\Closure(): DateTimeImmutable)|null $time what the real time is; tests pass it
     */
    public static function create(PDO $pdo, ?bool $live = null, ?PlaceClock $clock = null, ?\Closure $time = null): SimulationEngine
    {
        $live ??= AppMode::isLive();
        $clock ??= PlaceClock::uiu($live);
        $alerts = new AlertService(new AlertRepository($pdo, null, $clock), self::afterHours($pdo, $clock));
        $energy = self::energy($pdo, $clock);
        $schedules = self::schedules($pdo, $clock);
        $comfort = self::comfort($pdo, static fn (string $now): array => $schedules->keptOnAt($now), $clock); // comfort leaves a device a schedule keeps on alone
        $charging = ReadyByRunner::create($pdo, $clock);
        $rules = self::rules(
            $pdo,
            static function (int $deviceId, string $ruleName, DateTimeImmutable $simTime) use ($alerts): void {
                $alerts->safetyBlocked($deviceId, $ruleName, $simTime->format('Y-m-d H:i:s'));
            },
            true,
            // A device a schedule (SCRUM-121) or a comfort rule (SCRUM-123) keeps on: no rule switches it off.
            keptOn: static fn (string $now): array => array_merge($schedules->keptOnAt($now), $comfort->keptOnAt($now)),
            energy: static fn (string $now): array => $energy->siteStates($now), // CR-003: the solar-surplus and peak rules
            allPlaces: true,
            clock: $clock,
            mustCharge: $charging->mustCharge(...),
        );
        return new SimulationEngine(
            new SimulationRepository($pdo, $clock),
            new ScenarioLoader(dirname(__DIR__, 2) . '/scenarios'),
            new SchedulesThenRules($schedules, $rules, $comfort, static fn (string $now): array => PowerCutService::create($pdo, $clock)->keepShedding($now), $charging),
            $time,
            alerts: $alerts,
            live: $live || $clock->isReal(),
            energy: $energy,
            realClock: $clock->isReal(),
        );
    }

    /**
     * The rules use the carbon and solar the scenario sets (SCRUM-89), in the tick and in the savings replay alike.
     * $drive: also switch real devices (SCRUM-93). Only the live tick does; the savings replay stays simulated.
     */
    /**
     * @param list<int>|null $onlyRuleIds SCRUM-83 what-if: run exactly these rules
     * @param (\Closure(string): list<int>)|null $keptOn devices a schedule keeps ON: no rule switches them OFF (SCRUM-121)
     * @param (\Closure(string): array<int, array{zones: list<int>, surplus_covers_chargers: bool, peak_over_limit: bool}>)|null $energy CR-003
     * @param (\Closure(string): list<int>)|null $mustCharge chargers no rule may pause now (App\Charging)
     * @param bool $allPlaces also act on the places whose owner switched the rules on (audit J-2); only the live tick does
     */
    public static function rules(
        PDO $pdo,
        ?\Closure $onSafetyBlocked = null,
        bool $drive = false,
        ?array $onlyRuleIds = null,
        ?\Closure $keptOn = null,
        ?\Closure $energy = null,
        bool $allPlaces = false,
        ?PlaceClock $clock = null,
        ?\Closure $mustCharge = null,
    ): RuleEngine {
        $levels = self::levels($pdo, $clock);
        return new RuleEngine(
            new RuleEngineRepository($pdo, $onlyRuleIds, $allPlaces, $clock),
            new DeviceStateRepository($pdo, $drive ? DeviceDrivers::listener($pdo) : null),
            new DashboardRepository($pdo),
            $onSafetyBlocked,
            scenarioLevels: static fn (string $simTime): array => $levels->at($simTime),
            keptOn: $keptOn,
            energy: $energy,
            mustCharge: $mustCharge,
        );
    }

    /**
     * CR-003: each place's solar, battery and grid flow, recorded by the real clock. The savings
     * replays get none, so their rules see no surplus and no peak (see RuleEngine).
     */
    public static function energy(PDO $pdo, ?PlaceClock $clock = null): EnergyRecorder
    {
        $dashboard = new DashboardRepository($pdo);
        return new EnergyRecorder(
            new EnergyFlowRepository($pdo, $clock),
            new ScenarioLoader(dirname(__DIR__, 2) . '/scenarios'),
            static fn (): Prices => Prices::create($pdo),
            static fn (): ?float => DashboardService::weather($dashboard->externalCache()['WEATHER']['payload'] ?? null)['solar_w_m2'],
        );
    }

    /** The device schedules (SCRUM-121). They switch real devices too, like the tick's rules (SCRUM-93). */
    public static function schedules(PDO $pdo, ?PlaceClock $clock = null): ScheduleRunner
    {
        return new ScheduleRunner(
            new ScheduleRepository($pdo, $clock),
            new DeviceStateRepository($pdo, DeviceDrivers::listener($pdo)),
            ScheduleWindow::withSun(SunTimes::fromEnv()),
        );
    }

    /**
     * SCRUM-122: after-hours alerts and the switch-off when nobody answers. It switches real devices
     * too (SCRUM-93). Answering an alert is done by api/after-hours.php, with its own service.
     */
    public static function afterHours(PDO $pdo, ?PlaceClock $clock = null): AfterHoursService
    {
        $schedules = self::schedules($pdo, $clock);
        return new AfterHoursService(
            new AfterHoursRepository($pdo, $clock),
            new SettingsRepository($pdo),
            new DeviceStateRepository($pdo, DeviceDrivers::listener($pdo)),
            scheduledOn: static fn (string $now): array => $schedules->wantedOnAt($now), // SCRUM-121: on by schedule, on purpose
        );
    }

    /**
     * SCRUM-123: fans, ACs and heaters on room temperature. It switches real devices too (SCRUM-93).
     *
     * @param (\Closure(string): list<int>)|null $scheduleKeptOn devices a schedule keeps on, which comfort leaves alone
     */
    public static function comfort(PDO $pdo, ?\Closure $scheduleKeptOn = null, ?PlaceClock $clock = null): ComfortRunner
    {
        return new ComfortRunner(
            new ComfortRepository($pdo, $clock),
            new ClimateRepository($pdo),
            new RuleEngineRepository($pdo, clock: $clock, everyPlace: $clock?->isReal() ?? false), // comfort is each owner's own setting, not one of the rules
            new SettingsRepository($pdo),
            new DeviceStateRepository($pdo, DeviceDrivers::listener($pdo)),
            $scheduleKeptOn,
        );
    }

    public static function levels(PDO $pdo, ?PlaceClock $clock = null): ScenarioLevels
    {
        return new ScenarioLevels(new SimulationRepository($pdo, $clock), new ScenarioLoader(dirname(__DIR__, 2) . '/scenarios'));
    }
}
