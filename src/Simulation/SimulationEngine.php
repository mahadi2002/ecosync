<?php
declare(strict_types=1);

namespace App\Simulation;

use App\AppMode;
use App\Energy\EnergyRecorder;
use App\Exceptions\ConflictException;
use App\Exceptions\ValidationException;
use App\Repositories\SimulationRepository;
use App\Services\AlertService;
use Closure;
use DateTimeImmutable;
use Throwable;

/**
 * The simulated clock (SCRUM-29, FR-12, FR-13).
 *
 * PHP on XAMPP has no background process, so the dashboard calls tick() every second.
 * Each tick moves the clock by (real seconds since the last tick) x speed, applies the
 * scenario rows that fall inside that window, then runs the rules once. A longer move (a big step, a late
 * cron run) is made in passes that end on the quarter hours, with the rules after each one, so the day comes
 * out the same whatever the size of the step.
 * A scenario row at 08:30 is applied when the clock reaches 08:30:00, and never twice.
 * Reset goes back to 00:00:00 and the first tick or step then applies the 00:00 rows.
 *
 * The simulated day ends at 23:59:59; the clock then stops on its own.
 *
 * Live mode (CR-001, SCRUM-98): the clock is the real clock. liveTick() moves it to the current
 * minute (a cron job calls it every minute, and so does every open dashboard); a new real day starts
 * at 00:00 without clearing the last one. Devices with a real meter, and zones whose sensor reported in the last
 * AppMode::SENSOR_SILENT_MINUTES, skip the scenario's rows: their own readings stand. Play, pause,
 * speed, step and reset are refused: nobody may stop or rewind a real building's clock.
 *
 * Two clocks (CR-007): in simulation mode the simulated day is UIU's alone. Every other place follows the real
 * clock ($realClock), a second engine that ticks like live mode but plays no scenario. Each engine's repositories
 * only touch the places of its own clock (PlaceClock).
 */
final class SimulationEngine
{
    public const SPEEDS = [1, 10, 60];
    /** A tab that slept for a minute must not jump the clock by an hour at 60x. */
    public const MAX_REAL_SECONDS_PER_TICK = 5.0;
    /**
     * bin/sim-tick.php, run by cron every minute on shared hosting, may count up to two minutes, so
     * the day keeps playing with no dashboard open and one late cron run is still caught up.
     */
    public const MAX_REAL_SECONDS_PER_CRON_TICK = 120.0;
    public const DEFAULT_STEP_MINUTES = 15;
    private const DAY_SECONDS = 86_399;
    /** The most simulated time between two runs of the rules: the savings replay's step (audit CALC-11). */
    private const PASS_SECONDS = 900;
    /** After a longer stop the real clock goes on from now: no reading is made up for the minutes nobody ran (CR-007). */
    public const MAX_CATCH_UP_SECONDS = 900;
    /** Simulated seconds the current move still has to make after this pass. */
    private int $left = 0;

    /** @var Closure(): DateTimeImmutable */
    private readonly Closure $clock;

    /** @param (Closure(): DateTimeImmutable)|null $clock */
    public function __construct(
        private readonly SimulationRepository $repo,
        private readonly ScenarioLoader $loader,
        private readonly RuleRunner $rules,
        ?Closure $clock = null,
        /** The savings replays pass false: they integrate scenario readings on their own (EnergyIntegrator). */
        private readonly bool $writeReadings = true,
        private readonly ?AlertService $alerts = null,
        private readonly bool $live = false,
        /** CR-003: each place's solar, battery and grid flow per minute. Only the real clock records it. */
        private readonly ?EnergyRecorder $energy = null,
        /** CR-007: the real clock of every place but UIU. It ticks like live mode, without a scenario. */
        private readonly bool $realClock = false,
    ) {
        $this->clock = $clock ?? static fn (): DateTimeImmutable => new DateTimeImmutable();
    }

