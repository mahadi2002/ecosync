<?php
declare(strict_types=1);

namespace App\Services;

use App\Devices\MqttReading;
use App\Exceptions\ConflictException;
use App\Exceptions\NotFoundException;
use App\Exceptions\TooManyRequestsException;
use App\Exceptions\UnauthorizedException;
use App\Exceptions\ValidationException;
use App\Repositories\ClimateRepository;
use App\Repositories\SensorRepository;
use DateTimeImmutable;

/**
 * Real sensors (CR-001, SCRUM-99).
 *
 * Keys: the owner of a place creates one per device (watts) or per room (occupancy and climate) of that place and
 * sees it once. A key belongs to one device or room by its id, so it can never write to another place, even when
 * both have a device of the same name.
 * A key is "esk_" + 64 hex characters (32 random bytes); only its SHA-256 is stored. A key that
 * random cannot be guessed, so a fast hash is enough, and lookup is one index read per request.
 *
 * Readings: a device key sends {"device", "watts", "at"?}, a zone key {"zone", "occupied"?, "at"?} with any of
 * "temperature_c", "co2_ppm" and "pm25" too (SCRUM-123); a zone reading needs at least one value.
 * "at" is ISO 8601 with an offset, at most 1 minute ahead and 1 hour old; without it, now.
 * Watts are stored for the minute they fall in, replacing a reading already there, and always count on the real
 * clock (MeterRepository). In live mode the dashboard, rules and reports read them like any other. 60 requests per key per minute.
 */
final class SensorService
{
    public const RATE_PER_MINUTE = 60;
    public const MAX_AGE_MINUTES = 60;
    public const MAX_AHEAD_SECONDS = 60;
    public const WATTS_FACTOR = 3;
    /** Per account: keys that work, and new keys in an hour (a revoked key keeps its row). */
    public const MAX_ACTIVE_KEYS = 100;
    public const MAX_NEW_KEYS_PER_HOUR = 30;
    private const KEY_PATTERN = '/^esk_[0-9a-f]{64}$/';

    /** SCRUM-123: the accepted range of each room climate value (a value outside is a 400). */
    public const CLIMATE_RANGES = [
        'temperature_c' => [-20.0, 60.0, 'temperature_c must be a number from -20 to 60 (degrees C)'],
        'co2_ppm' => [250.0, 10000.0, 'co2_ppm must be a number from 250 to 10000'],
        'pm25' => [0.0, 1000.0, 'pm25 must be a number from 0 to 1000 (micrograms per m3)'],
    ];

    public function __construct(
        private readonly SensorRepository $sensors,
        private readonly ?ClimateRepository $climate = null,
    )
    {
    }

    /**
     * Creates a key for one device or one room. Returns the key: it is shown once. device_id and zone_id are exact;
     * a name works as long as only one of the user's devices (rooms) has it.
     *
     * @param array<string, mixed> $input {"device_id": id}, {"zone_id": id}, {"device": name} or {"zone": name}
     * @param ?int $siteId look for a name in this place only
     * @return array{id: int, key: string, target: string, kind: string, site_id: int, topic: ?string, topic_note: ?string} topic_note: why there is no topic
     */
    public function createKey(array $input, ?int $siteId = null): array
    {
        $given = array_filter(
            ['device_id' => $input['device_id'] ?? null, 'zone_id' => $input['zone_id'] ?? null, 'device' => $input['device'] ?? null, 'zone' => $input['zone'] ?? null],
            static fn (mixed $v): bool => $v !== null
        );
        $field = (string) array_key_first($given);
        $value = $given[$field] ?? null;
        $byId = str_ends_with($field, '_id');
        if (count($given) !== 1 || ($byId ? !is_int($value) : !is_string($value))) {
            throw new ValidationException('Give either a device or a room');
        }
        $isDevice = str_starts_with($field, 'device');
        $target = $this->target($isDevice, $value, $siteId);
        if (!$this->sensors->isUnlimited()) {
            $this->requireRoomForAKey();
        }
        $key = 'esk_' . bin2hex(random_bytes(32));
        $id = $this->sensors->createKey($isDevice ? $target['id'] : null, $isDevice ? null : $target['id'], hash('sha256', $key));
        [$topic, $note] = $this->topic($isDevice, $target);
        return [
            'id' => $id,
            'key' => $key,
            'target' => $target['name'],
            'kind' => $isDevice ? 'device' : 'zone',
            'site_id' => $target['site_id'],
            'topic' => $topic,
            'topic_note' => $note,
        ];
    }

