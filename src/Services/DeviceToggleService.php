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
 * Manual ON/OFF from the dashboard (FR-06, NFR-03, NFR-04). SCRUM-125: switching follows the rule for
 * editing the device's place: in the default site (UIU campus) any admin, in another site only its
 * creator and the Super Admin. Rules, schedules and the simulation do not come through here.
 */
final class DeviceToggleService
{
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
     *
     * @return array<string, mixed> the device after the change
     */
    public function toggle(User $user, int $deviceId, mixed $state): array
    {
        if ($state !== 'ON' && $state !== 'OFF') {
            throw new ValidationException('state must be ON or OFF');
        }
        $device = $this->devices->find($deviceId) ?? throw new NotFoundException('Device not found');
        $this->checkPlace($user, $deviceId);
        if ($device['state'] === $state) {
            return self::output($device);
        }

        self::checkRole($state, (bool) $device['safety_critical'], $user->role);
        // CR-001: the public demo account plays with simulated devices only, never with real equipment.
        if (($device['driver'] ?? null) !== null && DemoAccountService::isDemo($user)) {
            throw new ForbiddenException('The demo account cannot switch real devices');
        }
        $this->machine->assertAllowed($device, $state, 'MANUAL');

        $minutes = max(1, (int) ($this->settings->all()['override_minutes'] ?? 60));
        $mayStop = $user->role === User::SUPER_ADMIN;
        if (!$this->devices->changeState($deviceId, $device['state'], $state, 'MANUAL', $user->id, $minutes, $mayStop)) {
            throw new ConflictException('This device changed a moment ago. Refresh and try again');
        }
        return self::output($this->devices->find($deviceId) ?? throw new NotFoundException('Device not found'));
    }

    /** Throws when this person may not make this manual change (role check, then the state machine). */
    public static function checkManualChange(string $from, string $to, bool $safetyCritical, string $role, string $category): void
    {
        self::checkRole($to, $safetyCritical, $role);
        $reason = DeviceStateMachine::refusal($from, $to, $category, $safetyCritical, 'MANUAL');
        if ($reason !== null) {
            throw new ConflictException($reason);
        }
    }

    /** SCRUM-125: the place rule, as for editing a device (DeviceService) and answering its alerts (AfterHoursService). */
    private function checkPlace(User $user, int $deviceId): void
    {
        if ($user->isSuperAdmin()) {
            return;
        }
        $place = $this->devices->placeAccess($deviceId) ?? throw new NotFoundException('Device not found');
        if (!$place['is_default'] && !SiteService::canManage($user, $place['created_by'])) {
            throw new ForbiddenException('Only the Super Admin and the user who created this site can switch its devices');
        }
    }

    private static function checkRole(string $to, bool $safetyCritical, string $role): void
    {
        if ($to === 'OFF' && $safetyCritical && $role !== User::SUPER_ADMIN) {
            throw new ForbiddenException('Safety-critical devices can only be switched off by the Super Admin');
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
