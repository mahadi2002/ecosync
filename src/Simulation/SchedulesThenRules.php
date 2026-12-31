<?php
declare(strict_types=1);

namespace App\Simulation;

use App\Charging\ReadyByRunner;
use App\Comfort\ComfortRunner;
use App\Schedules\ScheduleRunner;
use Closure;
use DateTimeImmutable;

/**
 * The tick's runner (SCRUM-121): device schedules first, then the comfort rules on room temperature
 * (SCRUM-123, when given), then the rules. The rules are built never to switch off a device a
 * schedule or a comfort rule keeps on at that moment, so they never fight over it. The decisions of
 * all three come back in one list for the activity feed, with rule "Schedule" or "Comfort".
 * The savings replay and the what-if planner run the rules alone: a schedule is the same with and
 * without automation, so it is not part of the saving.
 */
final class SchedulesThenRules implements RuleRunner
{
    /** @param (Closure(string): list<array<string, mixed>>)|null $powerCut last: sheds again what came on while a place has no grid */
    public function __construct(
        private readonly ScheduleRunner $schedules,
        private readonly RuleRunner $rules,
        private readonly ?ComfortRunner $comfort = null,
        private readonly ?Closure $powerCut = null,
        private readonly ?ReadyByRunner $charging = null,
    ) {
    }

    /** After a reset: devices left on by the earlier replay go off before the day's first minute is counted. */
    public function startDay(DateTimeImmutable $midnight): void
    {
        $this->schedules->run($midnight);
    }

    public function run(DateTimeImmutable $simTime): array
    {
        return array_merge(
            $this->schedules->run($simTime),
            $this->comfort?->run($simTime) ?? [],
            $this->charging?->run($simTime) ?? [], // before the rules: they may still pause a charger that has time
            $this->rules->run($simTime),
            $this->powerCut === null ? [] : ($this->powerCut)($simTime->format('Y-m-d H:i:s')),
        );
    }
}