    /**
     * The MQTT topic of a device or room, or null and the reason. The bridge finds it by its name inside the place, so
     * a name used twice there (every room of a building can have an "AC 1") has no topic; its key works all the same.
     *
     * @param array{id: int, name: string, site_id: int, rated_watt?: int} $target
     * @return array{?string, ?string}
     */
    private function topic(bool $isDevice, array $target): array
    {
        $topic = MqttReading::topic($target['site_id'], $target['name'], $isDevice ? 'watts' : 'occupied');
        if ($topic === null) {
            return [null, 'the name has a /, + or # in it'];
        }
        $same = $isDevice ? $this->sensors->devices($target['name'], $target['site_id']) : $this->sensors->zones($target['name'], $target['site_id']);
        return count($same) === 1 ? [$topic, null] : [null, 'this place has more than one ' . ($isDevice ? 'device' : 'room') . ' with this name'];
    }

    /**
     * The one device or room meant, inside the scope. Another person's gets the same answer as one that is not there.
     *
     * @return array{id: int, name: string, site_id: int, rated_watt?: int}
     */
    private function target(bool $isDevice, int|string $idOrName, ?int $siteId): array
    {
        $found = $isDevice ? $this->sensors->devices($idOrName, $siteId) : $this->sensors->zones($idOrName, $siteId);
        $word = $isDevice ? 'device' : 'room';
        if ($found === []) {
            throw new ValidationException(is_int($idOrName) ? "You have no such $word" : "No $word with that name");
        }
        if (count($found) > 1) {
            throw new ValidationException("More than one $word has that name. Send the {$word}'s id instead");
        }
        return $found[0];
    }

    private function requireRoomForAKey(): void
    {
        $count = $this->sensors->countKeys((new DateTimeImmutable('-1 hour'))->format('Y-m-d H:i:s'));
        if ($count['active'] >= self::MAX_ACTIVE_KEYS) {
            throw new ConflictException('An account can have ' . self::MAX_ACTIVE_KEYS . ' working sensor keys. Revoke one you no longer use first');
        }
        if ($count['recent'] >= self::MAX_NEW_KEYS_PER_HOUR) {
            throw new TooManyRequestsException('At most ' . self::MAX_NEW_KEYS_PER_HOUR . ' new sensor keys an hour. Try again later', 3600);
        }
    }

    /** @return list<array<string, mixed>> keys without their secret */
    public function listKeys(): array
    {
        return $this->sensors->listKeys(new DateTimeImmutable());
    }

    public function revokeKey(mixed $id, DateTimeImmutable $now): void
    {
        if (!is_int($id) || $id < 1) {
            throw new ValidationException('id must be a positive whole number');
        }
        if (!$this->sensors->revokeKey($id, $now->format('Y-m-d H:i:s'))) {
            throw new NotFoundException('No active key with that id');
        }
    }

    /**
     * One reading from a sensor.
     *
     * @param string $authorization the Authorization header
     * @param array<string, mixed> $input
     * @return array{target: string, stored_at: string}
     */
    public function record(string $authorization, array $input, DateTimeImmutable $now): array
    {
        $sensor = $this->authenticate($authorization, $now);
        $nowText = $now->format('Y-m-d H:i:s');
        $at = $this->readTime($input['at'] ?? null, $now);

        if ($sensor['device_id'] !== null) {
            if (($input['device'] ?? null) !== $sensor['target']) {
                throw new UnauthorizedException('This key is not for that device');
            }
            $watts = $input['watts'] ?? null;
            $max = $sensor['rated_watt'] * self::WATTS_FACTOR;
            if (!(is_int($watts) || is_float($watts)) || $watts < 0 || $watts > $max) {
                throw new ValidationException("watts must be a number from 0 to $max");
            }
            $minute = $at->format('Y-m-d H:i:00');
            $this->sensors->storeWatts($sensor['device_id'], round((float) $watts, 2), $minute, $nowText);
            return ['target' => $sensor['target'], 'stored_at' => $minute];
        }

        if (($input['zone'] ?? null) !== $sensor['target']) {
            throw new UnauthorizedException('This key is not for that room');
        }
        $climate = self::climateValues($input);
        $hasOccupied = array_key_exists('occupied', $input);
        if ($hasOccupied && !is_bool($input['occupied'])) {
            throw new ValidationException('occupied must be true or false');
        }
        if (!$hasOccupied && $climate === []) {
            throw new ValidationException('Send occupied, temperature_c, co2_ppm or pm25');
        }
        $stamp = $at->format('Y-m-d H:i:s');
        if ($hasOccupied) {
            $this->sensors->storeOccupancy((int) $sensor['zone_id'], $input['occupied'], $stamp, $nowText);
        }
        foreach ($climate as $key => $value) {
            ($this->climate ?? new ClimateRepository())->record((int) $sensor['zone_id'], ClimateRepository::METRICS[$key], $value, 'SENSOR', $stamp);
        }
        return ['target' => $sensor['target'], 'stored_at' => $stamp];
    }

