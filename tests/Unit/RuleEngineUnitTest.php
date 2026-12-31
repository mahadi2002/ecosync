<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Repositories\DashboardRepository;
use App\Repositories\DeviceStateRepository;
use App\Repositories\RuleEngineRepository;
use App\Services\DeviceStateMachine;
use App\Simulation\RuleEngine;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The FR-10 rules of RuleEngine without a database (SCRUM-26, NFR-03). The repositories are
 * replaced by small fakes; the state machine is the real one with a silent log.
 * The integration test (tests/Integration/RuleEngineTest.php) covers the same rules against MariaDB.
 */
final class RuleEngineUnitTest extends TestCase
{
    private const NOW = '2026-12-21 10:00:00';

    private FakeRules $rules;
    private FakeStates $states;
    private FakeDashboard $dashboard;
    /** @var list<string> lines the state machine logged */
    private array $logged = [];
    /** @var list<array{int, string, DateTimeImmutable}> calls to the BLOCKED_SAFETY hook */
    private array $blocked = [];

    protected function setUp(): void
    {
        $this->rules = new FakeRules();
        $this->states = new FakeStates();
        $this->dashboard = new FakeDashboard();
    }

    /** @var array{carbon: int|null, solar: float|null}|null what the scenario sets (SCRUM-89); null = no scenario hook */
    private ?array $scenario = null;
    /** @var list<string> simulated times the scenario hook was asked about */
    private array $scenarioAsked = [];

    private function engine(bool $withHook = true): RuleEngine
    {
        $machine = new DeviceStateMachine(function (string $m): void {
            $this->logged[] = $m;
        });
        $hook = $withHook
            ? function (int $deviceId, string $rule, DateTimeImmutable $at): void {
                $this->blocked[] = [$deviceId, $rule, $at];
            }
            : null;
        $levels = $this->scenario === null ? null : function (string $simTime): array {
            $this->scenarioAsked[] = $simTime;
            return $this->scenario;
        };
        return new RuleEngine($this->rules, $this->states, $this->dashboard, $hook, $machine, $levels);
    }

    private function at(string $when = self::NOW): DateTimeImmutable
    {
        return new DateTimeImmutable($when);
    }

    private function carbon(int $gramsPerKwh): void
    {
        $this->dashboard->cache['CARBON'] = ['payload' => ['carbonIntensity' => $gramsPerKwh]];
    }

    private function solar(float $wattsPerM2): void
    {
        $this->dashboard->cache['WEATHER'] = ['payload' => ['current' => ['shortwave_radiation' => $wattsPerM2]]];
    }

    /** @return array<string, mixed> */
    private static function device(int $id, string $category, string $state, int $zone = 1, bool $safety = false, ?string $overrideUntil = null): array
    {
        return [
            'id' => $id,
            'zone_id' => $zone,
            'name' => "$category $id",
            'category' => $category,
            'safety_critical' => $safety ? 1 : 0,
            'state' => $state,
            'override_until' => $overrideUntil,
        ];
    }

    /** @return array<string, mixed> */
    private static function rule(int $id, string $condition, string $action, int $priority = 1, int $grace = 0): array
    {
        return [
            'id' => $id,
            'name' => "Rule $id",
            'condition_key' => $condition,
            'action_key' => $action,
            'priority' => $priority,
            'grace_minutes' => $grace,
        ];
    }

    public function testNoEnabledRulesMeansNoDecisionsAndNoReadings(): void
    {
        $this->rules->rules = [];
        $this->rules->deviceRows = [self::device(1, 'EV_CHARGER', 'ON')];
        $this->carbon(700);

        self::assertSame([], $this->engine()->run($this->at()));
        self::assertSame([], $this->states->writes);
        self::assertSame(0, $this->dashboard->reads, 'no rule enabled: the readings are not even read');
    }

    public function testAPauseRuleLeavesAChargerThatIsOffAloneAndLogsNothing(): void
    {
        $this->rules->rules = [self::rule(1, 'CARBON_HIGH', 'PAUSE_EV_CHARGERS')];
        $this->rules->deviceRows = [self::device(1, 'EV_CHARGER', 'OFF'), self::device(2, 'EV_CHARGER', 'OFF', 1, true)];
        $this->carbon(700);

        self::assertSame([], $this->engine()->run($this->at()));
        self::assertSame([], $this->logged, 'no refused change every minute');
        self::assertSame([], $this->blocked);
    }

