<?php
declare(strict_types=1);

namespace App\Repositories;

use PDO;

/** The settings table: carbon factor, tariff, working hours, override length. */
class SettingsRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @return array<string, string> setting_key => setting_value */
    public function all(): array
    {
        return $this->pdo->query('SELECT setting_key, setting_value FROM settings')->fetchAll(PDO::FETCH_KEY_PAIR);
    }
}
