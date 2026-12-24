<?php

declare(strict_types=1);

namespace Site\Recorder;

use App\Exceptions\HttpException;
use App\Repositories\ActivityRepository;
use App\Repositories\AlertRepository;
use App\Repositories\DashboardRepository;
use App\Repositories\DeviceRepository;
use App\Repositories\ExternalCacheRepository;
use App\Repositories\OccupancyRepository;
use App\Repositories\RuleRepository;
use App\Repositories\SettingsRepository;
use App\Repositories\ZoneRepository;
use App\Services\ActivityService;
use App\Services\AlertService;
use App\Services\DashboardService;
use App\Services\DeviceService;
use App\Services\DeviceToggleService;
use App\Services\OccupancyService;
use App\Services\RuleService;
use App\Services\SavingsCalculatorFactory;
use App\Simulation\SimulationEngine;
use App\Simulation\SimulationEngineFactory;
use DateTimeImmutable;
use InvalidArgumentException;
use PDO;
use ReflectionMethod;
use RuntimeException;

/**
 * Records the demo day for the showcase site (SCRUM-68): runs the app's own classes on a
 * throwaway database and writes timeline.json, refusals.json, checkin.json and extras.json
 * (rules, alerts, activity and one savings run for the Reports, Alerts and Rules pages).
 */
final class Recorder
{
    private const ROOT = __DIR__ . '/../..';
    private const FIXED_CREATED_AT = '2026-12-21 00:00:00';
    private const STATES = ['ON', 'OFF', 'THROTTLED', 'PAUSED'];
    private const TARGETS = ['ON', 'OFF'];
    private const CATEGORIES = ['HVAC', 'LIGHTING', 'EV_CHARGER', 'IT_LOAD'];
    /** Keys of an entry that are compared with the last saved value. */
    private const TRACKED = ['occupancy', 'events', 'rule_decisions', 'dashboard', 'zones', 'devices'];
    /** Device fields the demo pages do not read (SCRUM-111); left out so timeline.json stays in its size budget. */
    private const UNUSED_DEVICE_FIELDS = ['watt_source', 'energy_basis'];

    public function __construct(
        private readonly string $dbName,
        private readonly string $user,
        private readonly string $pass,
        private readonly string $host = '127.0.0.1',
        private readonly int $port = 3306,
    ) {
        self::assertSafeDbName($dbName);
    }

    /** Only throwaway databases: never "ecosync", and a plain name so it can be quoted safely. */
    public static function assertSafeDbName(string $name): void
    {
        if (preg_match('/^ecosync_test_[A-Za-z0-9_]+$/', $name) !== 1) {
            throw new InvalidArgumentException(
                "Refusing to record on database \"$name\": the name must start with ecosync_test_ (and never be ecosync)."
            );
        }
    }

    public function record(string $outDir): void
    {
        $pdo = $this->rebuildDatabase();
        $this->setUpDemo($pdo);

        $timeline = $this->recordTimeline($pdo);
        $refusals = $this->recordRefusals();
        $checkin = $this->recordCheckin($pdo);
        $extras = $this->recordExtras($pdo); // last: the savings run replays the day on this database

        if (!is_dir($outDir) && !mkdir($outDir, 0777, true) && !is_dir($outDir)) {
            throw new RuntimeException("Cannot create $outDir");
        }
        self::write("$outDir/timeline.json", $timeline);
        self::write("$outDir/refusals.json", $refusals);
        self::write("$outDir/checkin.json", $checkin);
        self::write("$outDir/extras.json", $extras);
    }