    public function testUnknownConditionKeyIsIgnoredAndLaterRulesStillRun(): void
    {
        $this->rules->rules = [
            self::rule(1, 'MOON_PHASE', 'PAUSE_EV_CHARGERS', 1),
            self::rule(2, 'CARBON_HIGH', 'PAUSE_EV_CHARGERS', 2),
        ];
        $this->rules->deviceRows = [self::device(1, 'EV_CHARGER', 'ON')];
        $this->carbon(700);

        $decisions = $this->engine()->run($this->at());

        self::assertSame([1], array_column($decisions, 'device_id'));
        self::assertSame(2, $decisions[0]['rule_id'], 'the unknown condition did not hold, the carbon rule did');
    }

    public function testAChargerOnThePlacesOwnSurplusSolarIsNotPausedForGridCarbon(): void
    {
        // CR-003: zone 1's place has the sun to run its charger, so grid carbon does not concern it; zone 2's has not.
        $this->rules->rules = [self::rule(1, 'CARBON_HIGH', 'PAUSE_EV_CHARGERS', 1)];
        $this->rules->deviceRows = [self::device(1, 'EV_CHARGER', 'ON', 1), self::device(2, 'EV_CHARGER', 'ON', 2)];
        $this->carbon(700);
        $asked = [];
        $engine = new RuleEngine(
            $this->rules, $this->states, $this->dashboard, null, new DeviceStateMachine(static function (string $m): void {}), null, null,
            energy: static function (string $now) use (&$asked): array {
                $asked[] = $now;
                return [
                    1 => ['zones' => [1], 'surplus_covers_chargers' => true, 'peak_over_limit' => false],
                    2 => ['zones' => [2], 'surplus_covers_chargers' => false, 'peak_over_limit' => false],
                ];
            },
        );

        $decisions = $engine->run($this->at());

        self::assertSame([2], array_column($decisions, 'device_id'), 'only the charger without solar is paused');
        self::assertSame([self::NOW], $asked, 'the places are read once per run');
    }

    public function testThePeakRulePausesOnlyThePlacesOverTheirLimit(): void
    {
        $this->rules->rules = [self::rule(1, 'PEAK_OVER_LIMIT', 'PAUSE_EV_AT_PEAK', 2)];
        $this->rules->deviceRows = [self::device(1, 'EV_CHARGER', 'ON', 1), self::device(2, 'EV_CHARGER', 'ON', 2), self::device(3, 'LIGHTING', 'ON', 1)];
        $engine = new RuleEngine(
            $this->rules, $this->states, $this->dashboard, null, new DeviceStateMachine(static function (string $m): void {}), null, null,
            energy: static fn (string $now): array => [
                1 => ['zones' => [1], 'surplus_covers_chargers' => false, 'peak_over_limit' => true],
                2 => ['zones' => [2], 'surplus_covers_chargers' => false, 'peak_over_limit' => false],
            ],
        );

        $decisions = $engine->run($this->at());

        self::assertSame([[1, 'PAUSED']], array_map(static fn (array $d): array => [$d['device_id'], $d['to']], $decisions), 'the charger only, not the light');
    }

    public function testSurplusSolarRestartsARulePausedChargerAndSaysWhy(): void
    {
        // CR-003: the place's own sun runs its charger again; a charger a person paused stays paused.
        $this->rules->rules = [self::rule(1, 'SOLAR_SURPLUS', 'RUN_ON_SURPLUS_SOLAR', 9)];
        $this->rules->deviceRows = [self::device(1, 'EV_CHARGER', 'PAUSED', 1), self::device(2, 'EV_CHARGER', 'PAUSED', 1)];
        $this->rules->lastSource = [1 => 'RULE', 2 => 'MANUAL'];
        $engine = new RuleEngine(
            $this->rules, $this->states, $this->dashboard, null, new DeviceStateMachine(static function (string $m): void {}), null, null,
            energy: static fn (string $now): array => [
                1 => ['zones' => [1], 'surplus_covers_chargers' => true, 'peak_over_limit' => false],
            ],
        );

        $decisions = $engine->run($this->at());

        self::assertSame([[1, 'ON']], array_map(static fn (array $d): array => [$d['device_id'], $d['to']], $decisions), 'only the charger a rule paused');
        self::assertSame([[1, 'PAUSED', 'ON']], array_map(static fn (array $w): array => [$w[0], $w[1], $w[2]], $this->states->writes));
        self::assertSame(['the solar panels gave enough to run the EV chargers'], $this->states->reasons);
    }

