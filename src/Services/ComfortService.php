<?php
declare(strict_types=1);

namespace App\Services;

use App\Comfort\ComfortRunner;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Models\User;
use App\Repositories\ClimateRepository;
use App\Repositories\ComfortRepository;
use App\Repositories\DashboardRepository;
use App\Repositories\SettingsRepository;

/**
 * Comfort thresholds per zone (SCRUM-123). CR-002: a User sees the rooms of their own Spaces with the latest
 * readings and changes them; the UIU rooms belong to the UIU account. Account managers see none.
 */
final class ComfortService
{
    public const MIN_C = 5.0;
    public const MAX_C = 45.0;
    /** hot_c must be at least this far above cold_c, so heating and cooling never overlap. */
    public const MIN_GAP_C = 3.0;

    public function __construct(
        private readonly ComfortRepository $comfort,
        private readonly ClimateRepository $climate,
        private readonly SettingsRepository $settings,
        private readonly DashboardRepository $dashboard,
    ) {
    }

    /**
     * $scope: the viewer's Spaces (SpaceScope::of); without one, the Spaces the viewer owns.
     *
     * @return array{defaults: array{hot_c: float, cold_c: float}, zones: list<array<string, mixed>>}
     */
    public function list(User $viewer, ?SpaceScope $scope = null): array
    {
        $defaults = $this->defaults();
        $own = $this->comfort->thresholds();
        $latest = $this->latest();
        $zones = [];
        foreach ($this->comfort->zones() as $z) {
            if ($scope !== null ? !$scope->includes($z['site_id']) : !SiteService::canManage($viewer, $z['created_by'])) {
                continue;
            }
            $cfg = $own[$z['id']] ?? null;
            $zones[] = [
                'id' => $z['id'],
                'name' => $z['name'],
                'site_id' => $z['site_id'],
                'site' => $z['site'],
                'own' => $cfg !== null,
                'hot_c' => $cfg['hot_c'] ?? $defaults['hot_c'],
                'cold_c' => $cfg['cold_c'] ?? $defaults['cold_c'],
                'enabled' => $cfg['enabled'] ?? true,
                'climate' => $latest[$z['id']] ?? null,
                'can_manage' => SiteService::canManage($viewer, $z['created_by']),
            ];
        }
        return ['defaults' => $defaults, 'zones' => $zones];
    }

    /**
     * @param array<string, mixed> $input hot_c, cold_c (numbers, 5 to 45, hot at least 3 above cold), enabled (bool, default true)
     * @return array<string, mixed> the zone as list() shows it
     */
    public function save(int $zoneId, array $input, User $actor): array
    {
        $zone = null;
        foreach ($this->comfort->zones() as $z) {
            if ($z['id'] === $zoneId) {
                $zone = $z;
            }
        }
        if ($zone === null || !SiteService::canManage($actor, $zone['created_by'])) {
            throw new NotFoundException('There is no zone with this id.'); // somebody else's looks the same as none
        }
        $hot = $input['hot_c'] ?? null;
        $cold = $input['cold_c'] ?? null;
        foreach (['hot_c' => $hot, 'cold_c' => $cold] as $key => $value) {
            if (!(is_int($value) || is_float($value)) || $value < self::MIN_C || $value > self::MAX_C) {
                throw new ValidationException(($key === 'hot_c' ? 'Too hot above' : 'Too cold below') . ' must be a number of degrees C from 5 to 45');
            }
        }
        if ($hot - $cold < self::MIN_GAP_C) {
            throw new ValidationException('The hot threshold must be at least 3 degrees above the cold one.');
        }
        $enabled = $input['enabled'] ?? true;
        if (!is_bool($enabled)) {
            throw new ValidationException('enabled must be true or false');
        }
        $this->comfort->saveThresholds($zoneId, round((float) $hot, 1), round((float) $cold, 1), $enabled);
        foreach ($this->list($actor)['zones'] as $z) {
            if ($z['id'] === $zoneId) {
                return $z;
            }
        }
        throw new NotFoundException('There is no zone with this id.');
    }

    /**
     * Every room's latest values at the time of its own place (CR-007).
     *
     * @return array<int, array{temperature_c: ?float, co2_ppm: ?int, pm25: ?float, at: ?string}>
     */
    private function latest(): array
    {
        $latest = $this->climate->latest($this->dashboard->simTime() ?? date('Y-m-d H:i:s'));
        $real = array_fill_keys($this->dashboard->realClockZoneIds(), true);
        $time = $real === [] ? null : $this->dashboard->realTime();
        return $time === null ? $latest : array_diff_key($latest, $real) + array_intersect_key($this->climate->latest($time), $real);
    }

    /** @return array{hot_c: float, cold_c: float} */
    private function defaults(): array
    {
        $s = $this->settings->all();
        return [
            'hot_c' => is_numeric($s['comfort_hot_c'] ?? null) ? (float) $s['comfort_hot_c'] : ComfortRunner::DEFAULT_HOT_C,
            'cold_c' => is_numeric($s['comfort_cold_c'] ?? null) ? (float) $s['comfort_cold_c'] : ComfortRunner::DEFAULT_COLD_C,
        ];
    }
}
