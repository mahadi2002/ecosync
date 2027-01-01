<?php
declare(strict_types=1);

namespace App\Services;

use App\Exceptions\ForbiddenException;
use App\Exceptions\NotFoundException;
use App\Exceptions\TooManyRequestsException;
use App\Exceptions\ValidationException;
use App\Models\User;
use App\Repositories\OccupancyRepository;
use Closure;
use DateTimeImmutable;

/**
 * QR check-in (FR-13, SCRUM-32). A room's QR code opens checkin.html?token=...
 * on a phone, with no login: the 32-character token is the secret. A wrong token
 * and an unknown token get the same answer, so the page gives nothing away.
 * Anybody with the code may say that they use the room. Only who may switch its devices can mark it empty; everybody
 * else ends their own check-in, from the same browser (SEC-02): a photographed code never puts somebody in the dark.
 *
 * A place may leave its rooms to its caretakers instead (sites.caretaker_code): then only the owner and a phone that
 * entered their code update a room, and "everyone has left" also switches off its lights, fans and ACs.
 */
final class OccupancyService
{
    public const BAD_TOKEN = 'This QR code is not valid. Scan the code on the room door again.';

    public const ANY = 'ANY';
    public const OWN = 'OWN';
    public const NOT_YOURS = 'You can only end your own check-in, from the phone or browser that made it. The owner of this place can mark the room empty.';

    /** What a phone is to a place that has caretakers. */
    public const CARETAKER = 'YES';
    public const ASK_CODE = 'ASK';
    public const CARETAKERS_ONLY = 'Only the caretakers of this place update its rooms. Enter the caretaker code first.';

    /** More than people at a door need; a script with a photographed code is stopped. */
    public const MAX_CHECK_INS_PER_MINUTE = 10;

    /** @var Closure(): DateTimeImmutable */
    private readonly Closure $clock;

    /** @param (Closure(): DateTimeImmutable)|null $clock */
    public function __construct(
        private readonly OccupancyRepository $repo,
        ?Closure $clock = null,
        private readonly ?CaretakerPass $pass = null,
        private readonly ?DeviceToggleService $devices = null,
    ) {
        $this->clock = $clock ?? static fn (): DateTimeImmutable => new DateTimeImmutable();
    }

    /**
     * @param string $visitor this browser (Session::visitor)
     * @param array<mixed> $cookies this browser's, for the caretaker's pass
     * @return array{zone: array{name: string, floor: string, floor_name: ?string, occupied: bool}, leave: ?string, caretaker: ?string}
     *         leave: ANY for who may mark the room empty, OWN for a browser with its own check-in, else null;
     *         caretaker: null where everybody may check in, else YES (this phone may) or ASK (it needs the code)
     */
    public function lookup(mixed $token, string $visitor = '', ?User $viewer = null, array $cookies = []): array
    {
        $zone = $this->zone($token);
        // Same answer as the dashboard and the rules: the log at the simulated time.
        $simTime = $this->repo->simTime($zone['id']);
        if ($simTime !== null) {
            $zone['occupied'] = $this->repo->occupiedAt($zone['id'], $simTime) ?? false;
        }
        $caretaker = $this->caretaker($zone, $viewer, $cookies);
        return ['zone' => self::publicZone($zone), 'leave' => $this->mayLeave($zone, $visitor, $viewer, $caretaker), 'caretaker' => $caretaker];
    }

    /**
     * A caretaker's phone enters the place's code.
     *
     * @return array{name: string, value: string} the cookie that lets this phone update the place's rooms from now on
     */
    public function enterCode(mixed $token, mixed $code, LoginThrottle $throttle, string $ip): array
    {
        $zone = $this->zone($token);
        $hash = $zone['caretaker_code'];
        if ($hash === null || $this->pass === null) {
            throw new ValidationException('This place has no caretaker code: everybody may check in.');
        }
        $throttle->attemptCaretaker($zone['site_id'], $ip);
        if (!is_string($code) || !password_verify(trim($code), $hash)) {
            throw new ValidationException('This is not the caretaker code of this place.');
        }
        $throttle->clearCaretaker($zone['site_id'], $ip);
        return ['name' => $this->pass->name($zone['site_id']), 'value' => $this->pass->value($zone['site_id'], $hash)];
    }