    /**
     * Current state without moving the clock.
     *
     * @return array<string, mixed>
     */
    public function state(): array
    {
        return $this->inTransaction(fn (array $s): array => [$s, [], false]);
    }

    /**
     * Advances the clock if it is running. Called by the dashboard every second, counting at most
     * MAX_REAL_SECONDS_PER_TICK, and by bin/sim-tick.php from cron with MAX_REAL_SECONDS_PER_CRON_TICK.
     * Time is counted from the last tick of either, so the two together never count a second twice.
     *
     * @return array<string, mixed>
     */
    public function tick(float $maxRealSeconds = self::MAX_REAL_SECONDS_PER_TICK): array
    {
        if ($this->live) {
            return $this->liveTick();
        }
        $now = ($this->clock)();
        return $this->inPasses(function (array $s) use ($now, $maxRealSeconds): array {
            if (!$s['running']) {
                return [$s, [], false];
            }
            $realSeconds = $s['last_tick_real'] === null
                ? 0.0
                : self::secondsBetween(new DateTimeImmutable($s['last_tick_real']), $now);
            $simSeconds = (int) floor(min(max($realSeconds, 0.0), $maxRealSeconds) * $s['speed']);
            $s['last_tick_real'] = $now->format('Y-m-d H:i:s.v');
            return $this->advance($s, $simSeconds);
        });
    }

    /**
     * Live mode: moves the clock to the start of the current real minute, applying the scenario
     * for every device without a meter and every zone without a recent sensor reading. Calling it twice in one minute
     * moves nothing, so the cron job and open dashboards never apply a minute twice.
     *
     * @return array<string, mixed>
     */
    public function liveTick(): array
    {
        $now = ($this->clock)();
        $silentSince = $now->modify('-' . AppMode::SENSOR_SILENT_MINUTES . ' minutes')->format('Y-m-d H:i:s');
        $sensored = $this->repo->sensored($silentSince);
        $result = $this->inPasses(function (array $s) use ($now, $sensored): array {
            $day = $now->format('Y-m-d');
            if ($this->realClock && $s['started_at'] === null) {
                $this->repo->startRealClock($now->format('Y-m-d H:i:s'));
            }
            if (substr($s['sim_time'], 0, 10) !== $day) {
                $s['sim_time'] = "$day 00:00:00"; // a new real day; yesterday's data stays
            }
            $s['running'] = true;
            $s['speed'] = 1;
            $s['last_tick_real'] = $now->format('Y-m-d H:i:s.v');
            $target = intdiv(self::secondOfDay($now->format('Y-m-d H:i:s')), 60) * 60;
            $from = self::secondOfDay($s['sim_time']);
            if ($from > $target) {
                // The clock was played ahead in simulation mode today: drop what that replay wrote from this
                // minute on and continue from the real time, so live mode never waits for it to catch up.
                $start = max($target - 60, 0);
                $this->repo->clearDay($day . ' ' . gmdate('H:i:s', $start + ($start === $target ? 0 : 1)), "$day 23:59:59");
                $s['sim_time'] = $day . ' ' . gmdate('H:i:s', $start);
                $from = $start;
            }
            if ($this->realClock && $target - $from > self::MAX_CATCH_UP_SECONDS) {
                $from = $target - 60;
                $s['sim_time'] = $day . ' ' . gmdate('H:i:s', $from);
            }
            if ($target <= $from) { // already at this minute; 00:00's rows are applied at 00:01
                return [$s, [], false];
            }
            return $this->advance($s, $target - $from, $sensored);
        }, $sensored);
        if ($result['moved']) {
            $this->alerts?->sensorsSilent($silentSince, $result['sim_time']);
        }
        return $result;
    }

    private function refuseInLiveMode(): void
    {
        if ($this->live) {
            throw new ConflictException($this->realClock
                ? 'This clock follows the real time: it cannot be played, paused, stepped or reset.'
                : 'The clock follows real time in live mode: it cannot be played, paused, stepped or reset.');
        }
    }

