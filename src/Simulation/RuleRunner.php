<?php
declare(strict_types=1);

namespace App\Simulation;

use DateTimeImmutable;

/**
 * What SimulationEngine calls once per tick, after the scenario rows are applied.
 * The RuleEngine (SCRUM-26) implements this. It runs outside the engine's
 * transaction, so it may open its own (DeviceStateRepository::changeState does).
 */
interface RuleRunner
{
    /** @return list<array<string, mixed>> the decisions made, for the activity feed */
    public function run(DateTimeImmutable $simTime): array;
}
