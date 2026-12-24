<?php

declare(strict_types=1);

namespace Tests\Site;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Site\Recorder\Recorder;

require_once __DIR__ . '/../../site/recorder/Recorder.php';

/** The demo recorder (SCRUM-68). Needs the test database like the Integration suite; TEST_DB_REQUIRED=1 makes a missing one a failure. */
final class RecorderTest extends TestCase
{
    private const FILES = ['timeline.json', 'refusals.json', 'checkin.json', 'extras.json'];

    /** @var array<string, array<string, string>> run label => file => bytes, shared by the tests of this class */
    private static array $runs = [];
    private static string $tmp;

    public static function setUpBeforeClass(): void
    {
        self::$tmp = sys_get_temp_dir() . '/recorder_' . bin2hex(random_bytes(6));
        mkdir(self::$tmp, 0777, true);
    }

    public static function tearDownAfterClass(): void
    {
        foreach (glob(self::$tmp . '/*/*') ?: [] as $file) {
            unlink($file);
        }
        foreach (glob(self::$tmp . '/*') ?: [] as $dir) {
            rmdir($dir);
        }
        rmdir(self::$tmp);
    }

    public function testRefusesTheRealDatabaseName(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new Recorder('ecosync', 'u', 'p');
    }

    #[DataProvider('badNames')]
    public function testRefusesNamesWithoutTheTestPrefix(string $name): void
    {
        $this->expectException(InvalidArgumentException::class);
        new Recorder($name, 'u', 'p');
    }

    /** @return array<string, array{string}> */
    public static function badNames(): array
    {
        return [
            'empty' => [''],
            'plain test name' => ['ecosync_test'],
            'other prefix' => ['ecosync_prod'],
            'prefix inside' => ['x_ecosync_test_a'],
            'backtick' => ['ecosync_test_a`b'],
            'space' => ['ecosync_test_a b'],
        ];
    }

    public function testRefusingTheRealNameWritesNothing(): void
    {
        $out = self::$tmp . '/refused';
        try {
            (new Recorder('ecosync', 'u', 'p'))->record($out);
        } catch (InvalidArgumentException) {
        }
        $this->assertDirectoryDoesNotExist($out);
    }

    public function testOutputFilesExistAndParse(): void
    {
        $run = $this->run1();
        foreach (self::FILES as $file) {
            $this->assertArrayHasKey($file, $run);
            $this->assertIsArray(json_decode($run[$file], true, 512, JSON_THROW_ON_ERROR), $file);
        }
    }

    public function testTwoRunsGiveIdenticalBytes(): void
    {
        $a = $this->run1();
        $b = $this->runTwo();
        foreach (self::FILES as $file) {
            $this->assertSame($a[$file], $b[$file], $file);
        }
    }

    public function testFilesAreNotPrettyPrinted(): void
    {
        foreach ($this->run1() as $name => $bytes) {
            $this->assertStringNotContainsString("\n  ", $bytes, $name);
            $this->assertSame(1, substr_count(rtrim($bytes, "\n"), "\n") + 1, "$name is one line");
        }
    }

    public function testTimelineStartsFullAndKeepsOnlyChanges(): void
    {
        $timeline = json_decode($this->run1()['timeline.json'], true, 512, JSON_THROW_ON_ERROR);
        $this->assertGreaterThan(1, count($timeline));
        // Size budget. SCRUM-85 added best_window to the dashboard; SCRUM-110 the site, floor and unit of each zone;
        // the empty-room AC rules more state changes.
        $this->assertLessThan(400_000, strlen($this->run1()['timeline.json']), 'size budget');

        $first = $timeline[0];
        foreach (['minute', 'sim_time', 'occupancy', 'events', 'rule_decisions', 'dashboard', 'zones', 'devices'] as $key) {
            $this->assertArrayHasKey($key, $first, "first entry has $key");
        }
        $this->assertSame(0, $first['minute']);

        $seen = $first;
        $lastMinute = 0;
        for ($i = 1; $i < count($timeline); $i++) {
            $entry = $timeline[$i];
            $this->assertGreaterThan($lastMinute, $entry['minute'], 'minutes strictly increase');
            $lastMinute = $entry['minute'];
            foreach ($entry as $key => $value) {
                if ($key === 'minute' || $key === 'sim_time') {
                    continue;
                }
                $this->assertNotSame($seen[$key] ?? null, $value, "entry $i repeats unchanged field $key");
                $seen[$key] = $value;
            }
            $changed = array_diff(array_keys($entry), ['minute', 'sim_time']);
            $this->assertNotEmpty($changed, "entry $i holds a change");
        }
    }

    public function testGeneratedAtIsStripped(): void
    {
        $this->assertStringNotContainsString('generated_at', $this->run1()['timeline.json']);
    }

    public function testRefusalsHold403And409AndAllowedMoves(): void
    {
        $refusals = json_decode($this->run1()['refusals.json'], true, 512, JSON_THROW_ON_ERROR);
        $statuses = [];
        $allowed = 0;
        foreach ($refusals as $key => $answer) {
            if ($answer === null) {
                $allowed++;
                continue;
            }
            $this->assertSame(['message', 'status'], $this->sorted(array_keys($answer)), $key);
            $statuses[$answer['status']] = ($statuses[$answer['status']] ?? 0) + 1;
        }
        $this->assertArrayHasKey(403, $statuses);
        $this->assertArrayHasKey(409, $statuses);
        $this->assertSame([403, 409], $this->sorted(array_keys($statuses)));
        $this->assertGreaterThan(0, $allowed);

        $this->assertSame(403, $refusals['ON>OFF|1|IT_LOAD']['status']);
        $this->assertSame('Safety-critical devices can only be switched off by the owner of their Space', $refusals['ON>OFF|1|IT_LOAD']['message']);
        $this->assertNull($refusals['ON>OFF|0|IT_LOAD']);
        $this->assertSame(409, $refusals['THROTTLED>ON|0|HVAC']['status']);
        $this->assertSame('A THROTTLED device cannot be switched ON by hand', $refusals['THROTTLED>ON|0|HVAC']['message']);
    }