    /** @return array<string, mixed> */
    public function play(): array
    {
        $this->refuseInLiveMode();
        $now = ($this->clock)();
        return $this->inTransaction(function (array $s) use ($now): array {
            if (self::secondOfDay($s['sim_time']) >= self::DAY_SECONDS) {
                throw new ConflictException('The simulated day is over. Reset it to play again.');
            }
            $s['running'] = true;
            $s['last_tick_real'] = $now->format('Y-m-d H:i:s.v');
            return [$s, [], false];
        });
    }

    /** @return array<string, mixed> */
    public function pause(): array
    {
        $this->refuseInLiveMode();
        return $this->inTransaction(function (array $s): array {
            $s['running'] = false;
            $s['last_tick_real'] = null;
            return [$s, [], false];
        });
    }

    /** @return array<string, mixed> */
    public function setSpeed(mixed $speed): array
    {
        if (!is_int($speed) || !in_array($speed, self::SPEEDS, true)) {
            throw new ValidationException('speed must be 1, 10 or 60');
        }
        $this->refuseInLiveMode();
        $now = ($this->clock)();
        return $this->inTransaction(function (array $s) use ($speed, $now): array {
            $s['speed'] = $speed;
            if ($s['running']) {
                $s['last_tick_real'] = $now->format('Y-m-d H:i:s.v'); // new speed counts from now
            }
            return [$s, [], false];
        });
    }

    /**
     * Moves the clock forward by whole simulated minutes, running or not.
     *
     * @return array<string, mixed>
     */
    public function step(mixed $minutes = self::DEFAULT_STEP_MINUTES): array
    {
        if (!is_int($minutes) || $minutes < 1 || $minutes > 240) {
            throw new ValidationException('minutes must be a whole number from 1 to 240');
        }
        $this->refuseInLiveMode();
        return $this->inPasses(fn (array $s): array => $this->advance($s, $minutes * 60));
    }

    /**
     * Back to 00:00 of the same simulated day, paused, with that day's replay data cleared, and its
     * after-hours alerts ended: unanswered ones resolved, Keep on answers expired (SCRUM-122).
     *
     * @return array<string, mixed>
     */
    public function reset(?int $scenarioId = null): array
    {
        $this->refuseInLiveMode();
        if ($scenarioId !== null && !$this->repo->scenarioExists($scenarioId)) {
            throw new ValidationException('No scenario with that id');
        }
        $state = $this->inTransaction(function (array $s) use ($scenarioId): array {
            $day = substr($s['sim_time'], 0, 10);
            $this->repo->clearDay("$day 00:00:00", "$day 23:59:59");
            $this->energy?->clearDay($day);
            if ($this->alerts !== null) {
                // The replay never passes 23:59:59, so an unanswered after-hours alert or a Keep on until a
                // later time would outlive the reset. The savings replays (no alerts) leave them alone.
                $this->repo->clearCheckIns("$day 00:00:00", "$day 23:59:59");
                $this->repo->endAfterHoursAlerts("$day 00:00:00");
                $this->repo->readAlertsFrom("$day 00:00:00");
                $this->repo->clearOverridesAfter("$day 00:00:00");
                $this->repo->restartSchedules("$day 00:00:00");
            }
            if ($scenarioId !== null) {
                $s['scenario_id'] = $scenarioId;
                $this->repo->saveState($scenarioId, $s['sim_time'], $s['speed'], false, null);
                $s = $this->repo->lockState() ?? $s;
            }
            $s['sim_time'] = "$day 00:00:00";
            $s['running'] = false;
            $s['last_tick_real'] = null;
            return [$s, [], false]; // the 00:00 rows are applied by the first tick or step
        });
        if ($this->rules instanceof SchedulesThenRules) {
            $this->rules->startDay(new DateTimeImmutable($state['sim_time']));
        }
        return $state;
    }

