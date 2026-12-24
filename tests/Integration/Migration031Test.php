<?php
declare(strict_types=1);

namespace Tests\Integration;

/** Migration 031 on an older database: the two AC rules and sites.auto_rules, as seed.sql and schema.sql have them; runs twice. */
final class Migration031Test extends DatabaseTestCase
{
    private const FILE = '/database/migrations/031_empty_room_ac_and_place_rules.sql';

    /** @return list<array<string, mixed>> */
    private function rules(): array
    {
        return $this->pdo()->query('SELECT name, condition_key, action_key, priority, grace_minutes, enabled, created_by FROM rules ORDER BY priority, name')->fetchAll();
    }

    private function sites(): string
    {
        return (string) $this->pdo()->query('SHOW CREATE TABLE sites')->fetch(\PDO::FETCH_NUM)[1];
    }

    public function testMatchesTheSeedAndTheSchemaAndRunsTwice(): void
    {
        $pdo = $this->pdo();
        $rules = $this->rules();
        $sites = $this->sites();
        $pdo->exec("DELETE FROM rules WHERE action_key IN ('AC_OFF_EMPTY', 'AC_ON_RETURN')");
        $pdo->exec('ALTER TABLE sites DROP COLUMN auto_rules');
        for ($run = 1; $run <= 2; $run++) {
            self::runSqlFile(dirname(__DIR__, 2) . self::FILE);
            self::assertSame($rules, $this->rules(), "run $run");
            self::assertSame($sites, $this->sites(), "run $run");
        }
    }

    public function testARuleTheOperatorChangedIsKept(): void
    {
        $pdo = $this->pdo();
        $pdo->exec("UPDATE rules SET name = 'Our AC rule', enabled = 0 WHERE action_key = 'AC_OFF_EMPTY'");
        $before = $this->rules();
        self::runSqlFile(dirname(__DIR__, 2) . self::FILE);
        self::assertSame($before, $this->rules());
    }

    public function testANameThatIsTakenDoesNotStopTheRule(): void
    {
        $pdo = $this->pdo();
        $pdo->exec("DELETE FROM rules WHERE action_key IN ('AC_OFF_EMPTY', 'AC_ON_RETURN')");
        $pdo->exec("INSERT INTO rules (name, condition_key, action_key, priority, grace_minutes, enabled) VALUES ('AC off in empty zones', 'ZONE_EMPTY', 'LIGHTS_OFF', 50, 5, 0)");
        for ($run = 1; $run <= 2; $run++) {
            self::runSqlFile(dirname(__DIR__, 2) . self::FILE);
            self::assertSame(['AC off in empty zones (built in)'], $pdo->query("SELECT name FROM rules WHERE action_key = 'AC_OFF_EMPTY'")->fetchAll(\PDO::FETCH_COLUMN));
        }
    }
}
