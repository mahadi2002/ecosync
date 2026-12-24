<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Exceptions\ConflictException;
use App\Exceptions\ValidationException;
use App\Repositories\SavingsRepository;
use App\Services\SavingsCalculatorFactory;

/** SCRUM-83: the what-if replays a chosen set of rules on a chosen scenario and changes nothing. */
final class WhatIfTest extends DatabaseTestCase
{
    /** @var list<array<string, mixed>>|null device states as seeded */
    private static ?array $seedDevices = null;

    protected function setUp(): void
    {
        $pdo = $this->pdo();
        self::$seedDevices ??= $pdo->query('SELECT id, state, override_until, setpoint_c FROM devices ORDER BY id')->fetchAll();
        $restore = $pdo->prepare('UPDATE devices SET state = ?, override_until = ?, setpoint_c = ? WHERE id = ?');
        foreach (self::$seedDevices as $row) {
            $restore->execute([$row['state'], $row['override_until'], $row['setpoint_c'], $row['id']]);
        }
        $pdo->exec('UPDATE rules SET enabled = 1');
        $pdo->exec('DELETE FROM savings_runs');
        $pdo->exec("UPDATE sim_state SET scenario_id = (SELECT id FROM scenarios WHERE csv_path = 'uiu-weekday.csv'),
                    sim_time = '2026-12-21 08:15:00', running = 0, last_tick_real = NULL");
    }

    private function ruleId(string $actionKey): int
    {
        $stmt = $this->pdo()->prepare('SELECT id FROM rules WHERE action_key = ?');
        $stmt->execute([$actionKey]);
        return (int) $stmt->fetchColumn();
    }

    /** @param list<int> $ids */
    private function whatIf(array $ids, string $scenario = 'uiu-weekday.csv'): array
    {
        return SavingsCalculatorFactory::whatIf($this->pdo(), $ids)->whatIf($scenario);
    }

    /** Row count and a checksum of every table a replay touches. */
    private function fingerprint(): array
    {
        $out = [];
        foreach (['devices', 'sim_state', 'device_state_log', 'energy_readings', 'savings_runs', 'occupancy_log', 'zones', 'alerts', 'rules'] as $table) {
            $out[$table] = [
                (int) $this->pdo()->query("SELECT COUNT(*) FROM $table")->fetchColumn(),
                $this->pdo()->query("CHECKSUM TABLE $table")->fetch()['Checksum'],
            ];
        }
        return $out;
    }

    public function testOneRuleSavesWhatItsShareOfTheFullRunSays(): void
    {
        $full = SavingsCalculatorFactory::create($this->pdo())->run();
        $share = array_column($full['by_rule']['rules'], 'kwh', 'rule_id');

        // a saving rule with the comfort rule that undoes it (SCRUM-90) saves its share of the full run
        foreach (['PAUSE_EV_CHARGERS' => 'RESUME_EV_CHARGERS', 'AC_OFF_EMPTY' => 'AC_ON_RETURN'] as $action => $comfort) {
            $id = $this->ruleId($action);
            $pair = $this->whatIf([$id, $this->ruleId($comfort)]);
            self::assertEqualsWithDelta($share[$id], $pair['saved_kwh'] + $pair['held_back']['kwh'], 0.05, $action);
            self::assertSame($action === 'PAUSE_EV_CHARGERS', $pair['held_back']['kwh'] > 0.0, 'only a paused charger is held back');
            self::assertSame($full['baseline_kwh'], $pair['baseline_kwh'], 'the same baseline');
            self::assertSame([$id, $this->ruleId($comfort)], array_column($pair['by_rule']['rules'], 'rule_id'), 'only the chosen rules ran');
        }
        // on its own the raise also reaches the ACs of empty rooms, which the full run has off already
        self::assertSame(2.191, $this->whatIf([$this->ruleId('RAISE_AC_SETPOINT_2C'), $this->ruleId('RESTORE_AC_SETPOINT')])['saved_kwh']);
        self::assertSame(0.984, $share[$this->ruleId('RAISE_AC_SETPOINT_2C')]);
        self::assertGreaterThan($share[$this->ruleId('PAUSE_EV_CHARGERS')], $this->whatIf([$this->ruleId('PAUSE_EV_CHARGERS')])['held_back']['kwh'],
            'without the resume the charger stays paused all evening');
    }

    public function testTheAnswerHasTheAgreedShapeAndAllRulesMatchTheFullRun(): void
    {
        $full = SavingsCalculatorFactory::create($this->pdo())->run();
        $all = $this->whatIf(array_map('intval', $this->pdo()->query('SELECT id FROM rules')->fetchAll(\PDO::FETCH_COLUMN)));

        self::assertSame(['baseline_kwh', 'automated_kwh', 'saved_kwh', 'kg', 'bdt', 'held_back', 'by_rule', 'price_note', 'scenario', 'coverage'], array_keys($all));
        self::assertSame($full['saved_kwh'], $all['saved_kwh']);
        self::assertSame($full['co2_saved_kg'], $all['kg']);
        self::assertSame($full['bdt_saved'], $all['bdt']);
        self::assertSame('UIU weekday', $all['scenario']['name']);
        self::assertSame('uiu-weekday.csv', $all['scenario']['file']);
    }

    public function testNoRulesSavesNothingAndADisabledRuleStillRuns(): void
    {
        self::assertSame(0.0, $this->whatIf([])['saved_kwh']);

        $ev = $this->ruleId('PAUSE_EV_CHARGERS');
        $this->pdo()->exec("UPDATE rules SET enabled = 0 WHERE id = $ev");
        self::assertGreaterThan(20.0, $this->whatIf([$ev])['held_back']['kwh'], 'a what-if is for rules that are not on yet');
    }

    public function testAWhatIfLeavesEveryTableAsItWas(): void
    {
        // Something to keep: a manual switch, a rule log row, a stored run.
        $pdo = $this->pdo();
        $pdo->exec("UPDATE devices SET state = 'OFF', override_until = '2026-12-21 09:00:00' WHERE name = 'Lights-301'");
        $pdo->exec("INSERT INTO device_state_log (device_id, from_state, to_state, source, sim_time)
                    SELECT id, 'ON', 'OFF', 'MANUAL', '2026-12-21 08:10:00' FROM devices WHERE name = 'Lights-301'");
        SavingsCalculatorFactory::create($pdo)->run();
        $before = $this->fingerprint();

        $this->whatIf([1, 2, 3, 4, 5]);
        $this->whatIf([3]);

        self::assertSame($before, $this->fingerprint());
    }

    public function testAnUnknownScenarioOrAPathIsRefused(): void
    {
        foreach (['../../etc/passwd', 'uiu-weekday', 'nope.csv', '/etc/hosts', 'UIU-WEEKDAY.CSV '] as $file) {
            try {
                $this->whatIf([1], $file);
                self::fail("$file was accepted");
            } catch (ValidationException) {
                self::assertTrue(true);
            }
        }
    }

    public function testRuleIdsMustBeAShortListOfExistingRules(): void
    {
        foreach ([null, 'all', [0], [-1], ['1'], [1.5], [999999], ['a' => 1], array_fill(0, 101, 1)] as $bad) {
            try {
                SavingsCalculatorFactory::whatIf($this->pdo(), $bad);
                self::fail(json_encode($bad) . ' was accepted');
            } catch (ValidationException) {
                self::assertTrue(true);
            }
        }
        self::assertSame(0.0, $this->whatIf([3, 3])['saved_kwh'] - $this->whatIf([3])['saved_kwh'], 'a repeated id counts once');
    }

    public function testOneAtATime(): void
    {
        $other = new SavingsRepository(new \PDO(
            sprintf('mysql:host=%s;port=%s;dbname=%s', getenv('TEST_DB_HOST'), getenv('TEST_DB_PORT'), getenv('TEST_DB_NAME')),
            (string) getenv('TEST_DB_USER'),
            (string) getenv('TEST_DB_PASS'),
        ));
        self::assertTrue($other->acquireLock());
        try {
            $this->expectException(ConflictException::class);
            $this->whatIf([1]);
        } finally {
            $other->releaseLock();
        }
    }

    public function testRefusedWhileTheClockRuns(): void
    {
        $this->pdo()->exec('UPDATE sim_state SET running = 1');
        try {
            $this->expectException(ConflictException::class);
            $this->whatIf([1]);
        } finally {
            $this->pdo()->exec('UPDATE sim_state SET running = 0');
        }
    }

    public function testEveryScenarioAnswersAndAHolidaySavesLessThanAnExamWeek(): void
    {
        $files = $this->pdo()->query('SELECT csv_path FROM scenarios ORDER BY id')->fetchAll(\PDO::FETCH_COLUMN);
        $all = array_map('intval', $this->pdo()->query('SELECT id FROM rules')->fetchAll(\PDO::FETCH_COLUMN));
        $saved = [];
        foreach ($files as $file) {
            $answer = $this->whatIf($all, $file);
            $saved[$file] = $answer['saved_kwh'];
            self::assertGreaterThan(0.0, $answer['baseline_kwh'], $file);
            self::assertGreaterThanOrEqual(0.0, $saved[$file], $file);
        }
        if (!isset($saved['uiu-holiday.csv'], $saved['uiu-exam-week.csv'])) {
            self::markTestIncomplete('The exam-week and holiday days come with SCRUM-82');
        }
        // On the holiday only the always-on rack and switch draw power, so the rules have nothing to save.
        self::assertGreaterThan(0.0, $saved['uiu-weekday.csv']);
        self::assertGreaterThan(0.0, $saved['uiu-exam-week.csv']);
        self::assertLessThan($saved['uiu-exam-week.csv'], $saved['uiu-holiday.csv']);
    }

    /** The planner always sends every enabled rule for "the rules on now", so an 11th rule must not break it. */
    public function testAnElevenRuleListIsCompared(): void
    {
        $pdo = $this->pdo();
        $pdo->exec("INSERT INTO rules (name, condition_key, action_key, priority, grace_minutes, enabled)
                    SELECT 'QA eleventh', condition_key, action_key, 99, grace_minutes, 1 FROM rules ORDER BY id LIMIT 1");
        $id = (int) $pdo->lastInsertId();
        try {
            $ids = array_map('intval', $pdo->query('SELECT id FROM rules')->fetchAll(\PDO::FETCH_COLUMN));
            self::assertGreaterThan(10, count($ids));
            self::assertGreaterThan(0, $this->whatIf($ids)['saved_kwh']);
        } finally {
            $pdo->exec("DELETE FROM rules WHERE id = $id");
        }
    }
}
