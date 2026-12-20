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
 * Inside a window the schedule keeps the device ON. At the end of a window it switches the device
 * off once, unless the device changed after the window ended (a person or a rule switched it since):
 * outside its windows the device belongs to the rules and to people, so a classroom light with a
 * dusk-to-dawn schedule still comes on when a class fills the room in the day.
 *
 * Every change goes through DeviceStateMachine and DeviceStateRepository::changeState, the path the
 * rules use, and is logged as source SCHEDULE with the simulated time. So:
 *  - a safety-critical device is never switched off (the state machine refuses SCHEDULE -> OFF);
 *  - a device with override_until later than now was switched by hand and is left alone;
 *  - only ON and OFF: a PAUSED or THROTTLED EV charger is not touched.
 * While a schedule keeps a device ON, no rule may switch it OFF (keptOnAt). Other rule actions
 * still apply: at high carbon an EV charger is still paused and an AC's setpoint still raised.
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
            $endOf = null; // the end of the window being switched off, once that is settled
            $want = $this->window->wanted($s['days'], $s['on_at'], $s['off_at'], $now);
            if ($want === null) {
                $endOf = $this->unhandledEnd($s, $now);
                if ($endOf === null) {
                    continue;
                }
                $lastChange = $this->schedules->lastChangeAt($s['device_id']);
                if ($s['state'] !== 'ON' || ($lastChange !== null && $lastChange >= $endOf)) {
                    // already off, paused, or switched by someone after the window: nothing to switch off
                    $this->schedules->markHandled($s['id'], $endOf);
                    continue;
                }
                $want = 'OFF';
            } elseif ($s['state'] === $want) {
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
                if ($endOf !== null) {
                    $this->schedules->markHandled($s['id'], $endOf); // refused once, not again every tick
                }
                continue; // refused and logged by the state machine (a safety-critical device)
            }
            if (!$this->devices->changeState($s['device_id'], $s['state'], $want, 'SCHEDULE', null, null, false, null, $now)) {
                continue; // the device changed under us
            }
            if ($endOf !== null) {
                $this->schedules->markHandled($s['id'], $endOf);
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
     * Devices an enabled schedule keeps ON at $now (Y-m-d H:i:s): no rule may switch them OFF.
     *
     * @return list<int>
     */
    public function keptOnAt(string $now): array
    {
        $kept = [];
        foreach ($this->schedules->enabledWithDevices() as $s) {
            if ($this->window->wanted($s['days'], $s['on_at'], $s['off_at'], $now) === 'ON') {
                $kept[] = $s['device_id'];
            }
        }
        return $kept;
    }

    /**
     * The end (Y-m-d H:i:s) of the latest window that has ended and not been handled yet, or null.
     * A window is handled once its switch-off was done or found unneeded, and windows that ended
     * before the schedule was saved count as handled (handled_until), so each end acts once.
     *
     * @param array{days: list<string>, on_at: string, off_at: string, handled_until: ?string} $s
     */
    private function unhandledEnd(array $s, string $now): ?string
    {
        $ended = $this->window->lastEnded($s['days'], $s['on_at'], $s['off_at'], $now);
        if ($ended === null || ($s['handled_until'] !== null && $ended['end'] <= $s['handled_until'])) {
            return null;
        }
        return $ended['end'];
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