    /** Drops and rebuilds the throwaway database: schema, seed, then the (idempotent) migrations. */
    private function rebuildDatabase(): PDO
    {
        $pdo = new PDO(
            sprintf('mysql:host=%s;port=%d;charset=utf8mb4', $this->host, $this->port),
            $this->user,
            $this->pass,
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]
        );
        $quoted = '`' . $this->dbName . '`'; // safe: assertSafeDbName allows only [A-Za-z0-9_]
        $pdo->exec("DROP DATABASE IF EXISTS $quoted");
        $pdo->exec("CREATE DATABASE $quoted CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        $pdo->exec("USE $quoted");
        $pdo->exec("SET time_zone = '" . date('P') . "'");

        $db = self::ROOT . '/database';
        self::runSqlFile($pdo, "$db/schema.sql");
        self::runSqlFile($pdo, "$db/seed.sql");
        $migrations = glob("$db/migrations/*.sql") ?: [];
        sort($migrations);
        foreach ($migrations as $migration) {
            self::runSqlFile($pdo, $migration);
        }
        return $pdo;
    }

    /** Fixed demo tokens and dates, sample weather and carbon, clock back to 00:00 at 60x. */
    private function setUpDemo(PDO $pdo): void
    {
        $tokens = $pdo->prepare('UPDATE zones SET qr_token = ?, created_at = ?, last_occupied_at = NULL WHERE id = ?');
        foreach ($pdo->query('SELECT id FROM zones ORDER BY id')->fetchAll() as $row) {
            $tokens->execute([self::demoToken((int) $row['id']), self::FIXED_CREATED_AT, (int) $row['id']]);
        }
        $pdo->prepare('UPDATE devices SET created_at = ?')->execute([self::FIXED_CREATED_AT]);

        // Sample data from the repo, kept as "not live" (ok = 0) with its own fetch time.
        $fallback = json_decode((string) file_get_contents(self::ROOT . '/scenarios/fallback-external.json'), true, 512, JSON_THROW_ON_ERROR);
        $cache = new ExternalCacheRepository($pdo);
        $recordedAt = new DateTimeImmutable($fallback['recorded_at']);
        foreach (['WEATHER', 'CARBON'] as $source) {
            $cache->saveGood($source, $fallback[$source], $recordedAt);
            $cache->markFailed($source, $recordedAt);
        }

        $engine = $this->engine($pdo);
        $engine->reset();
        $engine->setSpeed(60);
    }

    /** 32 characters, letters and digits only, because the app's check-in accepts nothing else. */
    public static function demoToken(int $zoneId): string
    {
        return 'demo' . str_pad((string) $zoneId, 28, '0', STR_PAD_LEFT);
    }

    private function engine(PDO $pdo): SimulationEngine
    {
        // The app's own engine, so the demo shows whatever rules the app runs (SCRUM-26).
        return SimulationEngineFactory::create($pdo);
    }

    private function recordTimeline(PDO $pdo): string
    {
        $engine = $this->engine($pdo);
        $dashboard = new DashboardService(new DashboardRepository($pdo), new SettingsRepository($pdo), SimulationEngineFactory::levels($pdo));
        $zones = new ZoneRepository($pdo);
        $devices = new DeviceService(new DeviceRepository($pdo));

        $timeline = [];
        $last = [];
        $state = $engine->state();
        while (true) {
            $answers = [
                'dashboard' => self::withoutUnusedDeviceFields(self::withoutGeneratedAt($dashboard->build(new DateTimeImmutable($state['sim_time'])))),
                'zones' => $zones->findAllWithDeviceCount(),
                'devices' => array_map(self::withoutUnusedFields(...), $devices->list()),
            ];
            $now = [
                'occupancy' => $state['occupancy'],
                'events' => $state['events'],
                'rule_decisions' => $state['rule_decisions'],
            ] + $answers;

            $entry = ['minute' => intdiv(SimulationEngine::secondOfDay($state['sim_time']), 60), 'sim_time' => $state['sim_time']];
            foreach (self::TRACKED as $key) {
                if (!array_key_exists($key, $last) || $last[$key] !== $now[$key]) {
                    $entry[$key] = $now[$key];
                }
            }
            $hasEvents = $state['events'] !== [] || $state['rule_decisions'] !== [];
            // Energy totals change every minute; between events keep one entry per half hour,
            // so the file stays small (demo-api.js lays entries over each other).
            $sample = $entry['minute'] % 30 === 0 || $state['day_over'];
            if ($last === [] || $hasEvents || (count($entry) > 2 && $sample)) {
                $timeline[] = $entry;
                $last = array_intersect_key($now, array_flip(self::TRACKED));
            }
            if ($state['day_over']) {
                break;
            }
            $state = $engine->step(1);
        }
        return self::encode($timeline);
    }