    /**
     * inTransaction() for a change that calls advance(), repeated until the whole move is made. Each pass is
     * saved on its own, so if another request resets or pauses the clock in between, the move ends there.
     *
     * @param callable(array<string, mixed>): array{0: array<string, mixed>, 1: list<array<string, mixed>>, 2: bool} $change
     * @param array{devices: array<string, true>, zones: array<string, true>} $sensored
     * @return array<string, mixed>
     */
    private function inPasses(callable $change, array $sensored = ['devices' => [], 'zones' => []]): array
    {
        $this->left = 0;
        $result = $this->inTransaction($change);
        while ($this->left > 0) {
            $before = $result;
            $result = $this->inTransaction(function (array $s) use ($before, $sensored): array {
                if ($s['sim_time'] !== $before['sim_time'] || $s['running'] !== $before['running']
                    || $s['scenario_id'] !== ($before['scenario']['id'] ?? null)) {
                    $this->left = 0;
                    return [$s, [], false];
                }
                return $this->advance($s, $this->left, $sensored);
            });
            $result['moved'] = true; // the first pass did
            $result['events'] = array_merge($before['events'], $result['events']);
            $result['rule_decisions'] = array_merge($before['rule_decisions'], $result['rule_decisions']);
        }
        return $result;
    }

    /**
     * One pass of a move of $simSeconds; what is left of it goes to $left (see inPasses).
     *
     * @param array<string, mixed> $s
     * @param array{devices: array<string, true>, zones: array<string, true>} $sensored names whose sensor stands in for the scenario
     * @return array{0: array<string, mixed>, 1: list<array<string, mixed>>, 2: bool}
     */
    private function advance(array $s, int $simSeconds, array $sensored = ['devices' => [], 'zones' => []]): array
    {
        $from = self::secondOfDay($s['sim_time']);
        $pass = $simSeconds > self::PASS_SECONDS ? self::PASS_SECONDS - $from % self::PASS_SECONDS : $simSeconds;
        $to = min($from + max($pass, 0), self::DAY_SECONDS);
        $this->left = $to >= self::DAY_SECONDS ? 0 : $simSeconds - $pass;
        if ($to === $from) {
            if ($from >= self::DAY_SECONDS) {
                $s['running'] = false;
            }
            return [$s, [], false];
        }
        $day = substr($s['sim_time'], 0, 10);
        // From 00:00:00 the 00:00 rows are still due; after that a row is due once
        // the clock has passed its minute.
        $events = $this->applyRows($s, $from === 0 ? -1 : intdiv($from, 60), intdiv($to, 60), $day, $sensored);
        $this->writeMinuteReadings($from, $to, $day, $s['csv_path'] ?? null);
        $s['sim_time'] = $day . ' ' . gmdate('H:i:s', $to);
        if ($to >= self::DAY_SECONDS) {
            $s['running'] = false;
            $s['last_tick_real'] = null;
        }
        return [$s, $events, true];
    }

    /**
     * One reading per ON device for every simulated minute whose start the clock reached
     * in (from, to] (minute 00:00 on the first move of the day). Reading HH:MM:00 stands for
     * that minute: kWh = SUM(watts) / 60000. A full day is 1440 minutes per device.
     */
    private function writeMinuteReadings(int $from, int $to, string $day, ?string $csvPath = null): void
    {
        if ($this->writeReadings) {
            $first = $from === 0 ? 0 : intdiv($from, 60) + 1;
            $this->repo->logMinuteReadings($day, $first, intdiv($to, 60), $this->live, $this->realClock);
            $this->energy?->record($day, $first, intdiv($to, 60), $csvPath);
        }
    }

