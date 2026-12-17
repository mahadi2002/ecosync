<?php
declare(strict_types=1);

namespace App\Simulation;

/**
 * One line of a scenario CSV (FR-12, FR-13).
 * occupancy: target is a zone name, value 1 = occupied, 0 = empty.
 * reading:   target is a device name, value is the watts it draws while ON.
 */
final class ScenarioRow
{
    public const OCCUPANCY = 'occupancy';
    public const READING = 'reading';

    public function __construct(
        public readonly int $minute,
        public readonly string $type,
        public readonly string $target,
        public readonly float $value,
        public readonly int $line,
    ) {
    }

    public function time(): string
    {
        return sprintf('%02d:%02d', intdiv($this->minute, 60), $this->minute % 60);
    }
}