    /** Every from x to x safety-critical x category as a visitor who does not own the Space: null (allowed) or { status, message }. */
    private function recordRefusals(): string
    {
        // Named arguments: the parameter order changed when the category check arrived (SCRUM-13).
        $params = array_map(
            static fn (\ReflectionParameter $p): string => $p->getName(),
            (new ReflectionMethod(DeviceToggleService::class, 'checkManualChange'))->getParameters()
        );
        $takesCategory = in_array('category', $params, true);
        $refusals = [];
        foreach (self::STATES as $from) {
            foreach (self::TARGETS as $to) {
                foreach ([0, 1] as $safety) {
                    foreach (self::CATEGORIES as $category) {
                        // CR-002 replaced the role with whether the person owns the Space; the demo visitor does not.
                        $args = ['from' => $from, 'to' => $to, 'safetyCritical' => $safety === 1]
                            + (in_array('isOwner', $params, true) ? ['isOwner' => false] : ['role' => 'ADMIN']);
                        if ($takesCategory) {
                            $args['category'] = $category;
                        }
                        $answer = null;
                        // The app answers "already in that state" before it checks anything, so no check runs.
                        if ($from !== $to) {
                            try {
                                DeviceToggleService::checkManualChange(...$args);
                            } catch (HttpException $e) {
                                $answer = ['status' => $e->status, 'message' => $e->getMessage()];
                            }
                        }
                        $refusals["$from>$to|$safety|$category"] = $answer;
                    }
                }
            }
        }
        return self::encode($refusals);
    }

    private function recordCheckin(PDO $pdo): string
    {
        $service = new OccupancyService(new OccupancyRepository($pdo));
        $tokens = [];
        foreach ($pdo->query('SELECT id FROM zones ORDER BY id')->fetchAll() as $row) {
            $token = self::demoToken((int) $row['id']);
            $tokens[$token] = $service->lookup($token)['zone']['name'];
        }
        $bad = ['status' => 0, 'message' => ''];
        try {
            $service->lookup('not-a-demo-token');
        } catch (HttpException $e) {
            $bad = ['status' => $e->status, 'message' => $e->getMessage()];
        }
        return self::encode(['tokens' => $tokens, 'bad_token' => $bad]);
    }

    /**
     * What the Reports, Alerts and Rules pages ask for, as the app answers it after the
     * recorded day. Real-clock times (created_at, updated_at, at) are replaced by the
     * simulated time or the fixed date, so two runs give the same bytes.
     */
    private function recordExtras(PDO $pdo): string
    {
        $rules = array_map(static function (array $rule): array {
            $rule['created_at'] = self::FIXED_CREATED_AT;
            $rule['updated_at'] = self::FIXED_CREATED_AT;
            return $rule;
        }, (new RuleService(new RuleRepository($pdo)))->list());

        $alerts = array_map(static function (array $alert): array {
            $alert['created_at'] = $alert['sim_time'] ?? self::FIXED_CREATED_AT;
            return $alert;
        }, (new AlertService(new AlertRepository($pdo)))->list(AlertService::MAX_LIMIT, false));
        if (count($alerts) >= AlertService::MAX_LIMIT) {
            throw new RuntimeException('The recorded day raised ' . AlertService::MAX_LIMIT . '+ alerts: the demo would miss some.');
        }
        usort($alerts, static fn (array $a, array $b): int => [$b['sim_time'], $b['id']] <=> [$a['sim_time'], $a['id']]);

        $feed = (new ActivityService(new ActivityRepository($pdo)))->feed(null, (string) ActivityService::MAX_LIMIT);
        if (count($feed['items']) >= ActivityService::MAX_LIMIT) {
            throw new RuntimeException('The recorded day has ' . ActivityService::MAX_LIMIT . '+ state changes: the demo would miss some.');
        }
        $activity = array_map(static function (array $item): array {
            $item['at'] = $item['sim_time'] ?? self::FIXED_CREATED_AT;
            return $item;
        }, $feed['items']);

        // One savings run at a time per database server: wait here (up to 15 minutes) for another program's run instead
        // of losing the recorded day. The runs below take the same lock again, which MariaDB allows on one connection.
        $pdo->query("SELECT GET_LOCK('ecosync_savings_run', 900)")->closeCursor();
        $savings = SavingsCalculatorFactory::create($pdo);
        $savings->run();
        $history = $savings->history();
        $fix = static function (array $run): array {
            $run['created_at'] = self::FIXED_CREATED_AT;
            return $run;
        };
        $history['runs'] = array_map($fix, $history['runs']);
        $history['latest'] = $history['latest'] === null ? null : $fix($history['latest']);

        return self::encode([
            'rules' => $rules, 'alerts' => $alerts, 'activity' => $activity, 'savings' => $history,
            ...$this->recordWhatIfs($pdo, array_map(static fn (array $r): int => (int) $r['id'], $rules)),
        ]);
    }

