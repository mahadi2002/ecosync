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
 */
final class OccupancyService
{
    public const BAD_TOKEN = 'This QR code is not valid. Scan the code on the room door again.';

    public const ANY = 'ANY';
    public const OWN = 'OWN';
    public const NOT_YOURS = 'You can only end your own check-in, from the phone or browser that made it. The owner of this place can mark the room empty.';

    /** More than people at a door need; a script with a photographed code is stopped. */
    public const MAX_CHECK_INS_PER_MINUTE = 10;

    /** @var Closure(): DateTimeImmutable */
    private readonly Closure $clock;

    /** @param (Closure(): DateTimeImmutable)|null $clock */
    public function __construct(private readonly OccupancyRepository $repo, ?Closure $clock = null)
    {
        $this->clock = $clock ?? static fn (): DateTimeImmutable => new DateTimeImmutable();
    }

    /**
     * @param string $visitor this browser (Session::visitor)
     * @return array{zone: array{name: string, floor: string, floor_name: ?string, occupied: bool}, leave: ?string}
     *         leave: ANY for who may mark the room empty, OWN for a browser with its own check-in, else null
     */
    public function lookup(mixed $token, string $visitor = '', ?User $viewer = null): array
    {
        $zone = $this->zone($token);
        // Same answer as the dashboard and the rules: the log at the simulated time.
        $simTime = $this->repo->simTime($zone['id']);
        if ($simTime !== null) {
            $zone['occupied'] = $this->repo->occupiedAt($zone['id'], $simTime) ?? false;
        }
        return ['zone' => self::publicZone($zone), 'leave' => $this->mayLeave($zone, $visitor, $viewer)];
    }

    /**
     * Marks the room in use (occupied true) or empty (false), see the class. The log row carries the
     * simulated time, so the simulation and the rules see the check-in. The room stays in use after a visitor left
     * while somebody else, its sensor or the scenario says so.
     *
     * @return array{zone: array{name: string, floor: string, floor_name: ?string, occupied: bool}, leave: ?string, sim_time: string}
     * @throws ForbiddenException 403 for "empty" without an own check-in
     */
    public function checkIn(mixed $token, mixed $occupied, string $visitor = '', ?User $viewer = null): array
    {
        if (!is_bool($occupied)) {
            throw new ValidationException('occupied must be true or false');
        }
        $zone = $this->zone($token);
        if ($this->repo->recentCheckIns($zone['id']) >= self::MAX_CHECK_INS_PER_MINUTE) {
            throw new TooManyRequestsException('This room was changed many times just now. Try again in a minute', 60);
        }
        $now = ($this->clock)()->format('Y-m-d H:i:s');
        $may = $this->mayLeave($zone, $visitor, $viewer);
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
        return ['zone' => self::publicZone($zone), 'leave' => $may, 'sim_time' => $simTime];
    }

    /** @param array{id: int, owner_id: ?int, is_default: bool} $zone */
    private function mayLeave(array $zone, string $visitor, ?User $viewer): ?string
    {
        if ($viewer !== null && SiteService::canSwitch($viewer, $zone['owner_id'], $zone['is_default'])) {
            return self::ANY;
        }
        return $visitor !== '' && $this->repo->hasCheckIn($zone['id'], $visitor) ? self::OWN : null;
    }

    /** @return array{id: int, name: string, floor: string, floor_name: ?string, occupied: bool, owner_id: ?int, is_default: bool} */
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
