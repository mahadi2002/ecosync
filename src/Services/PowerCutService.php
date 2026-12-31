<?php
declare(strict_types=1);

namespace App\Services;

use App\Devices\DeviceDrivers;
use App\Energy\EnergyFlow;
use App\Energy\PowerCut;
use App\Exceptions\ConflictException;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Models\User;
use App\Repositories\ClockRepository;
use App\Repositories\DeviceStateRepository;
use App\Repositories\EnergyFlowRepository;
use App\Repositories\PowerCutRepository;
use App\Simulation\PlaceClock;
use PDO;

/**
 * The power-cut drill: the owner says that the grid of a place is down (load-shedding). Everything that is not kept
 * goes off, so the battery lasts longer; when the grid is back, exactly those devices come on again.
 *
 * A device is shed like a manual switch, with a reason in the log, the way DeviceToggleService::everyoneLeft() does it:
 * the override keeps rules and schedules away from it, and the reason says later what the cut switched off. Every
 * change is asked of DeviceStateMachine first. A safety-critical device is never shed, and what a person switches on
 * during the cut stays on: a manual change wins, as it does over the rules.
 */
final class PowerCutService
{
    public const SHED = 'power cut: switched off to save the battery';
    public const BACK = 'the grid is back';
    private const HOLD_MINUTES = 1440;

    public function __construct(
        private readonly PowerCutRepository $cuts,
        private readonly DeviceStateRepository $devices,
        private readonly EnergyFlowRepository $flows,
        private readonly ClockRepository $clocks,
    ) {
    }

    public static function create(PDO $pdo, ?PlaceClock $clock = null): self
    {
        return new self(
            new PowerCutRepository($pdo, $clock),
            new DeviceStateRepository($pdo, DeviceDrivers::listener($pdo)),
            new EnergyFlowRepository($pdo),
            new ClockRepository($pdo),
        );
    }

    /** @return list<array<string, mixed>> what a cut would do, or does, in each of the viewer's places */
    public function plans(SpaceScope $scope, ?User $viewer = null): array
    {
        return array_map(fn (array $place): array => $this->plan($place, $viewer), $this->cuts->places($scope));
    }

    /** @return array<string, mixed> the plan of the place after the change */
    public function start(User $user, mixed $siteId): array
    {
        $place = $this->owned($user, $siteId);
        $now = $this->now($place['id']);
        $this->devices->together(function () use ($place, $now, $user): void {
            if (!$this->cuts->setCut($place['id'], $now)) {
                throw new ConflictException('The grid is already down here.');
            }
            $this->shed($place['id'], $now, $user->id);
        });
        return $this->plan($this->owned($user, $siteId), $user);
    }

    /** @return array<string, mixed> */
    public function end(User $user, mixed $siteId): array
    {
        $place = $this->owned($user, $siteId);
        $this->devices->together(function () use ($place, $user): void {
            if (!$this->cuts->setCut($place['id'], null)) {
                throw new ConflictException('The grid is already up here.');
            }
            $this->switchOnAgain($place['id'], $user->id);
        });
        return $this->plan($this->owned($user, $siteId), $user);
    }

    /** Before a reset of the clock this service was created for: its new day starts with the grid up and nothing shed. */
    public function endForReset(): void
    {
        foreach ($this->cuts->down() as $siteId) {
            $this->devices->together(function () use ($siteId): void {
                $this->cuts->setCut($siteId, null);
                $this->switchOnAgain($siteId, null);
            });
        }
    }

    /**
     * After every tick: what a schedule or a rule switched on meanwhile goes off again.
     *
     * @return list<array<string, mixed>> in the shape of the rule decisions
     */
    public function keepShedding(string $now): array
    {
        $decisions = [];
        foreach ($this->cuts->down() as $siteId) {
            array_push($decisions, ...$this->shed($siteId, $now, null, $this->cuts->find($siteId)['since'] ?? null));
        }
        return $decisions;
    }

    /**
     * What a device does in a cut: KEEP, SHED or null for the default.
     *
     * @return array{device_id: int, in_power_cut: ?string}
     */
    public function choose(User $user, mixed $deviceId, mixed $choice): array
    {
        if (!is_int($deviceId) || !in_array($choice, ['KEEP', 'SHED', null], true)) {
            throw new ValidationException('Send device_id, and in_power_cut as KEEP, SHED or null');
        }
        $device = $this->devices->find($deviceId);
        $access = $device === null ? null : $this->devices->placeAccess($deviceId);
        if ($access === null || !SiteService::canManage($user, $access['created_by'])) {
            throw new NotFoundException('Device not found');
        }
        if ($choice === 'SHED' && (bool) $device['safety_critical']) {
            throw new ConflictException($device['name'] . ' is safety-critical, so it always stays on');
        }
        $this->cuts->setChoice($deviceId, $choice);
        return ['device_id' => $deviceId, 'in_power_cut' => $choice];
    }

