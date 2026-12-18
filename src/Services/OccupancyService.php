<?php
declare(strict_types=1);

namespace App\Services;

use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Repositories\OccupancyRepository;
use Closure;
use DateTimeImmutable;

/**
 * QR check-in (FR-13, SCRUM-32). A room's QR code opens checkin.html?token=...
 * on a phone, with no login: the 32-character token is the secret. A wrong token
 * and an unknown token get the same answer, so the page gives nothing away.
 */
final class OccupancyService
{
    public const BAD_TOKEN = 'This QR code is not valid. Scan the code on the room door again.';

    /** @var Closure(): DateTimeImmutable */
    private readonly Closure $clock;

    /** @param (Closure(): DateTimeImmutable)|null $clock */
    public function __construct(private readonly OccupancyRepository $repo, ?Closure $clock = null)
    {
        $this->clock = $clock ?? static fn (): DateTimeImmutable => new DateTimeImmutable();
    }

    /** @return array{zone: array{name: string, floor: string, occupied: bool}} */
    public function lookup(mixed $token): array
    {
        $zone = $this->zone($token);
        // Same answer as the dashboard and the rules: the log at the simulated time.
        $simTime = $this->repo->simTime();
        if ($simTime !== null) {
            $zone['occupied'] = $this->repo->occupiedAt($zone['id'], $simTime) ?? false;
        }
        return ['zone' => self::publicZone($zone)];
    }

    /**
     * Marks the room in use (occupied true) or empty (false). The log row carries the
     * simulated time, so the simulation and the rules see the check-in.
     *
     * @return array{zone: array{name: string, floor: string, occupied: bool}, sim_time: string}
     */
    public function checkIn(mixed $token, mixed $occupied): array
    {
        if (!is_bool($occupied)) {
            throw new ValidationException('occupied must be true or false');
        }
        $zone = $this->zone($token);
        $simTime = $this->repo->checkIn($zone['id'], $occupied, ($this->clock)()->format('Y-m-d H:i:s'));
        $zone['occupied'] = $occupied;
        return ['zone' => self::publicZone($zone), 'sim_time' => $simTime];
    }

    /** @return array{id: int, name: string, floor: string, occupied: bool} */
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
     * @return array{name: mixed, floor: mixed, occupied: mixed}
     */
    private static function publicZone(array $zone): array
    {
        return ['name' => $zone['name'], 'floor' => $zone['floor'], 'occupied' => $zone['occupied']];
    }
}
