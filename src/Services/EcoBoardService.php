<?php
declare(strict_types=1);

namespace App\Services;

use App\Repositories\DashboardRepository;
use DateTimeImmutable;

/**
 * The public Eco Board (SCRUM-39): a lobby screen anyone can open without logging in.
 * Only building-wide totals leave here. No zone or device names or ids, no QR tokens, no user data.
 */
final class EcoBoardService
{
    /** A zone needs this many occupied minutes today to be ranked (SCRUM-86). */
    public const LEADERBOARD_MIN_OCCUPIED_MINUTES = 60;
    /** How many rooms the leaderboard shows (SCRUM-86). */
    public const LEADERBOARD_SIZE = 3;

    public function __construct(private readonly DashboardRepository $dashboard)
    {
    }

    /**
     * Saved figures come from the latest savings run (FR-16) and are null until one is stored.
     * The carbon intensity is null when no carbon data has been fetched.
     *
     * @return array{generated_at: string, active_load_kw: float, devices_on: int, devices_total: int,
     *               zones_occupied: int, zones_total: int, carbon_intensity_g_per_kwh: int|null,
     *               saved_kwh: float|null, saved_co2_kg: float|null, saved_bdt: float|null,
     *               leaderboard: list<array{rank: int, zone: string, kwh_per_occupied_hour: float}>}
     */
    public function build(DateTimeImmutable $now): array
    {
        $devices = $this->dashboard->devices();
        $zones = $this->dashboard->zones();
        $run = $this->dashboard->latestSavingsRun();
        $carbon = $this->dashboard->externalCache()['CARBON'] ?? null;
        $leaderboard = $this->leaderboard($now);

        return [
            'generated_at' => $now->format('Y-m-d H:i:s'),
            'active_load_kw' => round(DashboardService::activeLoadWatts($devices) / 1000, 2),
            'devices_on' => count(array_filter($devices, static fn (array $d): bool => $d['state'] === 'ON')),
            'devices_total' => count($devices),
            'zones_occupied' => count(array_filter($zones, static fn (array $z): bool => (int) $z['occupied'] === 1)),
            'zones_total' => count($zones),
            'carbon_intensity_g_per_kwh' => DashboardService::carbonIntensity($carbon['payload'] ?? null),
            'saved_kwh' => $run === null ? null : round((float) $run['baseline_kwh'] - (float) $run['automated_kwh'], 3),
            'saved_co2_kg' => $run === null ? null : round((float) $run['co2_saved_kg'], 2),
            'saved_bdt' => $run === null ? null : round((float) $run['bdt_saved'], 2),
            'leaderboard' => $leaderboard,
        ];
    }

    /**
     * Today's greenest rooms (SCRUM-86). "Today" is the simulated day, as in DashboardService,
     * and the day only runs up to the simulated clock, so nothing after "now" counts.
     *
     * @return list<array{rank: int, zone: string, kwh_per_occupied_hour: float}>
     */
    private function leaderboard(DateTimeImmutable $now): array
    {
        $day = $this->dashboard->simDay() ?? $now->format('Y-m-d');
        $until = $this->dashboard->simTime() ?? $now->format('Y-m-d H:i:s');
        $from = "$day 00:00:00";
        $dayEnd = (new DateTimeImmutable($from))->modify('+1 day')->format('Y-m-d H:i:s');
        $to = min($dayEnd, $until);

        $kwh = [];
        foreach ($this->dashboard->kwhByZone($from, $to) as $row) {
            $kwh[$row['zone']] = $row['kwh'];
        }
        $rows = [];
        foreach ($this->dashboard->occupiedMinutesByZone($from, $to) as $row) {
            $rows[] = [
                'zone' => $row['zone'],
                'kwh' => $kwh[$row['zone']] ?? 0.0,
                'occupied_minutes' => $row['minutes'],
            ];
        }
        return self::rankGreenest($rows);
    }

    /**
     * Pure ranking for the leaderboard (SCRUM-86). Score = kWh / occupied hours, rounded to 2 decimals.
     * Zones with fewer than LEADERBOARD_MIN_OCCUPIED_MINUTES occupied minutes are left out.
     * Lowest score ranks first, ties by zone name. Only the top LEADERBOARD_SIZE are returned.
     *
     * @param list<array{zone: string, kwh: float, occupied_minutes: int}> $zones
     * @return list<array{rank: int, zone: string, kwh_per_occupied_hour: float}>
     */
    public static function rankGreenest(array $zones): array
    {
        $scored = [];
        foreach ($zones as $zone) {
            if ($zone['occupied_minutes'] < self::LEADERBOARD_MIN_OCCUPIED_MINUTES) {
                continue;
            }
            $scored[] = [
                'zone' => $zone['zone'],
                'score' => round($zone['kwh'] / ($zone['occupied_minutes'] / 60), 2),
            ];
        }
        usort($scored, static fn (array $a, array $b): int => $a['score'] <=> $b['score'] ?: strcmp($a['zone'], $b['zone']));

        $board = [];
        foreach (array_slice($scored, 0, self::LEADERBOARD_SIZE) as $i => $row) {
            $board[] = ['rank' => $i + 1, 'zone' => $row['zone'], 'kwh_per_occupied_hour' => $row['score']];
        }
        return $board;
    }
}
