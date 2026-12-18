<?php
declare(strict_types=1);

namespace App\Devices;

use Closure;

/**
 * Switches a Tasmota-style smart plug over MQTT (SCRUM-93).
 * Topic: cmnd/ecosync-<deviceId>/POWER. Payload: ON or OFF.
 * Mapping: ON -> ON, THROTTLED -> ON (the plug has no partial power, the charger keeps running),
 * OFF -> OFF, PAUSED -> OFF.
 * Safety: a safety-critical device is never sent OFF, whoever asked (defence in depth; the
 * services already refuse it for rules and Admin/Operators). The driver then throws LeftOnForSafety
 * so the caller can tell the operator the plug is still on.
 */
final class MqttDriver implements DeviceDriver
{
    private const PAYLOADS = ['ON' => 'ON', 'THROTTLED' => 'ON', 'OFF' => 'OFF', 'PAUSED' => 'OFF'];

    /** @param Closure(int): bool $isSafetyCritical */
    public function __construct(
        private readonly Publisher $publisher,
        private readonly Closure $isSafetyCritical,
    ) {
    }

    public function apply(int $deviceId, string $state): void
    {
        $payload = self::PAYLOADS[$state] ?? throw new DeviceDriverFailed("No MQTT payload for state $state");
        if ($payload === 'OFF' && ($this->isSafetyCritical)($deviceId)) {
            throw new LeftOnForSafety("Device $deviceId is safety-critical and stays ON at the plug");
        }
        if (!$this->publisher->publish(self::topic($deviceId), $payload)) {
            throw new DeviceDriverFailed("Device $deviceId did not accept the MQTT command");
        }
    }

    public static function topic(int $deviceId): string
    {
        return "cmnd/ecosync-$deviceId/POWER";
    }
}