    /**
     * The Planner page (SCRUM-84) in the online demo: the scenarios, and one what-if answer per
     * scenario for every rule, no rule, and each rule alone. Any other set of ticked rules gets the
     * demo's "not recorded" message: every subset would be thousands of replays per scenario.
     *
     * @param list<int> $ruleIds
     * @return array{scenarios: list<array{id: int, name: string, file: string}>, whatif: list<array{scenario: string, rule_ids: list<int>, answer: array<string, mixed>}>}
     */
    private function recordWhatIfs(PDO $pdo, array $ruleIds): array
    {
        sort($ruleIds);
        $scenarios = (new \App\Repositories\SimulationRepository($pdo))->scenarios();
        $sets = [$ruleIds, [], ...array_map(static fn (int $id): array => [$id], $ruleIds)];
        $whatIf = [];
        foreach ($scenarios as $scenario) {
            foreach ($sets as $set) {
                $whatIf[] = [
                    'scenario' => $scenario['file'],
                    'rule_ids' => $set,
                    'answer' => SavingsCalculatorFactory::whatIf($pdo, $set)->whatIf($scenario['file']),
                ];
            }
        }
        return ['scenarios' => $scenarios, 'whatif' => $whatIf];
    }

    /**
     * @param array<string, mixed> $answer
     * @return array<string, mixed>
     */
    private static function withoutGeneratedAt(array $answer): array
    {
        unset($answer['generated_at']);
        return $answer;
    }

    /**
     * @param array<string, mixed> $dashboard
     * @return array<string, mixed>
     */
    private static function withoutUnusedDeviceFields(array $dashboard): array
    {
        foreach ($dashboard['zones'] as $z => $zone) {
            $dashboard['zones'][$z]['devices'] = array_map(self::withoutUnusedFields(...), $zone['devices']);
        }
        return $dashboard;
    }

    /**
     * @param array<string, mixed> $device
     * @return array<string, mixed>
     */
    private static function withoutUnusedFields(array $device): array
    {
        return array_diff_key($device, array_flip(self::UNUSED_DEVICE_FIELDS));
    }

    private static function encode(mixed $data): string
    {
        return json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION) . "\n";
    }

    private static function write(string $file, string $bytes): void
    {
        if (file_put_contents($file, $bytes) === false) {
            throw new RuntimeException("Cannot write $file");
        }
    }

    /** Runs a .sql file one statement at a time, as DatabaseTestCase does. */
    private static function runSqlFile(PDO $pdo, string $file): void
    {
        $lines = array_filter(
            explode("\n", str_replace("\r\n", "\n", (string) file_get_contents($file))),
            static fn (string $line): bool => !str_starts_with(ltrim($line), '--')
        );
        foreach (preg_split('/;\s*$/m', implode("\n", $lines)) ?: [] as $statement) {
            if (trim($statement) !== '') {
                // query + closeCursor, because a migration's EXECUTE ... returns a result set
                $pdo->query($statement)?->closeCursor();
            }
        }
    }
}
