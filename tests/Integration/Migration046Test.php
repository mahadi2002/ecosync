<?php
declare(strict_types=1);

namespace Tests\Integration;

/** Migration 046 adds the monthly price steps, keeps all data, is safe to run twice and matches schema.sql. */
final class Migration046Test extends DatabaseTestCase
{
    /** @return list<array<string, mixed>> */
    private function columns(): array
    {
        return $this->pdo()->query("SELECT TABLE_NAME, COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT, COLUMN_COMMENT, COLUMN_KEY FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ('tariff_slabs') ORDER BY TABLE_NAME, COLUMN_NAME")->fetchAll(\PDO::FETCH_ASSOC);
    }

    public function testUpgradesAnOlderDatabaseRunsTwiceAndAgreesWithTheSchema(): void
    {
        $fromSchema = $this->columns();
        $devices = $this->pdo()->query('SELECT id, name, state FROM devices ORDER BY id')->fetchAll(\PDO::FETCH_ASSOC);
        $list = 'SELECT * FROM tariff_slabs ORDER BY lifeline, upto_kwh';
        $slabs = $this->pdo()->query($list)->fetchAll(\PDO::FETCH_ASSOC);
        self::assertCount(7, $slabs);
        $this->pdo()->exec('DROP TABLE tariff_slabs');
        $this->pdo()->exec('DELETE FROM settings WHERE setting_key IN (\'home_demand_bdt_per_kw\', \'vat_percent\')');
        self::assertNotSame($fromSchema, $this->columns());
        foreach ([1, 2] as $run) {
            self::runSqlFile(dirname(__DIR__, 2) . '/database/migrations/046_tariff_slabs.sql');
            self::assertSame($fromSchema, $this->columns(), "run $run");
        }
        self::assertSame($devices, $this->pdo()->query('SELECT id, name, state FROM devices ORDER BY id')->fetchAll(\PDO::FETCH_ASSOC), 'no data lost');
        self::assertSame($slabs, $this->pdo()->query($list)->fetchAll(\PDO::FETCH_ASSOC), 'the same prices as in seed.sql');
    }
}
