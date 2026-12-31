<?php
declare(strict_types=1);

namespace Tests\Integration;

/** CR-003: migration 019 adds the solar and grid columns, table, settings and rules, keeps all data, is safe to run twice and matches schema.sql and seed.sql. */
final class Migration019Test extends DatabaseTestCase
{
    /** @return array<string, mixed> everything 019 adds, as schema.sql and seed.sql have it */
    private function shape(): array
    {
        $pdo = $this->pdo();
        return [
            'columns' => $pdo->query(
                "SELECT COLUMN_NAME, COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()
                 AND TABLE_NAME = 'sites' AND COLUMN_NAME IN ('exports_to_grid', 'peak_grid_limit_kw') ORDER BY COLUMN_NAME"
            )->fetchAll(\PDO::FETCH_KEY_PAIR),
            'table' => $pdo->query(
                "SELECT CONCAT(COLUMN_NAME, ' ', COLUMN_TYPE) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()
                 AND TABLE_NAME = 'site_energy_minutes' ORDER BY ORDINAL_POSITION"
            )->fetchAll(\PDO::FETCH_COLUMN),
            'settings' => $pdo->query(
                "SELECT setting_key, setting_value FROM settings WHERE setting_key IN ('peak_start', 'peak_end', 'export_rate_bdt_per_kwh') ORDER BY setting_key"
            )->fetchAll(\PDO::FETCH_KEY_PAIR),
            'rules' => $pdo->query(
                "SELECT name, condition_key, action_key, priority FROM rules WHERE condition_key IN ('SOLAR_SURPLUS', 'PEAK_OVER_LIMIT') ORDER BY name"
            )->fetchAll(\PDO::FETCH_ASSOC),
            'pilot' => $pdo->query('SELECT solar_kw, battery_kwh, peak_grid_limit_kw, exports_to_grid FROM sites WHERE id = 1')->fetch(\PDO::FETCH_ASSOC),
        ];
    }

    private function downgrade(): void
    {
        $pdo = $this->pdo();
        $pdo->exec('DROP TABLE IF EXISTS site_energy_minutes');
        $pdo->exec('ALTER TABLE sites DROP COLUMN exports_to_grid, DROP COLUMN peak_grid_limit_kw');
        $pdo->exec("DELETE FROM settings WHERE setting_key IN ('peak_start', 'peak_end', 'peak_tariff_bdt_per_kwh', 'export_rate_bdt_per_kwh')");
        $pdo->exec("DELETE FROM rules WHERE condition_key IN ('SOLAR_SURPLUS', 'PEAK_OVER_LIMIT')");
        $pdo->exec('UPDATE sites SET solar_kw = NULL, battery_kwh = NULL WHERE id = 1');
    }

    public function testUpgradesAnOlderDatabaseRunsTwiceAndAgreesWithSchemaAndSeed(): void
    {
        $this->pdo()->exec('ALTER TABLE site_energy_minutes DROP COLUMN grid_down, DROP COLUMN unserved_w'); // later: migration 044
        $fromSeed = $this->shape();
        self::assertCount(12, $fromSeed['table']);
        self::assertSame(['solar_kw' => '30.00', 'battery_kwh' => '15.00', 'peak_grid_limit_kw' => '6.00', 'exports_to_grid' => '1'], array_map('strval', $fromSeed['pilot']));
        $before = $this->pdo()->query('SELECT id, name, type FROM sites ORDER BY id')->fetchAll();

        $this->downgrade();
        foreach ([1, 2] as $run) {
            self::runSqlFile(dirname(__DIR__, 2) . '/database/migrations/019_solar_grid.sql');
            self::assertEquals($fromSeed, $this->shape(), "run $run");
        }
        self::assertSame($before, $this->pdo()->query('SELECT id, name, type FROM sites ORDER BY id')->fetchAll(), 'no data lost');
    }

    public function testAPilotThatAlreadyHasSolarKeepsItsOwnSizes(): void
    {
        $pdo = $this->pdo();
        $pdo->exec('DROP TABLE IF EXISTS site_energy_minutes');
        $pdo->exec('ALTER TABLE sites DROP COLUMN exports_to_grid, DROP COLUMN peak_grid_limit_kw');
        $pdo->exec('UPDATE sites SET solar_kw = 4.00, battery_kwh = NULL WHERE id = 1');

        self::runSqlFile(dirname(__DIR__, 2) . '/database/migrations/019_solar_grid.sql');

        $pilot = $pdo->query('SELECT solar_kw, battery_kwh, peak_grid_limit_kw FROM sites WHERE id = 1')->fetch(\PDO::FETCH_ASSOC);
        self::assertSame(['solar_kw' => '4.00', 'battery_kwh' => null, 'peak_grid_limit_kw' => null], $pilot, 'an owner\'s own setting is never overwritten');
    }
}
