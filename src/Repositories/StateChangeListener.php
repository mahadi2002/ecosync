<?php
declare(strict_types=1);

namespace App\Repositories;

/** Told after DeviceStateRepository::changeState committed a change. Must not throw. */
interface StateChangeListener
{
    public function stateChanged(int $deviceId, string $state): void;
}
