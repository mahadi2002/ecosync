<?php
declare(strict_types=1);

namespace App\Schedules;

use App\Exceptions\ConflictException;
use App\Repositories\DeviceStateRepository;
use App\Repositories\ScheduleRepository;
use App\Services\DeviceStateMachine;
use DateTimeImmutable;

/**
 * Runs the device schedules once per tick, before the rules (SCRUM-121).
 *
 * Every change goes through DeviceStateMachine and DeviceStateRepository::changeState, the path the
 * rules use, and is logged as source SCHEDULE with the simulated time. So:
 *  - a safety-critical device is never switched off (the state machine refuses SCHEDULE -> OFF);
 *  - a device with override_until later than now was switched by hand and is left alone;
 *  - only ON and OFF: a PAUSED or THROTTLED EV charger is not touched.
 * A device whose schedule has a say at this moment (ON or OFF) is owned by the schedule: the rules
 * skip it in the same tick (ownedAt), so a rule and a schedule never switch it back and forth.
 */
final class ScheduleRunner
{
    private readonly DeviceStateMachine $machine;

    public function __construct(
        private readonly ScheduleRepository $schedules,
        private readonly DeviceStateRepository $devices,
        private readonly ScheduleWindow $window,
        ?DeviceStateMachine $machine = null,
    ) {
        $this->machine = $machine ?? new DeviceStateMachine();
    }

    /** @return list<array<string, mixed>> the changes made, in the shape of the rule decisions */
    public function run(DateTimeImmutable $simTime): array
    {
        $now = $simTime->format('Y-m-d H:i:s');
        $decisions = [];
        foreach ($this->schedules->enabledWithDevices() as $s) {
            $want = $this->window->wanted($s['days'], $s['on_at'], $s['off_at'], $now);
            if ($want === null || $s['state'] === $want) {
                continue;
            }
            if ($s['override_until'] !== null && $s['override_until'] > $now) {
                continue; // a person switched it by hand; the manual change wins until then
            }
            if (!in_array($s['state'], ['ON', 'OFF'], true)) {
                continue; // a paused or throttled EV charger belongs to the rules
            }
            try {
                $this->machine->assertAllowed($s, $want, 'SCHEDULE');
            } catch (ConflictException) {
                continue; // refused and logged by the state machine (a safety-critical device)
            }
            if (!$this->devices->changeState($s['device_id'], $s['state'], $want, 'SCHEDULE', null, null, false, null, $now)) {
                continue; // the device changed under us
            }
            $decisions[] = [
                'schedule_id' => $s['id'],
                'rule_id' => null,
                'rule' => 'Schedule',
                'device_id' => $s['device_id'],
                'device' => $s['name'],
                'time' => $simTime->format('H:i'),
                'from' => $s['state'],
                'to' => $want,
                'outcome' => 'APPLIED',
                'comfort' => false,
            ];
        }
        return $decisions;
    }

    /**
     * Devices whose enabled schedule has a say at $now (Y-m-d H:i:s). The rules leave them alone.
     *
     * @return list<int>
     */
    public function ownedAt(string $now): array
    {
        $owned = [];
        foreach ($this->schedules->enabledWithDevices() as $s) {
            if ($this->window->wanted($s['days'], $s['on_at'], $s['off_at'], $now) !== null) {
                $owned[] = $s['device_id'];
            }
        }
        return $owned;
    }

    /**
     * Devices whose enabled schedule wants them ON at $now. After-hours alerts leave them alone
     * (SCRUM-122): a light on from dusk to dawn is on after hours on purpose.
     *
     * @return list<int>
     */
    public function wantedOnAt(string $now): array
    {
        $on = [];
        foreach ($this->schedules->enabledWithDevices() as $s) {
            if ($this->window->wanted($s['days'], $s['on_at'], $s['off_at'], $now) === 'ON') {
                $on[] = $s['device_id'];
            }
        }
        return $on;
    }
}