    public function testAChargerThatMustBeReadyIsNotPaused(): void
    {
        $this->rules->rules = [self::rule(1, 'CARBON_HIGH', 'PAUSE_EV_CHARGERS', 1)];
        $this->rules->deviceRows = [self::device(1, 'EV_CHARGER', 'ON', 1), self::device(2, 'EV_CHARGER', 'ON', 1)];
        $this->carbon(700);
        $engine = new RuleEngine(
            $this->rules, $this->states, $this->dashboard, null, new DeviceStateMachine(static function (string $m): void {}),
            mustCharge: static fn (string $now): array => [1],
        );

        self::assertSame([2], array_column($engine->run($this->at()), 'device_id'));
    }

    public function testWithoutAnEnergyViewTheSolarAndPeakRulesNeverHold(): void
    {
        $this->rules->rules = [self::rule(1, 'PEAK_OVER_LIMIT', 'PAUSE_EV_AT_PEAK', 2), self::rule(2, 'SOLAR_SURPLUS', 'RUN_ON_SURPLUS_SOLAR', 9)];
        $this->rules->deviceRows = [self::device(1, 'EV_CHARGER', 'ON', 1)];

        self::assertSame([], $this->engine()->run($this->at()), 'the savings replays: no surplus, no peak');
    }

    public function testUnknownActionKeyChangesNothing(): void
    {
        $this->rules->rules = [self::rule(1, 'CARBON_HIGH', 'SELL_POWER', 1)];
        $this->rules->deviceRows = [self::device(1, 'EV_CHARGER', 'ON'), self::device(2, 'LIGHTING', 'ON')];
        $this->carbon(700);

        self::assertSame([], $this->engine()->run($this->at()));
        self::assertSame([], $this->states->writes);
        self::assertSame([], $this->logged);
    }

    /** @return iterable<string, array{?int, bool}> carbon grams per kWh, whether the charger is paused */
    public static function carbonReadings(): iterable
    {
        yield 'no reading yet' => [null, false];
        yield 'LOW' => [399, false];
        yield 'MEDIUM, just under the HIGH line' => [599, false];
        yield 'HIGH exactly at 600' => [600, true];
    }

    #[DataProvider('carbonReadings')]
    public function testCarbonMustReachHighBeforeChargersArePaused(?int $grams, bool $paused): void
    {
        $this->rules->rules = [self::rule(1, 'CARBON_HIGH', 'PAUSE_EV_CHARGERS', 1)];
        $this->rules->deviceRows = [self::device(1, 'EV_CHARGER', 'ON')];
        if ($grams !== null) {
            $this->carbon($grams);
        }

        $decisions = $this->engine()->run($this->at());

        self::assertSame($paused, $this->states->writes !== []);
        self::assertSame($paused ? 1 : 0, count($decisions));
    }

    public function testHighCarbonPausesOnlyChargersThatAreOn(): void
    {
        $this->rules->rules = [self::rule(1, 'CARBON_HIGH', 'PAUSE_EV_CHARGERS', 1)];
        $this->rules->deviceRows = [
            self::device(1, 'EV_CHARGER', 'ON'),
            self::device(2, 'EV_CHARGER', 'OFF'),
            self::device(3, 'IT_LOAD', 'ON'),
            self::device(4, 'LIGHTING', 'ON'),
        ];
        $this->carbon(700);

        $decisions = $this->engine()->run($this->at());

        self::assertSame([[1, 'ON', 'PAUSED', 'RULE', null, null, false, 1, self::NOW]], $this->states->writes);
        self::assertSame([[
            'rule_id' => 1,
            'rule' => 'Rule 1',
            'device_id' => 1,
            'device' => 'EV_CHARGER 1',
            'time' => '10:00',
            'comfort' => false,
            'from' => 'ON',
            'to' => 'PAUSED',
            'outcome' => 'APPLIED',
        ]], $decisions);
        self::assertSame([], $this->logged, 'the OFF charger is not even tried (audit A-12)');
    }

