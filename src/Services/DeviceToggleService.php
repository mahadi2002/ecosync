<?php
declare(strict_types=1);

namespace App\Services;

use App\Exceptions\ConflictException;
use App\Exceptions\ForbiddenException;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Models\User;
use App\Repositories\DeviceStateRepository;
use App\Repositories\SettingsRepository;

/**
 * Manual ON/OFF from the dashboard (FR-06, NFR-03, NFR-04). CR-002: only the owner of the device's Space
 * switches it (and the public demo account in the UIU Space); the Super Admin and Admins never do. Only the
 * owner switches a safety-critical device off. Rules, schedules and the simulation do not come through here.
 */
final class DeviceToggleService
{
    /** Why a safety-critical device stays on when many are switched off together. */
    public const OWN_SWITCH = 'It is safety-critical, so it needs its own switch.';

    /** The log's reason for everyoneLeft(). */
    public const EVERYONE_LEFT = 'a caretaker said everyone has left';

    private const LEAVES_WITH_PEOPLE = ['LIGHTING', 'FAN', 'HVAC'];

    private readonly DeviceStateMachine $machine;

    public function __construct(
        private readonly DeviceStateRepository $devices,
        private readonly SettingsRepository $settings,
        ?DeviceStateMachine $machine = null,
    ) {
        $this->machine = $machine ?? new DeviceStateMachine();
    }

    /**
     * Switches the device ON or OFF and starts the manual override.
     * Asking for the state it already has changes nothing, so a double click is harmless.
     * $mayStopSafetyCritical is false when many devices are switched off together: one marked safety-critical a moment
     * ago stays on too (changeState checks it again in its UPDATE).
     *
     * @return array<string, mixed> the device after the change
     */
    public function toggle(User $user, int $deviceId, mixed $state, bool $mayStopSafetyCritical = true): array
    {
        if ($state !== 'ON' && $state !== 'OFF') {
            throw new ValidationException('state must be ON or OFF');
        }
        $device = $this->devices->find($deviceId) ?? throw new NotFoundException('Device not found');
        $owner = $this->checkPlace($user, $deviceId);
        if ($device['state'] === $state) {
            return self::output($device);
        }

        self::checkSafety($state, (bool) $device['safety_critical'], $owner);
        if ($state === 'OFF' && $device['safety_critical'] && !$mayStopSafetyCritical) {
            throw new ConflictException(self::OWN_SWITCH);
        }
        // CR-001: the public demo account plays with simulated devices only, never with real equipment.
        if (($device['driver'] ?? null) !== null && DemoAccountService::isDemo($user)) {
            throw new ForbiddenException('The demo account cannot switch real devices');
        }
        $this->machine->assertAllowed($device, $state, 'MANUAL');

        $minutes = max(1, (int) ($this->settings->all()['override_minutes'] ?? 60));
        $mayStop = $owner && $mayStopSafetyCritical;
        if (!$this->devices->changeState($deviceId, $device['state'], $state, 'MANUAL', $user->id, $minutes, $mayStop)) {
            throw new ConflictException('This device changed a moment ago. Refresh and try again');
        }
        return self::output($this->devices->find($deviceId) ?? throw new NotFoundException('Device not found'));
    }

    /**
     * UX-02: ends the manual override before its time, so the rules, schedules and comfort settings may act on the
     * device again. Its state stays as it is. Harmless when the override has already ended. Refused for a
     * safety-critical device: rules never switch one off, so there is nothing to give it back to.
     *
     * @return array<string, mixed> the device after the change
     */
    public function handBack(User $user, int $deviceId): array
    {
        $device = $this->devices->find($deviceId) ?? throw new NotFoundException('Device not found');
        $this->checkPlace($user, $deviceId);
        if ($device['safety_critical']) {
            throw new ConflictException($device['name'] . ' is safety-critical, so rules never switch it off');
        }
        if (($device['driver'] ?? null) !== null && DemoAccountService::isDemo($user)) {
            throw new ForbiddenException('The demo account cannot switch real devices');
        }
        $this->devices->endOverride($deviceId, $user->id);
        return self::output($this->devices->find($deviceId) ?? throw new NotFoundException('Device not found'));
    }