    /**
     * @param array<string, mixed> $s
     * @param array{devices: array<string, true>, zones: array<string, true>} $sensored
     * @return list<array<string, mixed>>
     */
    private function applyRows(array $s, int $fromMinute, int $toMinute, string $day, array $sensored): array
    {
        if ($s['csv_path'] === null) {
            return [];
        }
        $events = [];
        try {
            $rows = $this->loader->load($s['csv_path']);
        } catch (ScenarioException $e) {
            throw new ConflictException('Scenario file problem: ' . $e->getMessage());
        }
        foreach (ScenarioLoader::dueBetween($rows, $fromMinute, $toMinute) as $row) {
            $at = "$day {$row->time()}:00";
            $isZoneRow = $row->type === ScenarioRow::OCCUPANCY || isset(ScenarioRow::CLIMATE[$row->type]);
            if (isset($sensored[$isZoneRow ? 'zones' : 'devices'][$row->target])) {
                continue; // a real sensor reports this one (live mode)
            }
            if (isset(ScenarioRow::CLIMATE[$row->type])) {
                $written = $this->repo->logClimate($row->target, ScenarioRow::CLIMATE[$row->type][0], $row->value, $at); // SCRUM-123
            } elseif (isset(ScenarioRow::LEVELS[$row->type])) {
                $written = true; // nothing to store: ScenarioLevels reads it from the file (SCRUM-89)
            } elseif ($row->type === ScenarioRow::OCCUPANCY) {
                $written = $this->repo->logOccupancy($row->target, $row->value === 1.0, $at);
            } else {
                $written = $this->repo->logReadingIfOn($row->target, $row->value, $at);
            }
            if ($written) {
                $events[] = ['time' => $row->time(), 'type' => $row->type, 'target' => $row->target, 'value' => $row->value];
            }
        }
        return $events;
    }

    /**
     * Runs $change on the locked state, saves it, commits, then runs the rules if the
     * clock moved. The rules run after the commit because they open their own transactions.
     *
     * @param callable(array<string, mixed>): array{0: array<string, mixed>, 1: list<array<string, mixed>>, 2: bool} $change
     * @return array<string, mixed>
     */
    private function inTransaction(callable $change): array
    {
        $this->repo->begin();
        try {
            $s = $this->repo->lockState();
            if ($s === null) {
                throw new ConflictException('Simulation is not set up. Import database/migrations/003_sprint3_tables.sql.');
            }
            [$s, $events, $moved] = $change($s);
            $this->repo->saveState($s['scenario_id'], $s['sim_time'], $s['speed'], $s['running'], $s['last_tick_real']);
            $this->repo->commit();
        } catch (Throwable $e) {
            $this->repo->rollBack();
            throw $e;
        }

        $decisions = $moved ? $this->rules->run(new DateTimeImmutable($s['sim_time'])) : [];
        // One scan at a time: two at once can deadlock on the alerts table, and the next tick looks again anyway.
        if ($moved && $this->alerts !== null && $this->repo->tryScanLock()) {
            try {
                $this->alerts->scan($s['sim_time']);
            } finally {
                $this->repo->releaseScanLock();
            }
        }
        return [
            'mode' => $this->realClock ? 'real' : ($this->live ? 'live' : 'simulation'), // real: the places on the real clock while UIU plays its day
            'moved' => $moved,
            'scenario' => $s['scenario_id'] === null ? null : ['id' => $s['scenario_id'], 'name' => $s['scenario_name']],
            'sim_time' => $s['sim_time'],
            'speed' => $s['speed'],
            'running' => $s['running'],
            'day_over' => self::secondOfDay($s['sim_time']) >= self::DAY_SECONDS,
            'occupancy' => $this->repo->occupancyAt($s['sim_time']),
            'events' => $events,
            'rule_decisions' => $decisions,
        ];
    }

    public static function secondOfDay(string $dateTime): int
    {
        [$h, $m, $sec] = array_map('intval', explode(':', substr($dateTime, 11, 8)));
        return $h * 3600 + $m * 60 + $sec;
    }

    private static function secondsBetween(DateTimeImmutable $a, DateTimeImmutable $b): float
    {
        return (float) $b->format('U.u') - (float) $a->format('U.u');
    }
}
