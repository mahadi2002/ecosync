<?php
declare(strict_types=1);

namespace App\Services;

use App\Energy\AvoidedUse;
use App\Energy\Prices;
use App\Repositories\AvoidedUseRepository;
use App\Repositories\ClockRepository;
use App\Repositories\SettingsRepository;
use PDO;

/**
 * What EcoSync saved in each of the viewer's places this month, as an estimate from its switch-offs (AvoidedUse), the
 * watts of the devices and the price of the place. The UIU building is not here: its saving comes from the comparison.
 */
final class EstimatedSavingsService
{
    public function __construct(
        private readonly AvoidedUseRepository $use,
        private readonly Prices $prices,
        private readonly ClockRepository $clocks,
        private readonly float $kgPerKwh,
    ) {
    }

    public static function create(PDO $pdo, SpaceScope $scope): self
    {
        $factor = (new SettingsRepository($pdo))->all()['carbon_factor_kg_per_kwh'] ?? null;
        return new self(new AvoidedUseRepository($pdo, $scope), Prices::create($pdo), new ClockRepository($pdo), is_numeric($factor) ? (float) $factor : 0.55);
    }

    /**
     * @param string|null $month "YYYY-MM"; null: the month it is in each place
     * @return array{cap_minutes: int, totals: array{kwh: float, bdt: float, co2_kg: float, switch_offs: int}, places: list<array<string, mixed>>}
     */
    public function month(?string $month): array
    {
        $places = [];
        $all = ['kwh' => 0.0, 'bdt' => 0.0, 'switch_offs' => 0];
        foreach ($this->use->places() as $place) {
            $now = $this->clocks->ofSite($place['id']) ?? date('Y-m-d H:i:s');
            $range = MonthlyReportService::parseMonth($month ?? substr($now, 0, 7));
            $from = $range['start']->format('Y-m-d H:i:s');
            $until = min($now, $range['end']->modify('+1 second')->format('Y-m-d H:i:s'));
            $watts = $this->use->watts($place['id']);
            $by = [];
            foreach (AvoidedUse::of($this->use->changes($place['id'], $from, $until), $from, $until) as $off) {
                $kwh = array_map(static fn (float $hours): float => $hours * $watts[$off['device_id']] / 1000, $off['hours']);
                $row = $by[$off['by']] ?? ['by' => $off['by'], 'switch_offs' => 0, 'kwh' => 0.0, 'bdt' => 0.0];
                $row['switch_offs']++;
                $row['kwh'] += array_sum($kwh);
                $row['bdt'] += $this->prices->costOfHours($place['id'], $kwh);
                $by[$off['by']] = $row;
            }
            usort($by, static fn (array $a, array $b): int => $b['kwh'] <=> $a['kwh']);
            $sum = ['kwh' => array_sum(array_column($by, 'kwh')), 'bdt' => array_sum(array_column($by, 'bdt')), 'switch_offs' => array_sum(array_column($by, 'switch_offs'))];
            foreach ($sum as $key => $value) {
                $all[$key] += $value;
            }
            $places[] = ['site_id' => $place['id'], 'name' => $place['name'], 'month' => $range['month'], ...$this->shown($sum),
                'price_note' => $this->prices->note([$place['id']]), 'by' => array_map(fn (array $row): array => ['by' => $row['by'], ...$this->shown($row)], $by)];
        }
        return ['cap_minutes' => AvoidedUse::CAP_MINUTES, 'totals' => $this->shown($all), 'places' => $places];
    }

    /**
     * @param array{kwh: float|int, bdt: float|int, switch_offs: float|int, by?: string} $sum
     * @return array{kwh: float, bdt: float, co2_kg: float, switch_offs: int}
     */
    private function shown(array $sum): array
    {
        return ['kwh' => round($sum['kwh'], 3), 'bdt' => round($sum['bdt'], 2), 'co2_kg' => round($sum['kwh'] * $this->kgPerKwh, 3), 'switch_offs' => (int) $sum['switch_offs']];
    }
}