    /**
     * "Turn all off" for one room, each device as if by hand (logged, with the override). Safety-critical devices stay
     * on: they need their own switch and question.
     *
     * @return array{switched: int, kept_on: list<string>} how many went off, and the names still on
     */
    public function roomOff(User $user, int $zoneId): array
    {
        $place = $this->devices->zoneAccess($zoneId);
        if ($place === null || !SiteService::canSwitch($user, $place['created_by'], $place['is_default'], $place['site_id'])) {
            throw new NotFoundException('Room not found');
        }
        $switched = 0;
        $keptOn = [];
        foreach ($this->devices->onInZone($zoneId) as $device) {
            if ($device['safety_critical']) {
                $keptOn[] = $device['name'];
                continue;
            }
            try {
                $this->toggle($user, $device['id'], 'OFF', false);
                $switched++;
            } catch (ConflictException | ForbiddenException) {
                $keptOn[] = $device['name']; // it changed at the same moment, or the demo account and a real device
            }
        }
        return ['switched' => $switched, 'kept_on' => $keptOn];
    }

    /**
     * A caretaker said that everyone has left the room: its lights, fans and ACs go off as if by hand (logged, with the
     * override). Everything else, such as a fridge or a server, and safety-critical devices stay as they are. The
     * caller has checked who says it.
     */
    public function everyoneLeft(int $zoneId): int
    {
        $minutes = max(1, (int) ($this->settings->all()['override_minutes'] ?? 60));
        $switched = 0;
        foreach ($this->devices->onInZone($zoneId) as $on) {
            $device = $this->devices->find($on['id']);
            if ($device === null || $on['safety_critical'] || !in_array($device['category'], self::LEAVES_WITH_PEOPLE, true)) {
                continue;
            }
            if ($this->devices->changeState($on['id'], (string) $device['state'], 'OFF', 'MANUAL', null, $minutes, false, null, null, self::EVERYONE_LEFT)) {
                $switched++;
            }
        }
        return $switched;
    }

    /** People are back: rules and schedules may switch on again what everyoneLeft() switched off. */
    public function peopleAreBack(int $zoneId): void
    {
        $this->devices->endHourOfEveryoneLeft($zoneId, self::EVERYONE_LEFT);
    }

    /**
     * Throws when this person may not make this manual change (the safety rule, then the state machine).
     * $isOwner: the person owns the device's Space, so may switch a safety-critical device off.
     */
    public static function checkManualChange(string $from, string $to, bool $safetyCritical, bool $isOwner, string $category): void
    {
        self::checkSafety($to, $safetyCritical, $isOwner);
        $reason = DeviceStateMachine::refusal($from, $to, $category, $safetyCritical, 'MANUAL');
        if ($reason !== null) {
            throw new ConflictException($reason);
        }
    }

    /**
     * CR-002: the Space rule, as for editing a device (DeviceService) and answering its alerts (AfterHoursService).
     * Somebody else's device looks the same as none (SEC-10). True when the user owns the Space.
     */
    private function checkPlace(User $user, int $deviceId): bool
    {
        $place = $this->devices->placeAccess($deviceId);
        if ($place === null || !SiteService::canSwitch($user, $place['created_by'], $place['is_default'], $place['site_id'])) {
            throw new NotFoundException('Device not found');
        }
        return SiteService::canManage($user, $place['created_by']);
    }

    private static function checkSafety(string $to, bool $safetyCritical, bool $isOwner): void
    {
        if ($to === 'OFF' && $safetyCritical && !$isOwner) {
            throw new ForbiddenException('Safety-critical devices can only be switched off by the owner of their Space');
        }
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private static function output(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'zone_id' => (int) $row['zone_id'],
            'name' => $row['name'],
            'state' => $row['state'],
            'safety_critical' => (bool) $row['safety_critical'],
            'override_until' => $row['override_until'],
        ];
    }
}
