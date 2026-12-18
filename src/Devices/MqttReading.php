<?php
declare(strict_types=1);

namespace App\Devices;

/**
 * One reading from the MQTT bridge (CR-001, SCRUM-100), parsed from a mosquitto_sub -v line:
 * "<topic> <payload>". Topics: ecosync/<device name>/watts and ecosync/<zone name>/occupied.
 * Watts payload: a plain number, or a Tasmota SENSOR message {"ENERGY":{"Power":123}}.
 * Occupied payload: 1/0, true/false or ON/OFF. Anything else is refused (null), never guessed.
 */
final class MqttReading
{
    public const TOPIC_FILTERS = ['ecosync/+/watts', 'ecosync/+/occupied'];

    /** @return array{kind: string, name: string, value: float|bool}|null */
    public static function parse(string $line): ?array
    {
        $line = rtrim($line, "\r\n");
        if (preg_match('#^ecosync/([^/+\#]{1,100})/(watts|occupied) (.{1,512})$#s', $line, $m) !== 1) {
            return null;
        }
        [, $name, $what, $payload] = $m;
        $payload = trim($payload);
        if ($what === 'watts') {
            $watts = self::watts($payload);
            return $watts === null ? null : ['kind' => 'device', 'name' => $name, 'value' => $watts];
        }
        $occupied = match (strtolower($payload)) {
            '1', 'true', 'on' => true,
            '0', 'false', 'off' => false,
            default => null,
        };
        return $occupied === null ? null : ['kind' => 'zone', 'name' => $name, 'value' => $occupied];
    }

    private static function watts(string $payload): ?float
    {
        if (preg_match('/^-?\d+(\.\d+)?$/', $payload) === 1) {
            return (float) $payload;
        }
        $json = json_decode($payload, true);
        $power = is_array($json) && is_array($json['ENERGY'] ?? null) ? ($json['ENERGY']['Power'] ?? null) : null;
        return is_int($power) || is_float($power) ? (float) $power : null;
    }
}