    public function testScenarioCarbonWinsOverTheLiveCache(): void
    {
        $this->rules->rules = [self::rule(1, 'CARBON_HIGH', 'PAUSE_EV_CHARGERS', 1)];
        $this->rules->deviceRows = [self::device(1, 'EV_CHARGER', 'ON')];
        $this->carbon(550); // the live API says MEDIUM
        $this->scenario = ['carbon' => 680, 'solar' => null];

        $decisions = $this->engine()->run($this->at());

        self::assertCount(1, $decisions);
        self::assertSame('PAUSED', $decisions[0]['to']);
        self::assertSame([self::NOW], $this->scenarioAsked, 'asked once, at the simulated time');
    }

    public function testScenarioCanAlsoLowerTheLevel(): void
    {
        $this->rules->rules = [self::rule(1, 'CARBON_HIGH', 'PAUSE_EV_CHARGERS', 1)];
        $this->rules->deviceRows = [self::device(1, 'EV_CHARGER', 'ON')];
        $this->carbon(700); // the live API says HIGH
        $this->scenario = ['carbon' => 400, 'solar' => null];

        self::assertSame([], $this->engine()->run($this->at()));
    }

    public function testWithoutAScenarioCarbonValueTheLiveCacheIsUsed(): void
    {
        $this->rules->rules = [self::rule(1, 'CARBON_HIGH', 'PAUSE_EV_CHARGERS', 1)];
        $this->rules->deviceRows = [self::device(1, 'EV_CHARGER', 'ON')];
        $this->carbon(700);
        $this->scenario = ['carbon' => null, 'solar' => 650.0]; // the scenario sets only the sun

        self::assertSame(['PAUSED'], array_column($this->engine()->run($this->at()), 'to'));
    }

    public function testScenarioSolarWinsOverTheLiveCache(): void
    {
        $this->rules->rules = [self::rule(4, 'SOLAR_HIGH', 'START_DEFERRED_LOADS', 4)];
        $this->rules->deviceRows = [self::device(1, 'EV_CHARGER', 'PAUSED')];
        $this->solar(300); // the live API says LOW
        $this->scenario = ['carbon' => null, 'solar' => 650.0];

        self::assertSame(['ON'], array_column($this->engine()->run($this->at()), 'to'));
    }

    public function testCarbonLevelIsReadOnceForAllRulesInOneRun(): void
    {
        $this->rules->rules = [
            self::rule(1, 'CARBON_HIGH', 'PAUSE_EV_CHARGERS', 1),
            self::rule(2, 'CARBON_HIGH', 'RAISE_AC_SETPOINT_2C', 2),
        ];
        $this->rules->deviceRows = [self::device(1, 'EV_CHARGER', 'ON'), self::device(2, 'HVAC', 'ON')];
        $this->carbon(700);

        $this->engine()->run($this->at());

        self::assertSame(1, $this->dashboard->reads);
    }

    /** @return iterable<string, array{?float, bool}> solar W/m2, whether the paused loads start */
    public static function solarReadings(): iterable
    {
        yield 'no reading yet' => [null, false];
        yield 'MEDIUM, just under the HIGH line' => [499.9, false];
        yield 'HIGH exactly at 500' => [500.0, true];
    }

    #[DataProvider('solarReadings')]
    public function testSolarMustReachHighBeforeDeferredLoadsStart(?float $wm2, bool $started): void
    {
        $this->rules->rules = [self::rule(4, 'SOLAR_HIGH', 'START_DEFERRED_LOADS', 4)];
        $this->rules->deviceRows = [self::device(1, 'EV_CHARGER', 'PAUSED')];
        if ($wm2 !== null) {
            $this->solar($wm2);
        }

        $this->engine()->run($this->at());

        self::assertSame($started, $this->states->writes !== []);
    }

    public function testHighSolarRestartsPausedAndThrottledDevicesOnly(): void
    {
        $this->rules->rules = [self::rule(4, 'SOLAR_HIGH', 'START_DEFERRED_LOADS', 4)];
        $this->rules->deviceRows = [
            self::device(1, 'EV_CHARGER', 'PAUSED'),
            self::device(2, 'EV_CHARGER', 'THROTTLED'),
            self::device(3, 'EV_CHARGER', 'ON'),
            self::device(4, 'EV_CHARGER', 'OFF'),
        ];
        $this->solar(800);

        $decisions = $this->engine()->run($this->at());

        self::assertSame([
            [1, 'PAUSED', 'ON', 'RULE', null, null, false, 4, self::NOW],
            [2, 'THROTTLED', 'ON', 'RULE', null, null, false, 4, self::NOW],
        ], $this->states->writes);
        self::assertSame(['APPLIED', 'APPLIED'], array_column($decisions, 'outcome'));
        self::assertSame([], $this->logged);
    }

