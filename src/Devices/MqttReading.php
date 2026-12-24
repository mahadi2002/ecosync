<?php
declare(strict_types=1);

namespace App\Devices;

/**
 * One reading from the MQTT bridge (CR-001, SCRUM-100), parsed from a mosquitto_sub -v line:
 * "<topic> <payload>". Topics: ecosync/place-<id>/<device name>/watts and ecosync/place-<id>/<room name>/occupied:
 * two places can each have an "AC", so the place is part of the topic. The older topics without a place
 * (ecosync/<device name>/watts) still work and mean the UIU building.
 * Watts payload: a plain number, or a Tasmota SENSOR message {"ENERGY":{"Power":123}}.
 * Occupied payload: 1/0, true/false or ON/OFF. Anything else is refused (null), never guessed.
 */
final class MqttReading
{
    public const TOPIC_FILTERS = ['ecosync/+/+/watts', 'ecosync/+/+/occupied', 'ecosync/+/watts', 'ecosync/+/occupied'];

    /** The topic a sensor of this place publishes to; null for a name MQTT cannot carry (/, + or #). */
    public static function topic(int $siteId, string $name, string $what): ?string
    {
        return strpbrk($name, '/+#') === false ? "ecosync/place-$siteId/$name/$what" : null;
    }

    /** @return array{kind: string, name: string, value: float|bool, site_id: ?int}|null site_id null: an old topic */
    public static function parse(string $line): ?array
    {
        $line = rtrim($line, "\r\n");
        if (preg_match('#^ecosync/(?:place-([1-9]\d{0,9})/)?([^/+\#]{1,400})/(watts|occupied) (.{1,512})$#s', $line, $m) !== 1) {
            return null;
        }
        [, $place, $name, $what, $payload] = $m;
        $siteId = $place === '' ? null : (int) $place;
        $payload = trim($payload);
        if ($what === 'watts') {
            $watts = self::watts($payload);
            return $watts === null ? null : ['kind' => 'device', 'name' => $name, 'value' => $watts, 'site_id' => $siteId];
        }
        $occupied = match (strtolower($payload)) {
            '1', 'true', 'on' => true,
            '0', 'false', 'off' => false,
            default => null,
        };
        return $occupied === null ? null : ['kind' => 'zone', 'name' => $name, 'value' => $occupied, 'site_id' => $siteId];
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
