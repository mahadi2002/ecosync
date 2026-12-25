<?php
declare(strict_types=1);

namespace App\Repositories;

use PDO;

/** The tariffs table: the electricity price of each place type's customer class. */
class TariffRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @return array<int, array{code: string, name: string, flat: float, off_peak: float, peak: float}> site id => BDT per kWh */
    public function bySite(): array
    {
        $out = [];
        foreach ($this->pdo->query('SELECT s.id, t.* FROM sites s JOIN tariffs t ON t.place_type = s.type')->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $out[(int) $row['id']] = self::price($row);
        }
        return $out;
    }

    /** @return array<string, float> place type => the flat price of its class, for an estimate without hours */
    public function flatByType(): array
    {
        return array_map(floatval(...), $this->pdo->query('SELECT place_type, flat_bdt FROM tariffs')->fetchAll(PDO::FETCH_KEY_PAIR));
    }

    /** @return array<string, array{code: string, name: string, flat: float, off_peak: float, peak: float}> place type => BDT per kWh */
    public function byType(): array
    {
        $out = [];
        foreach ($this->pdo->query('SELECT * FROM tariffs')->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $out[(string) $row['place_type']] = self::price($row);
        }
        return $out;
    }

    /**
     * @param array<string, mixed> $row
     * @return array{code: string, name: string, flat: float, off_peak: float, peak: float}
     */
    private static function price(array $row): array
    {
        return [
            'code' => (string) $row['class_code'],
            'name' => (string) $row['class_name'],
            'flat' => (float) $row['flat_bdt'],
            'off_peak' => (float) $row['off_peak_bdt'],
            'peak' => (float) $row['peak_bdt'],
        ];
    }
}
