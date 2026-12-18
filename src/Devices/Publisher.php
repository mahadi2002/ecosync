<?php
declare(strict_types=1);

namespace App\Devices;

/** Sends one MQTT message. Returns false when it could not be delivered. */
interface Publisher
{
    public function publish(string $topic, string $payload): bool;
}