    public function testLightsGoOffOnlyInZonesEmptyForAtLeastTheGrace(): void
    {
        $this->rules->rules = [self::rule(3, 'ZONE_EMPTY', 'LIGHTS_OFF', 3, 30)];
        $this->rules->emptySince = [
            1 => '2026-12-21 09:30:00', // exactly 30 minutes: the grace is met
            2 => '2026-12-21 09:30:01', // 29 minutes 59 seconds: not yet
            // zone 3 is occupied, or has no occupancy rows at all: left out
        ];
        $this->rules->deviceRows = [
            self::device(1, 'LIGHTING', 'ON', 1),
            self::device(2, 'LIGHTING', 'ON', 2),
            self::device(3, 'LIGHTING', 'ON', 3),
            self::device(4, 'HVAC', 'ON', 1),
            self::device(5, 'LIGHTING', 'OFF', 1),
        ];

        $decisions = $this->engine()->run($this->at());

        self::assertSame([[1, 'ON', 'OFF', 'RULE', null, null, false, 3, self::NOW]], $this->states->writes);
        self::assertSame([1], array_column($decisions, 'device_id'));
        self::assertSame([], $this->logged, 'a light already OFF is not a refusal');
    }

    public function testEmptyZoneWithNoOccupancyRowsKeepsItsLights(): void
    {
        $this->rules->rules = [self::rule(3, 'ZONE_EMPTY', 'LIGHTS_OFF', 3, 30)];
        $this->rules->emptySince = [];
        $this->rules->deviceRows = [self::device(1, 'LIGHTING', 'ON', 1), self::device(2, 'LIGHTING', 'ON', 2)];

        self::assertSame([], $this->engine()->run($this->at()));
        self::assertSame([], $this->states->writes);
    }

    public function testZoneEmptyRuleReadsNoCarbonOrSolarData(): void
    {
        $this->rules->rules = [self::rule(3, 'ZONE_EMPTY', 'LIGHTS_OFF', 3, 0)];
        $this->rules->emptySince = [1 => self::NOW];
        $this->rules->deviceRows = [self::device(1, 'LIGHTING', 'ON', 1)];

        $decisions = $this->engine()->run($this->at());

        self::assertSame(['APPLIED'], array_column($decisions, 'outcome'), 'a zero grace counts from the first empty row');
        self::assertSame(0, $this->dashboard->reads);
    }

    public function testHigherPriorityRuleOwnsADeviceEvenWhenItIsAlreadyInTheWantedState(): void
    {
        $this->rules->rules = [
            self::rule(1, 'CARBON_HIGH', 'PAUSE_EV_CHARGERS', 1),
            self::rule(4, 'SOLAR_HIGH', 'START_DEFERRED_LOADS', 4),
        ];
        $this->rules->deviceRows = [self::device(1, 'EV_CHARGER', 'PAUSED')];
        $this->carbon(700);
        $this->solar(800);

        $decisions = $this->engine()->run($this->at());

        self::assertSame([], $decisions, 'the pause rule already holds the charger, so the start rule is skipped');
        self::assertSame([], $this->states->writes);
        self::assertSame([], $this->logged);
    }

    public function testASecondRuleWithTheSameDeviceDoesNotRepeatTheChange(): void
    {
        $this->rules->rules = [
            self::rule(1, 'CARBON_HIGH', 'PAUSE_EV_CHARGERS', 1),
            self::rule(2, 'CARBON_HIGH', 'PAUSE_EV_CHARGERS', 2),
        ];
        $this->rules->deviceRows = [self::device(1, 'EV_CHARGER', 'ON')];
        $this->carbon(700);

        $decisions = $this->engine()->run($this->at());

        self::assertCount(1, $this->states->writes);
        self::assertSame(1, $decisions[0]['rule_id'], 'the first (lower number) rule is the one recorded');
    }

