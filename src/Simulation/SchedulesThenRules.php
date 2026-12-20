<?php
declare(strict_types=1);

namespace App\Simulation;

use App\Comfort\ComfortRunner;
use App\Schedules\ScheduleRunner;
use DateTimeImmutable;

/**
 * The tick's runner (SCRUM-121): device schedules first, then the comfort rules on room temperature
 * (SCRUM-123, when given), then the rules. The rules are built to skip
 * the devices a schedule or a comfort rule owns at that moment, so they never fight over one device. The decisions
 * of both come back in one list for the activity feed; a schedule's has rule "Schedule".
 * The savings replay and the what-if planner run the rules alone: a schedule is the same with and
 * without automation, so it is not part of the saving.
 */
final class SchedulesThenRules implements RuleRunner
{
    public function __construct(
        private readonly ScheduleRunner $schedules,
        private readonly RuleRunner $rules,
        private readonly ?ComfortRunner $comfort = null,
    ) {
    }

    public function run(DateTimeImmutable $simTime): array
    {
        return array_merge(
            $this->schedules->run($simTime),
            $this->comfort?->run($simTime) ?? [],
            $this->rules->run($simTime),
        );
    }
}