    /** @return array{id: int, name: string, created_by: ?int, battery_kwh: float, since: ?string} */
    private function owned(User $user, mixed $siteId): array
    {
        $place = is_int($siteId) ? $this->cuts->find($siteId) : null;
        if ($place === null || !SiteService::canManage($user, $place['created_by'])) {
            throw new NotFoundException('Place not found'); // somebody else's looks the same as none
        }
        return $place;
    }

    private function now(int $siteId): string
    {
        return $this->clocks->ofSite($siteId) ?? date('Y-m-d H:i:s');
    }

    /**
     * @param string|null $since of a cut that already runs: what a person switched on since then stays on
     * @return list<array<string, mixed>>
     */
    private function shed(int $siteId, string $now, ?int $userId, ?string $since = null): array
    {
        $decisions = [];
        foreach ($this->cuts->devices($siteId, $now, self::SHED) as $d) {
            // A paused charger draws nothing. It stays paused, so it does not start to charge when the grid is back.
            if (in_array($d['state'], ['OFF', 'PAUSED'], true) || self::stays($d, $since)
                || DeviceStateMachine::refusal($d['state'], 'OFF', $d['category'], $d['safety_critical'], 'MANUAL') !== null) {
                continue;
            }
            if ($this->devices->changeState($d['id'], $d['state'], 'OFF', 'MANUAL', $userId, self::HOLD_MINUTES, false, null, null, self::SHED)) {
                $decisions[] = ['rule_id' => null, 'rule' => 'Power cut', 'device_id' => $d['id'], 'device' => $d['name'], 'time' => substr($now, 11, 5),
                    'from' => $d['state'], 'to' => 'OFF', 'outcome' => 'APPLIED', 'comfort' => false];
            }
        }
        return $decisions;
    }

    /** @param array{category: string, safety_critical: bool, choice: ?string, on_by_hand: ?string, ...} $d */
    private static function stays(array $d, ?string $since): bool
    {
        return PowerCut::keeps($d['category'], $d['safety_critical'], $d['choice'])
            || ($since !== null && $d['on_by_hand'] !== null && $d['on_by_hand'] >= $since);
    }

    private function switchOnAgain(int $siteId, ?int $userId): void
    {
        foreach ($this->cuts->devices($siteId, $this->now($siteId), self::SHED) as $d) {
            if ($d['shed']) { // 0 minutes: the rules may act on it again at once
                $this->devices->changeState($d['id'], 'OFF', 'ON', 'MANUAL', $userId, 0, false, null, null, self::BACK);
            }
        }
    }

    /**
     * @param array{id: int, name: string, created_by: ?int, battery_kwh: float, since: ?string} $place
     * @return array<string, mixed>
     */
    private function plan(array $place, ?User $viewer): array
    {
        $now = $this->now($place['id']);
        $capacityWh = $place['battery_kwh'] * 1000;
        $socWh = $this->flows->lastSoc($place['id'], substr($now, 0, 10) . ' 00:00:00', substr($now, 0, 16) . ':59') ?? EnergyFlow::startOfDayWh($capacityWh);
        $kept = [];
        $shed = [];
        foreach ($this->cuts->devices($place['id'], $now, self::SHED) as $d) {
            if (self::stays($d, $place['since'])) {
                $kept[] = $d;
            } else {
                $shed[] = $d;
            }
        }
        $keptW = array_sum(array_column($kept, 'watts'));
        $allW = $keptW + array_sum(array_column($shed, 'watts'));
        return [
            'site_id' => $place['id'],
            'name' => $place['name'],
            'can_manage' => $viewer !== null && SiteService::canManage($viewer, $place['created_by']),
            'since' => PowerCut::isDown($place['since'], $now) ? $place['since'] : null,
            'battery_kwh' => $place['battery_kwh'],
            'charge_kwh' => round($socWh / 1000, 2),
            'max_kw' => round($capacityWh * EnergyFlow::C_RATE / 1000, 2),
            'everything_on' => ['kw' => round($allW / 1000, 2), 'minutes' => PowerCut::runtimeMinutes($allW, $socWh, $capacityWh)],
            'kept_only' => ['kw' => round($keptW / 1000, 2), 'minutes' => PowerCut::runtimeMinutes($keptW, $socWh, $capacityWh)],
            'keeps' => self::brief($kept),
            'sheds' => self::brief($shed),
        ];
    }

    /**
     * @param list<array{id: int, name: string, room: string, watts: float, safety_critical: bool, ...}> $devices biggest first
     * @return array{count: int, first: list<array{id: int, name: string, room: string, watts: float, safety_critical: bool}>}
     */
    private static function brief(array $devices): array
    {
        return ['count' => count($devices), 'first' => array_map(
            static fn (array $d): array => ['id' => $d['id'], 'name' => $d['name'], 'room' => $d['room'], 'watts' => $d['watts'], 'safety_critical' => $d['safety_critical']],
            array_slice($devices, 0, 12),
        )];
    }
}