    public function testCheckinHoldsFixedTokensAndTheBadTokenMessage(): void
    {
        $checkin = json_decode($this->run1()['checkin.json'], true, 512, JSON_THROW_ON_ERROR);
        $this->assertCount(5, $checkin['tokens'], 'four rooms and the EV bay');
        foreach ($checkin['tokens'] as $token => $zone) {
            $this->assertMatchesRegularExpression('/^demo[0-9]{28}$/', (string) $token);
            $this->assertNotSame('', $zone);
        }
        $this->assertContains('Room 301', $checkin['tokens']);
        $this->assertSame(
            ['status' => 404, 'message' => 'This QR code is not valid. Scan the code on the room door again.'],
            $checkin['bad_token']
        );
    }

    public function testExtrasHoldRulesAlertsActivityAndSavings(): void
    {
        $extras = json_decode($this->run1()['extras.json'], true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame(['rules', 'alerts', 'activity', 'savings', 'scenarios', 'whatif'], array_keys($extras));
        // SCRUM-84: per scenario, the Planner's answer for all rules, none and each rule alone
        $this->assertCount(count($extras['scenarios']) * (count($extras['rules']) + 2), $extras['whatif']);
        $all = $extras['whatif'][0];
        $ids = array_column($extras['rules'], 'id'); // the page lists them by priority, the Planner's answer by id
        sort($ids);
        $this->assertSame($ids, $all['rule_ids']);
        $this->assertEqualsWithDelta($extras['savings']['latest']['saved_kwh'], $all['answer']['saved_kwh'], 0.005, 'all rules = the savings run');
        $this->assertSame(0.0, $extras['whatif'][1]['answer']['saved_kwh'], 'no rule saves nothing');
        $this->assertNotEmpty($extras['rules']);
        $this->assertNotEmpty($extras['alerts']);
        $this->assertLessThan(200, count($extras['alerts']));
        $this->assertNotEmpty($extras['activity']);
        foreach ($extras['alerts'] as $alert) {
            $this->assertSame($alert['sim_time'], $alert['created_at']);
            // nobody opened the alerts; only an after-hours question that was settled is read already
            $settled = $alert['type'] === 'AFTER_HOURS' && !in_array($alert['action_status'], [null, 'PENDING'], true);
            $this->assertSame($settled, $alert['is_read'], $alert['message']);
        }
        $times = array_column($extras['alerts'], 'sim_time');
        $sorted = $times;
        rsort($sorted);
        $this->assertSame($sorted, $times, 'alerts are newest first');
        $this->assertIsArray($extras['savings']['latest']);
        $this->assertNotEmpty($extras['savings']['runs']);
    }

    public function testNoEmailsOrSecretsInTheOutput(): void
    {
        foreach ($this->run1() as $name => $bytes) {
            $this->assertStringNotContainsString('@', $bytes, $name);
            $this->assertStringNotContainsString('password', strtolower($bytes), $name);
            $this->assertStringNotContainsString('superadmin', strtolower($bytes), $name);
        }
        // the only tokens are the fixed demo ones
        $found = [];
        foreach ($this->run1() as $bytes) {
            preg_match_all('/"qr_token":"([^"]*)"/', $bytes, $m);
            $found = array_merge($found, $m[1]);
        }
        $this->assertNotEmpty($found);
        foreach ($found as $token) {
            $this->assertMatchesRegularExpression('/^demo[0-9]{28}$/', $token);
        }
    }

    /** @return array<string, string> */
    private function run1(): array
    {
        return self::$runs['one'] ??= $this->runRecorder('one');
    }

    /** @return array<string, string> */
    private function runTwo(): array
    {
        return self::$runs['two'] ??= $this->runRecorder('two');
    }

    /** @return array<string, string> */
    private function runRecorder(string $label): array
    {
        $name = (string) getenv('TEST_DB_NAME');
        if (!str_starts_with($name, 'ecosync_test_')) {
            $this->markTestSkipped('Set TEST_DB_NAME to an ecosync_test_* database for the recorder tests.');
        }
        $recorder = new Recorder(
            $name,
            (string) getenv('TEST_DB_USER'),
            (string) getenv('TEST_DB_PASS'),
            (string) (getenv('TEST_DB_HOST') ?: '127.0.0.1'),
            (int) (getenv('TEST_DB_PORT') ?: 3306),
        );
        $out = self::$tmp . '/' . $label;
        try {
            $recorder->record($out);
        } catch (\PDOException $e) {
            if (getenv('TEST_DB_REQUIRED') === '1') {
                $this->fail('Test database not reachable: ' . $e->getMessage());
            }
            $this->markTestSkipped('No test database (' . $e->getMessage() . ')');
        }
        $files = [];
        foreach (self::FILES as $file) {
            $files[$file] = (string) file_get_contents("$out/$file");
        }
        return $files;
    }

    /**
     * @param array<int, int|string> $values
     * @return array<int, int|string>
     */
    private function sorted(array $values): array
    {
        sort($values);
        return $values;
    }
}
