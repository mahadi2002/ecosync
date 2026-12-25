<?php
declare(strict_types=1);

namespace Tests\Integration;

/** Migration 038 on a database without its changes: matches schema.sql and seed.sql, keeps the runs and an owner's price, runs twice. */
final class Migration038Test extends DatabaseTestCase
{
    public function testMatchesSchemaAndSeedKeepsTheRowsAndRunsTwice(): void
    {
        $pdo = $this->pdo();
        $columns = static fn (): array => $pdo->query("SELECT TABLE_NAME, COLUMN_NAME, ORDINAL_POSITION, COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT, COLUMN_COMMENT
            FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ('tariffs', 'savings_runs')
            ORDER BY TABLE_NAME, ORDINAL_POSITION")->fetchAll();
        $rows = static fn (): array => $pdo->query('SELECT * FROM tariffs ORDER BY place_type')->fetchAll();
        [$want, $prices] = [$columns(), $rows()];
        self::assertCount(7, $prices, 'one row per place type');

        $pdo->exec('DROP TABLE tariffs');
        $pdo->exec('ALTER TABLE savings_runs DROP COLUMN price_note');
        $pdo->exec('INSERT INTO savings_runs (scenario_id, baseline_kwh, automated_kwh, co2_saved_kg, bdt_saved) VALUES (1, 10, 8, 1.1, 16)');
        $file = dirname(__DIR__, 2) . '/database/migrations/038_tariffs.sql';
        self::runSqlFile($file);
        self::assertSame($want, $columns());
        self::assertSame($prices, $rows(), 'the same prices as seed.sql');

        $pdo->exec("UPDATE tariffs SET peak_bdt = 16 WHERE place_type = 'CAMPUS'");
        self::runSqlFile($file);
        self::assertSame($want, $columns(), 'second run');
        self::assertSame('16.0000', $pdo->query("SELECT peak_bdt FROM tariffs WHERE place_type = 'CAMPUS'")->fetchColumn(), 'a changed price is kept');
        self::assertSame(['bdt_saved' => '16.00', 'price_note' => null], $pdo->query('SELECT bdt_saved, price_note FROM savings_runs ORDER BY id DESC LIMIT 1')->fetch(), 'an old run keeps its money');
        $pdo->exec("UPDATE tariffs SET peak_bdt = 15.72 WHERE place_type = 'CAMPUS'");
    }
}