    /**
     * The room climate values in a zone reading, checked against CLIMATE_RANGES.
     *
     * @param array<string, mixed> $input
     * @return array<string, float> only the values that were sent
     */
    public static function climateValues(array $input): array
    {
        $out = [];
        foreach (self::CLIMATE_RANGES as $key => [$min, $max, $message]) {
            if (!array_key_exists($key, $input)) {
                continue;
            }
            $value = $input[$key];
            if (!(is_int($value) || is_float($value)) || $value < $min || $value > $max) {
                throw new ValidationException($message);
            }
            $out[$key] = (float) $value;
        }
        return $out;
    }

    /**
     * A reading the MQTT bridge received (SCRUM-100). The broker has already authenticated the sensor:
     * its own login may only publish to its own topic (Mosquitto ACL), so no key is checked here.
     * The same value checks as the API apply; the time is now.
     *
     * @param ?int $siteId the place in the topic; null for an old topic without one, which means the UIU building
     * @return array{target: string, stored_at: string}
     */
    public function recordFromBroker(string $kind, string $name, float|bool $value, DateTimeImmutable $now, ?int $siteId = null): array
    {
        $siteId ??= $this->sensors->defaultSiteId() ?? throw new NotFoundException('There is no place yet');
        if (!$this->sensors->ownerIsActive($siteId)) {
            throw new UnauthorizedException("The owner of place $siteId is not active");
        }
        $isDevice = $kind === 'device';
        $found = $isDevice ? $this->sensors->devices($name, $siteId) : $this->sensors->zones($name, $siteId);
        $word = $isDevice ? 'device' : 'room';
        if ($found === []) {
            throw new NotFoundException("No $word named $name in place $siteId");
        }
        if (count($found) > 1) {
            throw new ConflictException("Place $siteId has more than one $word named $name: give each its own name");
        }
        $target = $found[0];
        $nowText = $now->format('Y-m-d H:i:s');
        if ($isDevice) {
            $max = $target['rated_watt'] * self::WATTS_FACTOR;
            if (!is_float($value) || $value < 0 || $value > $max) {
                throw new ValidationException("watts must be a number from 0 to $max");
            }
            $minute = $now->format('Y-m-d H:i:00');
            $this->sensors->storeWatts($target['id'], round($value, 2), $minute, $nowText);
            return ['target' => $target['name'], 'stored_at' => $minute];
        }
        if (!is_bool($value)) {
            throw new ValidationException('occupied must be true or false');
        }
        $this->sensors->storeOccupancy($target['id'], $value, $nowText, $nowText);
        return ['target' => $target['name'], 'stored_at' => $nowText];
    }

    /**
     * The active key in an Authorization header ("Bearer esk_..."), with this request counted against
     * its per-minute limit. Also used by the solar inverter readings (SCRUM-124).
     *
     * @return array{id: int, device_id: ?int, zone_id: ?int, target: string, rated_watt: ?int}
     */
    public function authenticate(string $authorization, DateTimeImmutable $now): array
    {
        $key = preg_match('/^Bearer\s+(\S+)$/', trim($authorization), $m) === 1 ? $m[1] : '';
        if (preg_match(self::KEY_PATTERN, $key) !== 1) {
            throw new UnauthorizedException('Send a sensor key: Authorization: Bearer esk_...');
        }
        $sensor = $this->sensors->activeKey(hash('sha256', $key));
        if ($sensor === null) {
            throw new UnauthorizedException('Unknown or revoked sensor key');
        }
        $count = $this->sensors->countRequest($sensor['id'], $now->format('Y-m-d H:i:s'), $now->modify('-60 seconds')->format('Y-m-d H:i:s'));
        if ($count > self::RATE_PER_MINUTE) {
            throw new TooManyRequestsException('At most ' . self::RATE_PER_MINUTE . ' readings a minute per sensor', 60);
        }
        return $sensor;
    }

    /** A reading's "at" (ISO 8601 with an offset, at most 1 minute ahead and 1 hour old), or now without one. */
    public function readTime(mixed $at, DateTimeImmutable $now): DateTimeImmutable
    {
        if ($at === null) {
            return $now;
        }
        if (!is_string($at) || preg_match('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d(\.\d{1,6})?(Z|[+-]\d\d:\d\d)$/', $at) !== 1) {
            throw new ValidationException('at must be an ISO 8601 time with an offset, such as 2027-01-05T09:30:00+06:00');
        }
        try {
            $time = (new DateTimeImmutable($at))->setTimezone($now->getTimezone());
        } catch (\Exception) {
            throw new ValidationException('at is not a real time');
        }
        $seconds = $time->getTimestamp() - $now->getTimestamp();
        if ($seconds > self::MAX_AHEAD_SECONDS) {
            throw new ValidationException('at is in the future');
        }
        if ($seconds < -self::MAX_AGE_MINUTES * 60) {
            throw new ValidationException('at is more than ' . self::MAX_AGE_MINUTES . ' minutes old');
        }
        return $time;
    }
}
