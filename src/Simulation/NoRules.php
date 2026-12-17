<?php
declare(strict_types=1);

namespace App\Simulation;

use DateTimeImmutable;

/** Used until the RuleEngine exists, and for the baseline run of the savings report. */
final class NoRules implements RuleRunner
{
    public function run(DateTimeImmutable $simTime): array
    {
        return [];
    }
}
