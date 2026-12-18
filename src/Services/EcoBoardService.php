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
    public function __construct(private readonly DashboardRepository $dashboard)
    {
    }

    /**
     * Saved figures come from the latest savings run (FR-16) and are null until one is stored.
     * The carbon intensity is null when no carbon data has been fetched.
     *
     * @return array{generated_at: string, active_load_kw: float, devices_on: int, devices_total: int,
     *               zones_occupied: int, zones_total: int, carbon_intensity_g_per_kwh: int|null,
     *               saved_kwh: float|null, saved_co2_kg: float|null, saved_bdt: float|null}
     */
    public function build(DateTimeImmutable $now): array
    {
        $devices = $this->dashboard->devices();
        $zones = $this->dashboard->zones();
        $run = $this->dashboard->latestSavingsRun();
        $carbon = $this->dashboard->externalCache()['CARBON'] ?? null;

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
        ];
    }
}
