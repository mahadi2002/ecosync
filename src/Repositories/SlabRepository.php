<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Energy\SlabBill;
use App\Services\SpaceScope;
use PDO;
use RuntimeException;

/** tariff_slabs, and the kWh of a home's rooms for its monthly bill. */
final class SlabRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function bill(string $classCode = 'LT-A'): SlabBill
    {
        $stmt = $this->pdo->prepare('SELECT lifeline, upto_kwh, bdt_per_kwh FROM tariff_slabs WHERE class_code = ? ORDER BY lifeline, upto_kwh');
        $stmt->execute([$classCode]);
        $slabs = [];
        $lifeline = null;
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $slab = ['upto' => (float) $row['upto_kwh'], 'rate' => (float) $row['bdt_per_kwh']];
            if ((int) $row['lifeline'] === 1) {
                $lifeline = $slab;
            } else {
                $slabs[] = $slab;
            }
        }
        return $slabs === [] ? throw new RuntimeException("No price steps for class $classCode: import database/migrations/046_tariff_slabs.sql") : new SlabBill($slabs, $lifeline);
    }

    /** @return list<array{id: int, name: string}> the viewer's homes and flats */
    public function homes(SpaceScope $scope): array
    {
        return array_map(static fn (array $r): array => ['id' => (int) $r['id'], 'name' => (string) $r['name']], $this->pdo->query(
            "SELECT id, name FROM sites WHERE type IN ('HOME', 'FLAT') AND parked_for IS NULL AND " . $scope->sql('id') . ' ORDER BY id'
        )->fetchAll(PDO::FETCH_ASSOC));
    }

    /** @return list<array{name: string, common: bool, kwh: float}> every room of the place, also one that used nothing */
    public function rooms(int $siteId, string $from, string $to): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT z.name, z.type = 'COMMON' AS common, COALESCE(SUM(h.watt_minutes), 0) / 60000 AS kwh
             FROM zones z LEFT JOIN devices d ON d.zone_id = z.id
             LEFT JOIN device_energy_hours h ON h.device_id = d.id AND h.hour_start BETWEEN ? AND ?
             WHERE z.site_id = ? GROUP BY z.id, z.name, z.type ORDER BY z.id"
        );
        $stmt->execute([$from, $to, $siteId]);
        return array_map(static fn (array $r): array => ['name' => (string) $r['name'], 'common' => (int) $r['common'] === 1, 'kwh' => (float) $r['kwh']], $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    /** The first hour with energy in the period, or null. */
    public function firstHour(int $siteId, string $from, string $to): ?string
    {
        $stmt = $this->pdo->prepare(
            'SELECT MIN(h.hour_start) FROM device_energy_hours h JOIN devices d ON d.id = h.device_id JOIN zones z ON z.id = d.zone_id
             WHERE z.site_id = ? AND h.hour_start BETWEEN ? AND ?'
        );
        $stmt->execute([$siteId, $from, $to]);
        $at = $stmt->fetchColumn();
        return $at === false || $at === null ? null : (string) $at;
    }
}
