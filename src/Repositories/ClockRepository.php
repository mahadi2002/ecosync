<?php
declare(strict_types=1);

namespace App\Repositories;

use App\AppMode;
use App\Services\SpaceScope;
use App\Simulation\PlaceClock;
use PDO;

/** What time it is in a place (CR-007): on UIU's simulated clock, or on the real clock of every other place. */
final class ClockRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /** The time on a clock (Y-m-d H:i:s), or null when its row is missing. */
    public function time(PlaceClock $clock): ?string
    {
        return self::value($this->pdo->query("SELECT sim_time FROM sim_state WHERE id = $clock->id")->fetchColumn());
    }

    public function ofSite(int $siteId): ?string
    {
        return $this->where('SELECT ' . PlaceClock::idSql('s.id') . ' FROM sites s WHERE s.id = ?', $siteId);
    }

    public function ofZone(int $zoneId): ?string
    {
        return $this->where('SELECT ' . PlaceClock::idSql('z.site_id') . ' FROM zones z WHERE z.id = ?', $zoneId);
    }

    public function ofDevice(int $deviceId): ?string
    {
        return $this->where('SELECT ' . PlaceClock::idSql('z.site_id') . ' FROM devices d JOIN zones z ON z.id = d.zone_id WHERE d.id = ?', $deviceId);
    }

    /** ofZone() under the lock a tick takes, so a tick cannot slip in between reading the time and using it. */
    public function lockForZone(int $zoneId): ?string
    {
        return $this->where('SELECT ' . PlaceClock::idSql('z.site_id') . ' FROM zones z WHERE z.id = ?', $zoneId, ' FOR UPDATE');
    }

    /**
     * The clock a viewer's pages show: UIU's when the building is among their places (or for every site), else the
     * real one. A viewer with both sees UIU's, and the pages say which figures are on the other one (hasBoth).
     */
    public function forScope(SpaceScope $scope): PlaceClock
    {
        return AppMode::isLive() || $scope->isEverything() || $this->any($scope, '=') ? PlaceClock::uiu() : PlaceClock::real();
    }

    /** True for a viewer of the UIU building and of another place too. */
    public function hasBoth(SpaceScope $scope): bool
    {
        return !AppMode::isLive() && !$scope->isEverything() && $this->any($scope, '=') && $this->any($scope, '<>');
    }

    private function any(SpaceScope $scope, string $is): bool
    {
        return $this->pdo->query("SELECT 1 FROM sites WHERE id $is " . SiteRepository::DEFAULT_SITE_SQL . ' AND ' . $scope->sql('id') . ' LIMIT 1')->fetchColumn() !== false;
    }

    private function where(string $clockId, int $id, string $lock = ''): ?string
    {
        $stmt = $this->pdo->prepare($clockId);
        $stmt->execute([$id]);
        $clock = $stmt->fetchColumn();
        return self::value($this->pdo->query('SELECT sim_time FROM sim_state WHERE id = ' . ($clock === false ? PlaceClock::UIU : (int) $clock) . $lock)->fetchColumn());
    }

    private static function value(mixed $time): ?string
    {
        return $time === false || $time === null ? null : (string) $time;
    }
}