    /**
     * Marks the room in use (occupied true) or empty (false), see the class. The log row carries the
     * simulated time, so the simulation and the rules see the check-in. The room stays in use after a visitor left
     * while somebody else, its sensor or the scenario says so.
     *
     * @param array<mixed> $cookies
     * @return array{zone: array{name: string, floor: string, floor_name: ?string, occupied: bool}, leave: ?string, caretaker: ?string, sim_time: string, switched_off: int}
     *         switched_off: how many devices went off with "everyone has left"
     * @throws ForbiddenException 403 for "empty" without an own check-in
     */
    public function checkIn(mixed $token, mixed $occupied, string $visitor = '', ?User $viewer = null, array $cookies = []): array
    {
        if (!is_bool($occupied)) {
            throw new ValidationException('occupied must be true or false');
        }
        $zone = $this->zone($token);
        $caretaker = $this->caretaker($zone, $viewer, $cookies);
        if ($caretaker === self::ASK_CODE) {
            throw new ForbiddenException(self::CARETAKERS_ONLY);
        }
        if ($this->repo->recentCheckIns($zone['id']) >= self::MAX_CHECK_INS_PER_MINUTE) {
            throw new TooManyRequestsException('This room was changed many times just now. Try again in a minute', 60);
        }
        $now = ($this->clock)()->format('Y-m-d H:i:s');
        $may = $this->mayLeave($zone, $visitor, $viewer, $caretaker);
        if (!$occupied && $may === null) {
            throw new ForbiddenException(self::NOT_YOURS);
        }
        if (!$occupied && $may === self::OWN) {
            ['at' => $simTime, 'occupied' => $occupied] = $this->repo->leave($zone['id'], $visitor, $now);
            $may = null;
        } else {
            $simTime = $this->repo->checkIn($zone['id'], $occupied, $now, $visitor === '' ? null : $visitor);
            $may ??= $visitor === '' ? null : self::OWN;
        }
        $zone['occupied'] = $occupied;
        $off = 0;
        if ($caretaker !== null && $this->devices !== null) {
            $occupied ? $this->devices->peopleAreBack($zone['id']) : $off = $this->devices->everyoneLeft($zone['id']);
        }
        return ['zone' => self::publicZone($zone), 'leave' => $may, 'caretaker' => $caretaker, 'sim_time' => $simTime, 'switched_off' => $off];
    }

    /** @param array{id: int, owner_id: ?int, is_default: bool, site_id: int} $zone */
    private function mayLeave(array $zone, string $visitor, ?User $viewer, ?string $caretaker): ?string
    {
        if ($caretaker !== null) {
            return $caretaker === self::CARETAKER ? self::ANY : null;
        }
        if ($viewer !== null && SiteService::canSwitch($viewer, $zone['owner_id'], $zone['is_default'], $zone['site_id'])) {
            return self::ANY;
        }
        return $visitor !== '' && $this->repo->hasCheckIn($zone['id'], $visitor) ? self::OWN : null;
    }

    /**
     * @param array{owner_id: ?int, is_default: bool, site_id: int, caretaker_code: ?string} $zone
     * @param array<mixed> $cookies
     */
    private function caretaker(array $zone, ?User $viewer, array $cookies): ?string
    {
        $hash = $zone['caretaker_code'];
        if ($hash === null) {
            return null;
        }
        $may = ($viewer !== null && SiteService::canSwitch($viewer, $zone['owner_id'], $zone['is_default'], $zone['site_id']))
            || $this->pass?->has($cookies, $zone['site_id'], $hash) === true;
        return $may ? self::CARETAKER : self::ASK_CODE;
    }

    /** @return array{id: int, name: string, floor: string, floor_name: ?string, occupied: bool, owner_id: ?int, is_default: bool, site_id: int, caretaker_code: ?string} */
    private function zone(mixed $token): array
    {
        if (!is_string($token) || preg_match('/^[A-Za-z0-9]{32}$/', $token) !== 1) {
            throw new NotFoundException(self::BAD_TOKEN);
        }
        return $this->repo->findZoneByToken($token) ?? throw new NotFoundException(self::BAD_TOKEN);
    }

    /**
     * The zone id stays on the server: the phone only needs what it shows.
     *
     * @param array<string, mixed> $zone
     * @return array{name: mixed, floor: mixed, floor_name: mixed, occupied: mixed}
     */
    private static function publicZone(array $zone): array
    {
        return ['name' => $zone['name'], 'floor' => $zone['floor'], 'floor_name' => $zone['floor_name'], 'occupied' => $zone['occupied']];
    }
}
