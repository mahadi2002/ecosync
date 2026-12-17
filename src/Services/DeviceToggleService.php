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

/** Manual ON/OFF from the dashboard (FR-06, NFR-03, NFR-04). */
final class DeviceToggleService
{
    /** Manual moves the device state machine allows: from => allowed targets. */
    private const MANUAL_MOVES = [
        'OFF' => ['ON'],
        'ON' => ['OFF'],
        'THROTTLED' => ['OFF'],
        'PAUSED' => ['OFF'],
    ];

    public function __construct(
        private readonly DeviceStateRepository $devices,
        private readonly SettingsRepository $settings,
    ) {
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
        if ($device['state'] === $state) {
            return self::output($device);
        }

        self::checkManualChange($device['state'], $state, (bool) $device['safety_critical'], $user->role);

        $minutes = max(1, (int) ($this->settings->all()['override_minutes'] ?? 60));
        $mayStop = $user->role === User::SUPER_ADMIN;
        if (!$this->devices->changeState($deviceId, $device['state'], $state, 'MANUAL', $user->id, $minutes, $mayStop)) {
            throw new ConflictException('This device changed a moment ago. Refresh and try again');
        }
        return self::output($this->devices->find($deviceId) ?? throw new NotFoundException('Device not found'));
    }

    /** Throws when this person may not make this manual change. */
    public static function checkManualChange(string $from, string $to, bool $safetyCritical, string $role): void
    {
        if ($to === 'OFF' && $safetyCritical && $role !== User::SUPER_ADMIN) {
            throw new ForbiddenException('Safety-critical devices can only be switched off by the Super Admin');
        }
        if (!in_array($to, self::MANUAL_MOVES[$from] ?? [], true)) {
            throw new ConflictException("A $from device cannot be switched $to by hand");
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
