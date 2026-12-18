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

    /**
     * The device as it is right now, in one query: its driver (null = simulated) and current state. Null if the device does not exist.
     *
     * @return array{driver: ?string, state: string}|null
     */
    public function current(int $deviceId): ?array
    {
        $stmt = $this->pdo->prepare('SELECT driver, state FROM devices WHERE id = ?');
        $stmt->execute([$deviceId]);
        $row = $stmt->fetch();
        if ($row === false) {
            return null;
        }
        return ['driver' => is_string($row['driver']) ? $row['driver'] : null, 'state' => (string) $row['state']];
    }

    public function isSafetyCritical(int $deviceId): bool
    {
        $stmt = $this->pdo->prepare('SELECT safety_critical FROM devices WHERE id = ?');
        $stmt->execute([$deviceId]);
        return (int) $stmt->fetchColumn() === 1;
    }
}
