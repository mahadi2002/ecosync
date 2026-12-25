<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Simulation\ScenarioLoader;
use PDOException;

/** SCRUM-25 and SCRUM-30: Sprint 3 tables, seed data and the shipped scenario. */
final class Sprint3SchemaTest extends DatabaseTestCase
{
    public function testFourFr10RulesAreSeededInPriorityOrder(): void
    {
        $rules = $this->pdo()->query(
            'SELECT condition_key, action_key, grace_minutes, enabled, created_by IS NOT NULL AS has_owner
             FROM rules ORDER BY priority, id'
        )->fetchAll();

        self::assertSame(
            ['PAUSE_EV_CHARGERS', 'RAISE_AC_SETPOINT_2C', 'PAUSE_EV_AT_PEAK', 'LIGHTS_OFF', 'START_DEFERRED_LOADS', 'LIGHTS_ON_OCCUPIED',
             'RESUME_EV_CHARGERS', 'RESTORE_AC_SETPOINT', 'AC_ON_OCCUPIED', 'RUN_ON_SURPLUS_SOLAR', // CR-003 adds the peak (2) and surplus (9) rules
             'AC_OFF_EMPTY', 'AC_ON_RETURN'], // the ACs of empty rooms (10 and 11)
            array_column($rules, 'action_key')
        );
        self::assertSame(30, (int) $rules[3]['grace_minutes']);
        foreach ($rules as $rule) {
            self::assertSame(1, (int) $rule['enabled']);
            self::assertSame(1, (int) $rule['has_owner']);
        }
    }

    public function testSimStateAllowsOnlyTwoClocks(): void
    {
        $this->expectException(PDOException::class);
        $this->pdo()->exec("INSERT INTO sim_state (id, sim_time) VALUES (3, '2026-12-21 00:00:00')");
    }

    public function testSimSpeedMustBe1Or10Or60(): void
    {
        $this->expectException(PDOException::class);
        $this->pdo()->exec('UPDATE sim_state SET speed = 5 WHERE id = 1');
    }

    public function testDeletingARuleKeepsItsLogRows(): void
    {
        $pdo = $this->pdo();
        $pdo->exec("INSERT INTO rules (name, condition_key, action_key, priority) VALUES ('Temp rule', 'ZONE_EMPTY', 'LIGHTS_OFF', 9)");
        $ruleId = (int) $pdo->lastInsertId();
        $pdo->exec("INSERT INTO device_state_log (device_id, from_state, to_state, source, rule_id)
                    SELECT id, 'ON', 'OFF', 'RULE', $ruleId FROM devices WHERE name = 'Lights-301'");
        $logId = (int) $pdo->lastInsertId();

        $pdo->exec("DELETE FROM rules WHERE id = $ruleId");

        $row = $pdo->query("SELECT rule_id FROM device_state_log WHERE id = $logId")->fetch();
        self::assertNotFalse($row);
        self::assertNull($row['rule_id']);
    }

    public function testLogRowCannotPointAtAMissingRule(): void
    {
        $this->expectException(PDOException::class);
        $this->pdo()->exec("INSERT INTO device_state_log (device_id, from_state, to_state, source, rule_id)
                            SELECT id, 'ON', 'OFF', 'RULE', 99999 FROM devices LIMIT 1");
    }

    public function testMigration003RunsCleanlyOnAnUpToDateDatabase(): void
    {
        self::runSqlFile(dirname(__DIR__, 2) . '/database/migrations/003_sprint3_tables.sql');

        self::assertSame(12, (int) $this->pdo()->query('SELECT COUNT(*) FROM rules WHERE name NOT LIKE \'Temp%\'')->fetchColumn(), 'the seed\'s 12 rules; 003 adds none');
        self::assertSame(3, (int) $this->pdo()->query('SELECT COUNT(*) FROM scenarios')->fetchColumn(), 'weekday, exam week, holiday (SCRUM-82)');
        self::assertSame(2, (int) $this->pdo()->query('SELECT COUNT(*) FROM sim_state')->fetchColumn());
    }

    public function testEveryTargetInTheShippedScenarioExists(): void
    {
        $pdo = $this->pdo();
        $csv = (string) $pdo->query("SELECT csv_path FROM scenarios WHERE name = 'UIU weekday'")->fetchColumn();
        $rows = (new ScenarioLoader(dirname(__DIR__, 2) . '/scenarios'))->load($csv);

        $zones = $pdo->query('SELECT name FROM zones')->fetchAll(\PDO::FETCH_COLUMN);
        $devices = $pdo->query('SELECT name FROM devices')->fetchAll(\PDO::FETCH_COLUMN);

        self::assertSame([], ScenarioLoader::unknownTargets($rows, $zones, $devices));
    }

    public function testShippedReadingsStayWithinTheDatabaseLimit(): void
    {
        $rows = (new ScenarioLoader(dirname(__DIR__, 2) . '/scenarios'))->load('uiu-weekday.csv');
        $stmt = $this->pdo()->prepare(
            'INSERT INTO energy_readings (device_id, watts, sim_time)
             SELECT id, ?, ? FROM devices WHERE name = ?'
        );
        $inserted = 0;
        foreach ($rows as $r) {
            if ($r->type === 'reading') {
                $stmt->execute([$r->value, '2026-12-21 ' . $r->time() . ':00', $r->target]);
                $inserted += $stmt->rowCount();
            }
        }
        self::assertGreaterThan(20, $inserted);
    }
}