    public function testSafetyCriticalChargerIsNeverPausedAndTheHookNamesTheRule(): void
    {
        $this->rules->rules = [self::rule(1, 'CARBON_HIGH', 'PAUSE_EV_CHARGERS', 1)];
        $this->rules->deviceRows = [self::device(1, 'EV_CHARGER', 'ON', 1, true)];
        $this->carbon(700);

        $decisions = $this->engine()->run($this->at());

        self::assertSame([], $this->states->writes);
        self::assertSame([], $this->logged, 'the safety check comes before the state machine');
        self::assertSame(['BLOCKED_SAFETY'], array_column($decisions, 'outcome'));
        self::assertSame(['ON', 'PAUSED'], [$decisions[0]['from'], $decisions[0]['to']]);
        self::assertCount(1, $this->blocked);
        self::assertSame(1, $this->blocked[0][0]);
        self::assertSame('Rule 1', $this->blocked[0][1]);
        self::assertSame(self::NOW, $this->blocked[0][2]->format('Y-m-d H:i:s'));
    }

    public function testSafetyBlockWithoutAHookIsStillReportedAsBlocked(): void
    {
        $this->rules->rules = [self::rule(1, 'CARBON_HIGH', 'PAUSE_EV_CHARGERS', 1)];
        $this->rules->deviceRows = [self::device(1, 'EV_CHARGER', 'ON', 1, true)];
        $this->carbon(700);

        $decisions = $this->engine(false)->run($this->at());

        self::assertSame(['BLOCKED_SAFETY'], array_column($decisions, 'outcome'));
        self::assertSame([], $this->states->writes);
    }

    public function testSafetyCriticalChargerMayStillBeStartedByARule(): void
    {
        $this->rules->rules = [self::rule(4, 'SOLAR_HIGH', 'START_DEFERRED_LOADS', 4)];
        $this->rules->deviceRows = [self::device(1, 'EV_CHARGER', 'PAUSED', 1, true)];
        $this->solar(800);

        $decisions = $this->engine()->run($this->at());

        self::assertSame(['APPLIED'], array_column($decisions, 'outcome'));
        self::assertSame([[1, 'PAUSED', 'ON', 'RULE', null, null, false, 4, self::NOW]], $this->states->writes);
        self::assertSame([], $this->blocked);
    }

    public function testManualOverrideInTheFutureHoldsTheRuleWithoutAReport(): void
    {
        $this->rules->rules = [self::rule(1, 'CARBON_HIGH', 'PAUSE_EV_CHARGERS', 1)];
        $this->rules->deviceRows = [self::device(1, 'EV_CHARGER', 'ON', 1, false, '2026-12-21 10:30:00')];
        $this->carbon(700);

        self::assertSame([], $this->engine()->run($this->at()));
        self::assertSame([], $this->states->writes);
        self::assertSame([], $this->logged);
    }

    public function testManualOverrideInThePastOrEndingNowDoesNotHoldTheRule(): void
    {
        $this->rules->rules = [self::rule(1, 'CARBON_HIGH', 'PAUSE_EV_CHARGERS', 1)];
        $this->rules->deviceRows = [
            self::device(1, 'EV_CHARGER', 'ON', 1, false, '2026-12-21 09:59:59'),
            self::device(2, 'EV_CHARGER', 'ON', 1, false, self::NOW),
        ];
        $this->carbon(700);

        $this->engine()->run($this->at());

        self::assertSame([1, 2], array_column($this->states->writes, 0));
    }

    public function testDeviceThatChangedUnderneathIsSkippedAndTheRunGoesOn(): void
    {
        $this->rules->rules = [self::rule(1, 'CARBON_HIGH', 'PAUSE_EV_CHARGERS', 1)];
        $this->rules->deviceRows = [self::device(1, 'EV_CHARGER', 'ON'), self::device(2, 'EV_CHARGER', 'ON')];
        $this->carbon(700);
        $this->states->results = [false, true]; // device 1 changed state between the read and the write

        $decisions = $this->engine()->run($this->at());

        self::assertSame([1, 2], array_column($this->states->writes, 0), 'both writes were attempted');
        self::assertSame([2], array_column($decisions, 'device_id'));
        self::assertSame(['APPLIED'], array_column($decisions, 'outcome'));
    }

