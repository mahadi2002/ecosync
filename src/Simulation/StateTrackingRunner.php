<?php
declare(strict_types=1);

namespace App\Simulation;

use Closure;
use DateTimeImmutable;

/**
 * Wraps the rules for a savings replay (FR-16) and notes, after every rule run, which
 * devices changed state and at what simulated time.
 *
 * DeviceStateRepository::changeState() writes device_state_log rows without sim_time,
 * so the log cannot say when in the simulated day a rule acted. Reading the device
 * states right after each run gives that time, whatever the rules write to the log.
 * The time is the second the rules ran at, which is the end of each engine step.
 */
final class StateTrackingRunner implements RuleRunner
{
    /** @var array<int, string> */
    private array $last = [];
    /** @var list<array{device_id: int, second: int, state: string}> */
    private array $changes = [];
    private int $decisions = 0;

    /** @param Closure(): array<int, string> $deviceStates device id => state, read now */
    public function __construct(
        private readonly RuleRunner $inner,
        private readonly Closure $deviceStates,
    ) {
    }

    /**
     * Starts a new replay from these states.
     *
     * @param array<int, string> $initialStates device id => state
     */
    public function begin(array $initialStates): void
    {
        $this->last = $initialStates;
        $this->changes = [];
        $this->decisions = 0;
    }

    public function run(DateTimeImmutable $simTime): array
    {
        $decisions = $this->inner->run($simTime);
        $this->decisions += count($decisions);
        $second = SimulationEngine::secondOfDay($simTime->format('Y-m-d H:i:s'));
        $now = ($this->deviceStates)();
        foreach ($now as $deviceId => $state) {
            if (($this->last[$deviceId] ?? null) !== $state) {
                $this->changes[] = ['device_id' => $deviceId, 'second' => $second, 'state' => $state];
            }
        }
        $this->last = $now;
        return $decisions;
    }

    /** @return list<array{device_id: int, second: int, state: string}> */
    public function changes(): array
    {
        return $this->changes;
    }

    /** How many decisions the rules reported during this replay. */
    public function decisions(): int
    {
        return $this->decisions;
    }

    public function isNoRules(): bool
    {
        return $this->inner instanceof NoRules;
    }
}
