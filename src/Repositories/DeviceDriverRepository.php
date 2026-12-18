<?php
declare(strict_types=1);

namespace App\Repositories;

use PDO;

/** SQL for the device driver settings (SCRUM-93). */
class DeviceDriverRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /** The devices.driver value, or null for a simulated (or unknown) device. */
    public function driverOf(int $deviceId): ?string
    {
        $stmt = $this->pdo->prepare('SELECT driver FROM devices WHERE id = ?');
        $stmt->execute([$deviceId]);
        $driver = $stmt->fetchColumn();
        return is_string($driver) ? $driver : null;
    }

    public function isSafetyCritical(int $deviceId): bool
    {
        $stmt = $this->pdo->prepare('SELECT safety_critical FROM devices WHERE id = ?');
        $stmt->execute([$deviceId]);
        return (int) $stmt->fetchColumn() === 1;
    }
}