    public function testStateMachineRefusalIsNoDecisionAndIsLoggedOnce(): void
    {
        $this->rules->rules = [self::rule(4, 'SOLAR_HIGH', 'START_DEFERRED_LOADS', 4)];
        $this->rules->deviceRows = [self::device(1, 'LIGHTING', 'THROTTLED')];
        $this->solar(800);

        $decisions = $this->engine()->run($this->at());

        self::assertSame([], $decisions);
        self::assertSame([], $this->states->writes);
        self::assertCount(1, $this->logged);
        self::assertStringContainsString('THROTTLED->ON by RULE: A LIGHTING device cannot be THROTTLED', $this->logged[0]);
    }

    public function testAcSetpointRuleRaisesOnAcsFrom24To26OnceAndLeavesTheRestAlone(): void
    {
        $this->rules->rules = [self::rule(2, 'CARBON_HIGH', 'RAISE_AC_SETPOINT_2C', 2)];
        $this->rules->deviceRows = [
            self::device(1, 'HVAC', 'ON') + ['setpoint_c' => '24.0'],
            self::device(2, 'HVAC', 'ON'), // no setpoint yet: treated as the normal 24 C
            self::device(3, 'HVAC', 'OFF') + ['setpoint_c' => '24.0'],
            self::device(4, 'LIGHTING', 'ON'),
            self::device(5, 'HVAC', 'ON', 1, false, '2026-12-21 11:00:00') + ['setpoint_c' => '24.0'],
            self::device(6, 'HVAC', 'ON') + ['setpoint_c' => '26.0'],
        ];
        $this->carbon(700);
        $engine = $this->engine();

        $first = $engine->run($this->at());
        self::assertSame([1, 2], array_column($first, 'device_id'), 'off, overridden, non-AC and already raised devices are left alone');
        self::assertSame(['APPLIED', 'APPLIED'], array_column($first, 'outcome'));
        self::assertSame(['ON', 'ON'], [$first[0]['from'], $first[0]['to']], 'the AC stays ON');
        self::assertSame([24.0, 26.0], [$first[0]['setpoint_from'], $first[0]['setpoint_to']]);
        self::assertSame([[1, 2.0, 26.0, 2], [2, 2.0, 26.0, 2]], $this->states->raises);

        $this->rules->deviceRows[0]['setpoint_c'] = '26.0';
        $this->rules->deviceRows[1]['setpoint_c'] = '26.0';
        self::assertSame([], $engine->run($this->at('2026-12-21 10:15:00')), 'while carbon stays high it never climbs past 26 C');
        self::assertCount(2, $this->states->raises);
        self::assertSame([], $this->states->writes, 'no state change');
        self::assertSame([], $this->logged);
    }

    public function testAcSetpointRaiseRefusedByTheDatabaseIsNoDecision(): void
    {
        $this->rules->rules = [self::rule(2, 'CARBON_HIGH', 'RAISE_AC_SETPOINT_2C', 2)];
        $this->rules->deviceRows = [self::device(1, 'HVAC', 'ON') + ['setpoint_c' => '24.0']];
        $this->carbon(700);
        $this->states->refuseRaise = true;

        self::assertSame([], $this->engine()->run($this->at()));
    }

    public function testRule7RestoresARaisedSetpointOnceAndAcceptsARefusal(): void
    {
        $this->rules->rules = [self::rule(7, 'CARBON_NOT_HIGH', 'RESTORE_AC_SETPOINT', 7)];
        $this->rules->deviceRows = [self::device(1, 'HVAC', 'ON') + ['setpoint_c' => '26.0'], self::device(2, 'HVAC', 'ON') + ['setpoint_c' => '24.0']];
        $this->carbon(550);

        $decisions = $this->engine()->run($this->at());
        self::assertSame([[1, 24.0, 7]], $this->states->restores, 'only the raised one');
        self::assertSame([true], array_column($decisions, 'comfort'));

        $this->states->refuseRestore = true;
        self::assertSame([], $this->engine()->run($this->at()), 'a refused restore is no decision');
    }

    public function testAcSetpointRuleOnASafetyCriticalAcIsBlocked(): void
    {
        $this->rules->rules = [self::rule(2, 'CARBON_HIGH', 'RAISE_AC_SETPOINT_2C', 2)];
        $this->rules->deviceRows = [self::device(1, 'HVAC', 'ON', 1, true) + ['setpoint_c' => '24.0']];
        $this->carbon(700);

        $decisions = $this->engine()->run($this->at());

        self::assertSame(['BLOCKED_SAFETY'], array_column($decisions, 'outcome'));
        self::assertSame([], $this->states->raises);
    }

