<?php
declare(strict_types=1);

namespace App\Charging;

use App\Devices\DeviceDrivers;
use App\Repositories\ChargeJobRepository;
use App\Repositories\DeviceStateRepository;
use App\Services\DeviceStateMachine;
use App\Simulation\PlaceClock;
use DateTimeImmutable;
use PDO;

/**
 * Works through the active "ready by" requests once per tick, just before the rules. It switches a charger on when the
 * request is new or the time is short, and off when the car has its kWh. mustCharge() tells the rules which chargers
 * they may not pause.
 * A charger a person switched by hand is left alone until that override ends, and one a power cut switched off until the grid is back.
 * Its changes are logged as source RULE without a rule, so the comfort rules treat them like any other automation.
 */
final class ReadyByRunner
{
    private const GIVEN_BACK = 'the car has left and the charger is free again';

    public function __construct(private readonly ChargeJobRepository $jobs, private readonly DeviceStateRepository $devices)
    {
    }

    public static function create(PDO $pdo, ?PlaceClock $clock = null): self
    {
        return new self(new ChargeJobRepository($pdo, $clock), new DeviceStateRepository($pdo, DeviceDrivers::listener($pdo)));
    }

    /** @return list<array<string, mixed>> in the shape of the rule decisions */
    public function run(DateTimeImmutable $simTime): array
    {
        $now = $simTime->format('Y-m-d H:i:s');
        $decisions = [];
        foreach ($this->jobs->open($now) as $job) {
            $missing = $job['target_kwh'] - $job['delivered_kwh'];
            if ($job['status'] === 'DONE') {
                if ($now < $job['ready_at']) {
                    continue; // full: it stays off until the car leaves
                }
                $this->jobs->setStatus($job['id'], 'ENDED');
                $want = $job['was_on'] ? 'ON' : 'OFF';
                $why = self::GIVEN_BACK;
            } elseif ($missing <= 0.005) {
                $this->jobs->setStatus($job['id'], 'DONE');
                $want = 'OFF';
                $why = sprintf('the car has its %.1f kWh', $job['target_kwh']);
            } elseif ($now >= $job['ready_at']) {
                $this->jobs->setStatus($job['id'], 'MISSED');
                continue;
            } elseif (ReadyBy::mustRun($missing, $job['watts'], $now, $job['ready_at'])) {
                $want = 'ON';
                $why = sprintf('%.1f kWh are missing and the car leaves at %s', $missing, substr($job['ready_at'], 11, 5));
            } elseif ($job['state'] === 'OFF') {
                $want = 'ON'; // a new request; the rules may pause it in this same tick
                $why = 'a car is waiting for ' . round($missing, 1) . ' kWh';
            } else {
                continue;
            }
            if (($want === 'ON' && $job['cut_off']) || $job['state'] === $want || ($job['override_until'] !== null && $job['override_until'] > $now)
                || DeviceStateMachine::refusal($job['state'], $want, 'EV_CHARGER', $job['safety_critical'], 'RULE') !== null
                || !$this->devices->changeState($job['device_id'], $job['state'], $want, 'RULE', null, null, false, null, $now, $why)) {
                continue;
            }
            $decisions[] = ['rule_id' => null, 'rule' => 'Ready by', 'device_id' => $job['device_id'], 'device' => $job['device'], 'time' => substr($now, 11, 5),
                'from' => $job['state'], 'to' => $want, 'outcome' => 'APPLIED', 'comfort' => false];
        }
        return $decisions;
    }

    /** Before a reset of this clock: a charger that is off because its car was full is given back, and no request outlives its day. */
    public function endForReset(string $now): void
    {
        foreach ($this->jobs->open($now) as $job) {
            if ($job['status'] === 'DONE' && $job['was_on'] && $job['state'] === 'OFF') {
                $this->devices->changeState($job['device_id'], 'OFF', 'ON', 'RULE', null, null, false, null, $now, self::GIVEN_BACK);
            }
        }
        $this->jobs->cancelAll();
    }

    /** The request is cancelled: a charger that was off before it, or off because the car was full, is as it was again. */
    public function giveBack(int $deviceId, string $now): void
    {
        foreach ($this->jobs->open($now) as $job) {
            $want = $job['was_on'] ? 'ON' : 'OFF';
            $byHand = $job['override_until'] !== null && $job['override_until'] > $now;
            if ($job['device_id'] === $deviceId && !$byHand && !$job['cut_off'] && ($job['state'] === 'OFF') === $job['was_on']
                && DeviceStateMachine::refusal($job['state'], $want, 'EV_CHARGER', $job['safety_critical'], 'RULE') === null) {
                $this->devices->changeState($deviceId, $job['state'], $want, 'RULE', null, null, false, null, $now, 'the charging request was cancelled');
            }
        }
    }

    /** @return list<int> the chargers that have no time left to wait */
    public function mustCharge(string $now): array
    {
        $ids = [];
        foreach ($this->jobs->open($now) as $job) {
            if ($job['status'] === 'ACTIVE' && ReadyBy::mustRun($job['target_kwh'] - $job['delivered_kwh'], $job['watts'], $now, $job['ready_at'])) {
                $ids[] = $job['device_id'];
            }
        }
        return $ids;
    }
}
