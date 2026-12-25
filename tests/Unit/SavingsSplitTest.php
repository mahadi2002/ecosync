<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Services\SavingsCalculator;
use App\Simulation\EnergyIntegrator;
use App\Simulation\ScenarioLoader;
use App\Simulation\StateTrackingRunner;
use App\Simulation\RuleRunner;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

/** SCRUM-78: which rule saved how much. */
final class SavingsSplitTest extends TestCase
{
    private const RULES = [3 => ['name' => 'Lights off', 'decisions' => 4], 1 => ['name' => 'Pause EV', 'decisions' => 1]];

    public function testEachDeviceSavingGoesToTheOneRuleThatChangedIt(): void
    {
        $split = SavingsCalculator::splitByRule(
            [10 => 5.0, 11 => 3.0, 12 => 7.0],     // baseline kWh per device
            [10 => 2.0, 11 => 3.0, 12 => 1.0],     // automated
            [10 => [3], 12 => [1]],                // lights 10 by rule 3, charger 12 by rule 1
            self::RULES,
            0.55,
            [10 => 24.0, 12 => 48.0],
        );

        self::assertSame([
            ['rule_id' => 1, 'name' => 'Pause EV', 'decisions' => 1, 'kwh' => 6.0, 'kg' => 3.3, 'bdt' => 48.0],
            ['rule_id' => 3, 'name' => 'Lights off', 'decisions' => 4, 'kwh' => 3.0, 'kg' => 1.65, 'bdt' => 24.0],
        ], $split['rules'], 'biggest saving first');
        self::assertNull($split['combined']);
    }

    public function testADeviceChangedByTwoRulesIsShownAsCombinedNotGuessed(): void
    {
        $split = SavingsCalculator::splitByRule([10 => 5.0], [10 => 1.0], [10 => [3, 1]], self::RULES, 0.55, [10 => 32.0]);

        self::assertSame([0.0, 0.0], array_column($split['rules'], 'kwh'));
        self::assertSame(['kwh' => 4.0, 'kg' => 2.2, 'bdt' => 32.0], $split['combined']);
    }

    public function testRulesPlusCombinedAlwaysAddUpToTheTotal(): void
    {
        $baseline = [1 => 4.25, 2 => 9.5, 3 => 1.125, 4 => 0.0];
        $automated = [1 => 1.0, 2 => 9.0, 3 => 1.125, 5 => 0.75]; // device 5 only drew in the automated replay
        $split = SavingsCalculator::splitByRule($baseline, $automated, [1 => [3], 2 => [3, 1], 5 => [1]], self::RULES, 0.55, []);

        $parts = array_sum(array_column($split['rules'], 'kwh')) + ($split['combined']['kwh'] ?? 0.0);
        self::assertEqualsWithDelta(array_sum($baseline) - array_sum($automated), $parts, 0.0005);
        self::assertEqualsWithDelta(-0.75, $split['rules'][1]['kwh'], 0.0005, 'a rule that starts a load can cost energy');
    }

    public function testNoRulesMeansAnEmptySplit(): void
    {
        self::assertSame(['rules' => [], 'combined' => null], SavingsCalculator::splitByRule([1 => 2.0], [1 => 2.0], [], [], 0.55, []));
    }

    public function testPerDeviceEnergyAddsUpToTheTotal(): void
    {
        $readings = [
            ['device_id' => 1, 'second' => 0, 'watts' => 1000.0],
            ['device_id' => 2, 'second' => 3600, 'watts' => 500.0],
        ];
        $changes = [['device_id' => 1, 'second' => 7200, 'state' => 'OFF']];

        $byDevice = EnergyIntegrator::kwhByDevice($readings, $changes);

        self::assertEqualsWithDelta(2.0, $byDevice[1], 1e-9);
        self::assertEqualsWithDelta(11.5, $byDevice[2], 1e-9);
        self::assertEqualsWithDelta(array_sum($byDevice), EnergyIntegrator::kwh($readings, $changes), 1e-9);
    }

    public function testTheRunnerRemembersOnlyAppliedDecisions(): void
    {
        $inner = new class implements RuleRunner {
            public function run(DateTimeImmutable $simTime): array
            {
                return [
                    ['rule_id' => 3, 'rule' => 'Lights off', 'device_id' => 10, 'outcome' => 'APPLIED'],
                    ['rule_id' => 2, 'rule' => 'Raise AC', 'device_id' => 11, 'outcome' => 'NOT_SUPPORTED'],
                    ['rule_id' => 3, 'rule' => 'Lights off', 'device_id' => 12, 'outcome' => 'APPLIED'],
                ];
            }
        };
        $runner = new StateTrackingRunner($inner, static fn (): array => []);
        $runner->begin([]);
        $runner->run(new DateTimeImmutable('2026-12-21 10:00:00'));

        self::assertSame([10 => [3], 12 => [3]], $runner->touchedBy());
        self::assertSame([3 => ['name' => 'Lights off', 'decisions' => 2]], $runner->rules());

        $runner->begin([]);
        self::assertSame([], $runner->touchedBy(), 'a new replay starts empty');
    }

    public function testWithCo2PerDeviceEachRuleGetsItsDevicesCo2NotTheFlatFactor(): void
    {
        $split = SavingsCalculator::splitByRule(
            [10 => 5.0, 12 => 7.0],
            [10 => 2.0, 12 => 1.0],
            [10 => [3], 12 => [1]],
            self::RULES,
            0.55,
            [10 => 24.0, 12 => 94.32],              // the charger's kWh at the peak price
            [10 => 2.75, 12 => 4.5],   // baseline kg: lights at 0.55, charger partly in the dirty evening
            [10 => 1.1, 12 => 0.42],
        );

        self::assertSame([
            ['rule_id' => 1, 'name' => 'Pause EV', 'decisions' => 1, 'kwh' => 6.0, 'kg' => 4.08, 'bdt' => 94.32],
            ['rule_id' => 3, 'name' => 'Lights off', 'decisions' => 4, 'kwh' => 3.0, 'kg' => 1.65, 'bdt' => 24.0],
        ], $split['rules'], 'money is counted per device too');
    }

    public function testCombinedCo2IsCountedPerDeviceToo(): void
    {
        $split = SavingsCalculator::splitByRule([10 => 5.0], [10 => 1.0], [10 => [3, 1]], self::RULES, 0.55, [10 => 32.0], [10 => 3.0], [10 => 0.5]);

        self::assertSame(['kwh' => 4.0, 'kg' => 2.5, 'bdt' => 32.0], $split['combined']);
    }

    public function testCarbonStepsComeFromTheScenarioCarbonRowsInKgPerKwh(): void
    {
        $rows = ScenarioLoader::parse("sim_time,type,target,value\n00:00,carbon,grid,550\n08:30,occupancy,Room 301,1\n17:00,carbon,grid,680\n20:00,carbon,grid,560\n");

        self::assertSame([0 => 0.55, 61200 => 0.68, 72000 => 0.56], SavingsCalculator::carbonSteps($rows));
    }

    public function testAScenarioWithNoCarbonRowsHasNoSteps(): void
    {
        self::assertSame([], SavingsCalculator::carbonSteps(ScenarioLoader::parse("sim_time,type,target,value\n08:30,occupancy,Room 301,1\n")));
    }
}
