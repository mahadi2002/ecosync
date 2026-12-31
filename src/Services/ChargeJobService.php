<?php
declare(strict_types=1);

namespace App\Services;

use App\Charging\ReadyBy;
use App\Charging\ReadyByRunner;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Models\User;
use App\Repositories\ChargeJobRepository;
use App\Repositories\ClockRepository;
use App\Repositories\DeviceStateRepository;
use App\Simulation\SimulationEngineFactory;
use Closure;
use PDO;

/** "Ready by" requests (App\Charging) for the dashboard: the owner sets one per charger and sees how far it is. */
final class ChargeJobService
{
    public const MAX_KWH = 200;

    /** @param Closure(string): ?int $carbonAt the grid carbon (g/kWh) the UIU building's simulated day sets at a time; null: not known */
    public function __construct(
        private readonly ChargeJobRepository $jobs,
        private readonly DeviceStateRepository $devices,
        private readonly ClockRepository $clocks,
        private readonly Closure $carbonAt,
        private readonly ReadyByRunner $runner,
    ) {
    }

    public static function create(PDO $pdo): self
    {
        $levels = SimulationEngineFactory::levels($pdo);
        return new self(new ChargeJobRepository($pdo), new DeviceStateRepository($pdo), new ClockRepository($pdo),
            static fn (string $at): ?int => $levels->at($at)['carbon'], ReadyByRunner::create($pdo));
    }

    /** @return list<array<string, mixed>> every charger of the viewer's places with its latest request */
    public function list(User $user, SpaceScope $scope): array
    {
        $out = [];
        foreach ($this->jobs->chargers($scope) as $charger) {
            $now = $this->now($charger['site_id']);
            $job = $this->jobs->latest($charger['id'], $now);
            $canManage = SiteService::canManage($user, $charger['created_by']);
            unset($charger['created_by']);
            $out[] = $charger + ['can_manage' => $canManage, 'now' => $now, 'job' => $job === null ? null : $this->output($job, $now)];
        }
        return $out;
    }

    public function set(User $user, mixed $deviceId, mixed $kwh, mixed $readyBy): void
    {
        $siteNow = $this->nowOfOwn($user, $deviceId);
        if (!(is_int($kwh) || is_float($kwh)) || $kwh < 0.5 || $kwh > self::MAX_KWH) {
            throw new ValidationException('The charge must be a number of kWh from 0.5 to ' . self::MAX_KWH);
        }
        if (!is_string($readyBy) || preg_match('/^([01]\d|2[0-3]):[0-5]\d\z/', $readyBy) !== 1) {
            throw new ValidationException('The time must look like 21:00');
        }
        $device = $this->devices->find((int) $deviceId);
        $readyAt = ReadyBy::next($siteNow, $readyBy);
        $reachable = ReadyBy::reachableKwh((float) ($device['rated_watt'] ?? 0), $siteNow, $readyAt);
        if ($kwh > $reachable) {
            throw new ValidationException(sprintf('This charger can give at most %.1f kWh until %s. Ask for less, or a later time.', $reachable, $readyBy));
        }
        $this->jobs->add((int) $deviceId, round((float) $kwh, 2), $siteNow, $readyAt, $user->id);
    }

    public function cancel(User $user, mixed $deviceId): void
    {
        $now = $this->nowOfOwn($user, $deviceId);
        $this->runner->giveBack((int) $deviceId, $now);
        $this->jobs->cancel((int) $deviceId);
    }

    private function nowOfOwn(User $user, mixed $deviceId): string
    {
        $device = is_int($deviceId) ? $this->devices->find($deviceId) : null;
        $access = $device === null ? null : $this->devices->placeAccess((int) $device['id']);
        if ($access === null || $device['category'] !== 'EV_CHARGER' || !SiteService::canManage($user, $access['created_by'])) {
            throw new NotFoundException('Charger not found');
        }
        return $this->clocks->ofDevice((int) $device['id']) ?? date('Y-m-d H:i:s');
    }

    private function now(int $siteId): string
    {
        return $this->clocks->ofSite($siteId) ?? date('Y-m-d H:i:s');
    }

    /**
     * @param array{device_id: int, target_kwh: float, delivered_kwh: float, watts: float, started_at: string, ready_at: string, status: string, state: string, cut_off: bool, override_until: ?string, ...} $job
     * @return array<string, mixed>
     */
    private function output(array $job, string $now): array
    {
        $missing = max(0.0, $job['target_kwh'] - $job['delivered_kwh']);
        $need = ReadyBy::minutesNeeded($missing, $job['watts']);
        return [
            'status' => $job['status'],
            'target_kwh' => $job['target_kwh'],
            'delivered_kwh' => $job['delivered_kwh'],
            'started_at' => $job['started_at'],
            'ready_at' => $job['ready_at'],
            'charging' => $job['state'] === 'ON' && $job['status'] === 'ACTIVE',
            'must_run' => $job['status'] === 'ACTIVE' && ReadyBy::mustRun($missing, $job['watts'], $now, $job['ready_at']),
            // the latest it may start again and still be ready
            'latest_start' => $job['status'] === 'ACTIVE' ? date('Y-m-d H:i:s', strtotime($job['ready_at']) - ($need + ReadyBy::MARGIN_MINUTES) * 60) : null,
            // why it does not move: a power cut, or somebody switched the charger by hand
            'no_grid' => $job['cut_off'],
            'by_hand_until' => $job['override_until'] !== null && $job['override_until'] > $now ? $job['override_until'] : null,
            'carbon' => $this->carbon($job, $now),
        ];
    }

    /**
     * kg CO2 of what is in the car, and of the same kWh taken at once; null where the grid's carbon is not known. "At
     * once" counts from the first minute the car took power, not from the request: before that no car may have been there.
     * Only the simulated day of the UIU building brings its own hourly carbon.
     *
     * @param array{device_id: int, delivered_kwh: float, watts: float, started_at: string, ready_at: string, ...} $job
     * @return array{kg: float, kg_at_once: float}|null
     */
    private function carbon(array $job, string $now): ?array
    {
        $kg = 0.0;
        foreach ($this->jobs->kwhByHour($job['device_id'], $job['started_at'], min($now, $job['ready_at'])) as $hour => $kwh) {
            $g = ($this->carbonAt)($hour);
            if ($g === null) {
                return null;
            }
            $kg += $kwh * $g / 1000;
        }
        $atOnce = 0.0;
        $left = $job['delivered_kwh'];
        for ($at = (int) strtotime($this->jobs->firstPower($job['device_id'], $job['started_at'], $job['ready_at']) ?? $job['started_at']); $left > 0.0005 && $job['watts'] > 0; $at = $end) {
            $end = (intdiv($at, 3600) + 1) * 3600;
            $kwh = min($left, $job['watts'] / 1000 * ($end - $at) / 3600);
            $atOnce += $kwh * (($this->carbonAt)(date('Y-m-d H:i:s', $at)) ?? 0) / 1000;
            $left -= $kwh;
        }
        return ['kg' => round($kg, 2), 'kg_at_once' => round($atOnce, 2)];
    }
}