    public function testEachDecisionCarriesTheRuleDeviceTimeAndOutcome(): void
    {
        $this->rules->rules = [self::rule(1, 'CARBON_HIGH', 'PAUSE_EV_CHARGERS', 1)];
        $this->rules->deviceRows = [self::device(9, 'EV_CHARGER', 'ON')];
        $this->carbon(700);

        $decisions = $this->engine()->run($this->at('2026-12-21 14:05:00'));

        self::assertSame([
            'rule_id' => 1,
            'rule' => 'Rule 1',
            'device_id' => 9,
            'device' => 'EV_CHARGER 9',
            'time' => '14:05',
            'comfort' => false,
            'from' => 'ON',
            'to' => 'PAUSED',
            'outcome' => 'APPLIED',
        ], $decisions[0]);
    }
}

/** Rule rows and the zones and occupancy that the rules read. */
final class FakeRules extends RuleEngineRepository
{
    /** @var list<array<string, mixed>> */
    public array $rules = [];
    /** @var list<array<string, mixed>> */
    public array $deviceRows = [];
    /** @var array<int, string> zone id => since when the zone has been empty; missing means occupied or no rows */
    public array $emptySince = [];

    public function __construct()
    {
        // No PDO: every method is overridden below.
    }

    public function enabledRules(): array
    {
        return $this->rules;
    }

    public function devices(): array
    {
        return $this->deviceRows;
    }

    public function emptySince(string $simTime): array
    {
        return $this->emptySince;
    }

    public function lastSetpointSource(int $deviceId): ?string
    {
        return 'RULE';
    }

    /** @var array<int, string> device id => who changed its state last; missing means nobody */
    public array $lastSource = [];

    public function lastChangeSource(int $deviceId): ?string
    {
        return $this->lastSource[$deviceId] ?? null;
    }
}

/** Records each write; $results is consumed first, then every write succeeds. */
final class FakeStates extends DeviceStateRepository
{
    public function raiseSetpoint(
        int $deviceId,
        float $delta,
        float $maxC,
        int $ruleId,
        string $simTime,
        ?string $reason = null,
    ): bool {
        if ($this->refuseRaise) {
            return false;
        }
        $this->raises[] = [$deviceId, $delta, $maxC, $ruleId];
        return true;
    }

    /** true: the row changed since the rules read it (switched off, or raised by another run) */
    public bool $refuseRaise = false;

    public function restoreSetpoint(int $deviceId, float $normalC, int $ruleId, string $simTime, ?string $reason = null): bool
    {
        if ($this->refuseRestore) {
            return false;
        }
        $this->restores[] = [$deviceId, $normalC, $ruleId];
        return true;
    }

    /** true: another run restored it first */
    public bool $refuseRestore = false;

    /** @var list<array{0: int, 1: float, 2: int}> device id, normal setpoint, rule id */
    public array $restores = [];

    /** @var list<array{0: int, 1: float, 2: float, 3: int}> device id, delta, max, rule id */
    public array $raises = [];

    /** @var list<array{0: int, 1: string, 2: string, 3: string, 4: ?int, 5: ?int, 6: bool, 7: ?int, 8: ?string}> */
    public array $writes = [];
    /** @var list<bool> */
    public array $results = [];
    /** @var list<?string> the reason sent with each write, in the same order as $writes */
    public array $reasons = [];

    public function __construct()
    {
        // No PDO: changeState is overridden below.
    }

    public function changeState(
        int $deviceId,
        string $from,
        string $to,
        string $source,
        ?int $userId,
        ?int $overrideMinutes,
        bool $mayStopSafetyCritical,
        ?int $ruleId = null,
        ?string $simTime = null,
        ?string $reason = null, // SCRUM-123: only comfort rules send one
    ): bool {
        $this->writes[] = [$deviceId, $from, $to, $source, $userId, $overrideMinutes, $mayStopSafetyCritical, $ruleId, $simTime];
        $this->reasons[] = $reason;
        return $this->results === [] ? true : array_shift($this->results);
    }
}

/** Counts the reads of the cached external data (carbon and weather). */
final class FakeDashboard extends DashboardRepository
{
    public int $reads = 0;
    /** @var array<string, array{payload: mixed}> */
    public array $cache = [];

    public function __construct()
    {
        // No PDO: externalCache is overridden below.
    }

    public function externalCache(): array
    {
        $this->reads++;
        return $this->cache;
    }
}
