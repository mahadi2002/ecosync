<?php
declare(strict_types=1);

namespace App\Simulation;

/**
 * One line of a scenario CSV (FR-12, FR-13).
 * occupancy: target is a zone name, value 1 = occupied, 0 = empty.
 * reading:   target is a device name, value is the watts it draws while ON.
 * carbon:    target "grid", value is the grid carbon intensity in g CO2/kWh (SCRUM-89).
 * solar:     target "sky", value is the solar radiation in W/m2 (SCRUM-89).
 * temperature, co2, pm25: target is a zone name; the room's degrees C, ppm and micrograms per m3 (SCRUM-123).
 *            Each is stored as a reading at its time; the latest one counts for an hour.
 * A carbon or solar row holds from its time until the next row of the same type.
 */
final class ScenarioRow
{
    public const OCCUPANCY = 'occupancy';
    public const READING = 'reading';
    public const CARBON = 'carbon';
    public const SOLAR = 'solar';
    /** The level types: the target each one must name, and the largest value accepted. */
    public const LEVELS = [self::CARBON => ['grid', 1500], self::SOLAR => ['sky', 1200]];
    /** SCRUM-123: room climate types => [the metric stored, the largest value accepted]. */
    public const CLIMATE = ['temperature' => ['TEMPERATURE', 60], 'co2' => ['CO2', 10000], 'pm25' => ['PM25', 1000]];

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
