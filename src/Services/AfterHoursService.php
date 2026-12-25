<?php
declare(strict_types=1);

namespace App\Services;

use App\AfterHours\WorkingHours;
use App\Exceptions\ConflictException;
use App\Exceptions\ForbiddenException;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Models\User;
use App\Repositories\AfterHoursRepository;
use App\Repositories\DeviceStateRepository;
use App\Repositories\SettingsRepository;
use App\Repositories\ClockRepository;
use App\Repositories\SiteRepository;
use App\Schedules\TimePeriods;

/**
 * After-hours alerts that can be answered (SCRUM-122, extends FR-14).
 *
 * tick() runs on every simulation or live tick, from AlertService::scan:
 *  1. An unanswered alert whose device is no longer ON, or whose site is back inside working hours,
 *     is closed as RESOLVED.
 *  2. An unanswered alert past its deadline switches its device off, if the device is marked
 *     auto_off_after_hours, through the state machine as source AFTER_HOURS (logged), and is closed
 *     as AUTO_OFF. A safety-critical device is never switched off (the state machine refuses it).
 *  3. Every ON device that is not safety-critical, at a site that is after hours, gets one alert,
 *     unless it already has an unanswered one or someone chose to keep it on until later.
 *     A marked device's alert has a deadline: now + the site's grace minutes (0: none).
 * An answer: TURN_OFF switches the device off as a manual change (the log names who did it);
 * KEEP_ON keeps it on until a chosen time or until working hours next begin, and no new alert is
 * raised for it before then. An answer, or a switch-off when nobody answered, claims the alert before it
 * switches the device, and puts it back to PENDING if the switch is refused. A device its schedule wants ON at that moment (SCRUM-121, such as a
 * light from dusk to dawn) is on after hours on purpose: it gets no alert, and an open one is closed. Answering is for the owner of the device's Space
 * (CR-002) and not for the demo account.
 */
final class AfterHoursService
{
    public const KEEP_TOMORROW = 'TOMORROW';

    public function __construct(
        private readonly AfterHoursRepository $repo,
        private readonly SettingsRepository $settings,
        private readonly DeviceStateRepository $states,
        private readonly ?DeviceToggleService $toggle = null,
        private readonly ?ClockRepository $clocks = null,
        private readonly ?SiteRepository $sites = null,
        private readonly ?DeviceStateMachine $machine = null,
        /** @var (\Closure(string): list<int>)|null devices a schedule wants ON at a moment (Y-m-d H:i:s) */
        private readonly ?\Closure $scheduledOn = null,
    ) {
    }

    /** @return array<int, true> the devices their own schedule wants ON at $simTime, by id */
    public function scheduledOn(string $simTime): array
    {
        return $this->scheduledOn === null ? [] : array_fill_keys(($this->scheduledOn)($simTime), true);
    }

    /**
     * @param array<int, true>|null $scheduled scheduledOn() for this moment, when the caller has it already
     * @return array{raised: int, switched_off: int, resolved: int}
     */
    public function tick(string $simTime, ?array $scheduled = null): array
    {
        if (!$this->repo->tryLock()) {
            return ['raised' => 0, 'switched_off' => 0, 'resolved' => 0]; // another tick is doing this pass
        }
        try {
            return $this->pass($simTime, $scheduled ?? $this->scheduledOn($simTime));
        } finally {
            $this->repo->unlock();
        }
    }

    /**
     * @param array<int, true> $scheduled
     * @return array{raised: int, switched_off: int, resolved: int}
     */
    private function pass(string $simTime, array $scheduled): array
    {
        $defaults = WorkingHours::fromSettings($this->settings->all());
        $custom = $this->repo->siteHours();
        $homes = $this->repo->homes();
        $hoursFor = static fn (?int $siteId): WorkingHours => match (true) {
            $siteId !== null && isset($custom[$siteId]) => self::fromRow($custom[$siteId]),
            $siteId !== null && isset($homes[$siteId]) => $defaults->forHome(),
            default => $defaults,
        };
        $machine = $this->machine ?? new DeviceStateMachine();
        $result = ['raised' => 0, 'switched_off' => 0, 'resolved' => 0];

        $kept = array_fill_keys($this->repo->keptOn($simTime), true);
        $pendingDevices = [];
        foreach ($this->repo->pending() as $p) {
            $d = $p['device'];
            // Closed too: a second open alert for the same device, and one for a device someone chose
            // to keep on, so a Keep on answer is never overruled by another alert's deadline.
            if ($d['state'] !== 'ON' || isset($scheduled[$d['id']]) || isset($kept[$d['id']]) || isset($pendingDevices[$d['id']])
                || !$hoursFor($d['site_id'])->isAfterHours($simTime)) {
                $this->repo->close($p['alert_id'], 'RESOLVED');
                $result['resolved']++;
                continue;
            }
            $grace = $hoursFor($d['site_id'])->graceMinutes;
            if ($p['deadline'] === null && $d['auto_off_after_hours'] === 1 && $grace > 0) {
                // Marked "switch off if nobody answers" after this alert came: the wait starts now.
                $p['deadline'] = self::deadline($simTime, $grace, $d['override_until']);
                $this->repo->setDeadline($p['alert_id'], $p['deadline']);
            }
            if ($p['deadline'] !== null && $p['deadline'] <= $simTime && $d['auto_off_after_hours'] === 1
                && ($d['override_until'] === null || $d['override_until'] <= $simTime)) { // a person's override wins (audit M6)
                try {
                    $machine->assertAllowed($d, 'OFF', 'AFTER_HOURS'); // never a safety-critical device
                    // Claim the alert first, so a person answering at the same moment and this pass never both act.
                    if (!$this->repo->close($p['alert_id'], 'AUTO_OFF')) {
                        $pendingDevices[$d['id']] = true; // answered a moment ago: no new alert in this pass
                        continue;
                    }
                    if ($this->switchOffOrReopen($p['alert_id'], 'AUTO_OFF', $d['id'], $simTime)) {
                        $result['switched_off']++;
                        continue;
                    }
                } catch (ConflictException) {
                    // refused and logged by the state machine; the alert stays open
                }
            }
            $pendingDevices[$d['id']] = true;
        }

        foreach ($this->repo->devicesOn() as $d) {
            if ($d['safety_critical'] === 1 || isset($pendingDevices[$d['id']]) || isset($kept[$d['id']]) || isset($scheduled[$d['id']])) {
                continue;
            }
            $hours = $hoursFor($d['site_id']);
            if (!$hours->isAfterHours($simTime)) {
                continue;
            }
            $deadline = $d['auto_off_after_hours'] === 1 && $hours->graceMinutes > 0
                ? self::deadline($simTime, $hours->graceMinutes, $d['override_until'])
                : null;
            $this->repo->insertPending(
                $d['id'],
                sprintf('%s is ON outside working hours (%s)', $d['name'], substr($simTime, 11, 5)),
                $simTime,
                $deadline
            );
            $result['raised']++;
        }
        return $result;
    }

    /**
     * When an unanswered alert may switch its device off: $grace minutes from now, or when the
     * device's manual override ends if that is later (audit M6: rules, schedules and comfort all
     * respect the override, and so does the after-hours switch-off).
     */
    private static function deadline(string $simTime, int $grace, ?string $overrideUntil): string
    {
        $deadline = date('Y-m-d H:i:s', (int) strtotime("$simTime +$grace minutes"));
        return $overrideUntil !== null && $overrideUntil > $deadline ? $overrideUntil : $deadline;
    }

    /** Switches a device off for an alert already claimed as $claimedAs; a refused switch puts the alert back to PENDING. */
    private function switchOffOrReopen(int $alertId, string $claimedAs, int $deviceId, string $simTime): bool
    {
        try {
            $changed = $this->states->changeState($deviceId, 'ON', 'OFF', 'AFTER_HOURS', null, null, false, null, $simTime);
        } catch (\Throwable $e) {
            $this->repo->reopen($alertId, $claimedAs);
            throw $e;
        }
        if (!$changed) {
            $this->repo->reopen($alertId, $claimedAs);
        }
        return $changed;
    }

    /** @return list<array<string, mixed>> the unanswered alerts of the viewer's own Spaces, newest first */
    public function pending(User $viewer): array
    {
        AlertService::assertMayAccess($viewer);
        $rows = $this->repo->pendingForDisplay($viewer->id);
        if ($rows === []) {
            return [];
        }
        // Two hours from now, not from the alert: an old alert's own time may already have passed.
        $suggested = [];
        foreach ($rows as $i => $row) {
            $site = $row['site_id'];
            unset($row['site_id']);
            $rows[$i] = $row + ['suggested_until' => $suggested[$site] ??= date('H:i', (int) strtotime($this->now($site) . ' +2 hours'))];
        }
        return $rows;
    }

    /**
     * Who may answer an alert, and so see it in the banner (CR-002): the owner of the device's Space, as for
     * changing its devices. On the UIU campus that is the UIU account.
     *
     * @param array{is_default: bool, created_by: ?int} $place
     */
    public static function mayAnswer(User $user, array $place): bool
    {
        return SiteService::canManage($user, $place['created_by']);
    }

    /**
     * Answers an unanswered AFTER_HOURS alert.
     *
     * @param mixed $action TURN_OFF or KEEP_ON
     * @param mixed $until for KEEP_ON: HH:MM (the next time it is that time) or TOMORROW (when work next begins)
     * @return array{id: int, action_status: string, keep_until: ?string}
     */
    public function answer(int $alertId, mixed $action, mixed $until, User $user): array
    {
        AlertService::assertMayAccess($user);
        if (DemoAccountService::isDemo($user)) {
            throw new ForbiddenException('The demo account cannot answer alerts');
        }
        $alert = $this->repo->findAlert($alertId);
        $place = isset($alert['device_id']) ? $this->repo->deviceAccess($alert['device_id']) : null;
        if ($alert === null || $place === null || !self::mayAnswer($user, $place)) {
            throw new NotFoundException('There is no alert with this id.'); // somebody else's looks the same as none
        }
        if ($alert['type'] !== 'AFTER_HOURS') {
            throw new ValidationException('Only an after-hours alert can be answered.');
        }
        if ($alert['action_status'] !== 'PENDING') {
            throw new ConflictException('This alert was already answered or is no longer needed.');
        }

        if ($action === 'TURN_OFF') {
            if (!$this->turnOff($alertId, $alert['device_id'], $user, true)) {
                throw new ConflictException('This alert was answered a moment ago.');
            }
            return ['id' => $alertId, 'action_status' => 'TURNED_OFF', 'keep_until' => null];
        }
        if ($action !== 'KEEP_ON') {
            throw new ValidationException('action must be TURN_OFF or KEEP_ON.');
        }

        $keepUntil = $this->keepUntil($until, $place['site_id']);
        if (!$this->repo->close($alertId, 'KEPT_ON', $user->id, $keepUntil)) {
            throw new ConflictException('This alert was answered a moment ago.');
        }
        return ['id' => $alertId, 'action_status' => 'KEPT_ON', 'keep_until' => $keepUntil];
    }

    /**
     * Answers every waiting question of one floor or one room together. Turning off is one device at a time, each like a
     * single answer (logged with the person's name, with the manual override), so one refusal stops nothing else and
     * the answer names what stays on; a question already answered in another window is passed over. A safety-critical
     * device is never switched off here. Keeping on is one statement.
     *
     * @param array{floor_id?: int, zone_id?: int} $where exactly one of the two
     * @param mixed $action TURN_OFF or KEEP_ON
     * @param mixed $until for KEEP_ON: HH:MM or TOMORROW, as for one answer
     * @param int|null $upTo the newest question the person saw: one asked after it still waits
     * @return array{turned_off: int, kept_on: int, keep_until: ?string, left_on: list<array{device: string, room: string, reason: string}>}
     */
    public function answerTogether(array $where, mixed $action, mixed $until, ?int $upTo, User $user): array
    {
        AlertService::assertMayAccess($user);
        if (DemoAccountService::isDemo($user)) {
            throw new ForbiddenException('The demo account cannot answer alerts');
        }
        $floorId = $where['floor_id'] ?? null;
        $zoneId = $where['zone_id'] ?? null;
        if (($floorId === null) === ($zoneId === null)) {
            throw new ValidationException('Send a floor_id or a zone_id.');
        }
        if ($action !== 'TURN_OFF' && $action !== 'KEEP_ON') {
            throw new ValidationException('action must be TURN_OFF or KEEP_ON.');
        }
        $siteId = $this->repo->ownedSite($user->id, $floorId, $zoneId)
            ?? throw new NotFoundException($floorId !== null ? 'There is no floor with this id.' : 'There is no room with this id.');
        $out = ['turned_off' => 0, 'kept_on' => 0, 'keep_until' => null, 'left_on' => []];

        if ($action === 'KEEP_ON') {
            $out['keep_until'] = $this->keepUntil($until, $siteId);
            $out['kept_on'] = $this->repo->keepOnTogether($user->id, $floorId, $zoneId, $upTo, $out['keep_until']);
            return $out;
        }
        foreach ($this->repo->pendingIn($user->id, $floorId, $zoneId, $upTo) as $p) {
            $left = static fn (string $reason): array => ['device' => $p['device'], 'room' => $p['room'], 'reason' => $reason];
            if ($p['safety_critical']) {
                $out['left_on'][] = $left(DeviceToggleService::OWN_SWITCH);
                continue;
            }
            try {
                if ($this->turnOff($p['alert_id'], $p['device_id'], $user, false)) {
                    $out['turned_off']++;
                }
            } catch (ConflictException | ForbiddenException | NotFoundException $e) {
                $out['left_on'][] = $left($e->getMessage());
            }
        }
        return $out;
    }

    /**
     * Claims the alert first, so two people answering at once never both act; then switches the device off.
     * False when it was already answered, in another window for example.
     */
    private function turnOff(int $alertId, int $deviceId, User $user, bool $mayStopSafetyCritical): bool
    {
        $toggle = $this->toggle ?? throw new \LogicException('AfterHoursService needs a DeviceToggleService to switch devices');
        if (!$this->repo->close($alertId, 'TURNED_OFF', $user->id)) {
            return false;
        }
        try {
            $toggle->toggle($user, $deviceId, 'OFF', $mayStopSafetyCritical); // a manual change: the log names $user
        } catch (\Throwable $e) {
            $this->repo->reopen($alertId, 'TURNED_OFF'); // the switch was refused: the alert waits again
            throw $e;
        }
        return true;
    }

    /** The simulated time a Keep on answer ends: the next time it is $until, or when work next begins at the site. */
    private function keepUntil(mixed $until, ?int $siteId): string
    {
        $now = $this->now($siteId);
        if ($until === self::KEEP_TOMORROW) {
            return $this->hoursFor($siteId)->nextStart($now);
        }
        if (!is_string($until) || !WorkingHours::isTime($until)) {
            throw new ValidationException('until must be a time such as 21:00, or TOMORROW.');
        }
        $keepUntil = substr($now, 0, 10) . " $until:00";
        return $keepUntil > $now ? $keepUntil : date('Y-m-d H:i:s', (int) strtotime("$keepUntil +1 day"));
    }

    /**
     * A site's working hours (its own, or the defaults), and its devices with their auto-off mark.
     *
     * @return array<string, mixed>
     */
    public function siteSettings(int $siteId, User $viewer): array
    {
        $site = $this->siteRepo()->findSite($siteId);
        if ($site === null || !$this->siteRepo()->scopeFor($viewer)->includes($siteId)) {
            throw new NotFoundException('There is no place with this id.'); // CR-002: another User's Space is not there
        }
        $custom = $this->repo->siteHours()[$siteId] ?? null;
        $hours = $this->hoursFor($siteId);
        return [
            'site_id' => $siteId,
            'site' => $site['name'],
            'own_hours' => $custom !== null,
            'work_start' => $hours->start,
            'work_end' => $hours->end,
            'more' => TimePeriods::output($hours->more, 'work_start', 'work_end'),
            'work_days' => $hours->days,
            'grace_minutes' => $hours->graceMinutes,
            'can_manage' => SiteService::canManage($viewer, $site['created_by']),
            'devices' => $this->repo->siteDevices($siteId),
        ];
    }

    /**
     * Sets a site's own working hours.
     *
     * @param array<string, mixed> $input work_start, work_end (HH:MM), more (further hours: list of {days, work_start, work_end}), work_days (list of MON..SUN), grace_minutes (0 to 1440)
     * @return array<string, mixed>
     */
    public function saveSiteHours(int $siteId, array $input, User $actor): array
    {
        $site = $this->siteRepo()->findSite($siteId);
        if ($site === null || !SiteService::canManage($actor, $site['created_by'])) {
            throw new NotFoundException('There is no place with this id.');
        }
        $start = $input['work_start'] ?? null;
        $end = $input['work_end'] ?? null;
        if (!is_string($start) || !WorkingHours::isTime($start) || !is_string($end) || !WorkingHours::isTime($end)) {
            throw new ValidationException('Working hours must be times such as 09:00 and 18:00.');
        }
        if ($start === $end) {
            throw new ValidationException('Working hours must start and end at different times.');
        }
        $days = $input['work_days'] ?? null;
        if (!is_array($days) || $days === [] || !array_is_list($days)
            || array_diff($days, WorkingHours::DAYS) !== [] || count(array_filter($days, 'is_string')) !== count($days)) {
            throw new ValidationException('Choose at least one working day: MON, TUE, WED, THU, FRI, SAT or SUN.');
        }
        $days = WorkingHours::parseDays(implode(',', $days));
        $more = TimePeriods::fromInput($input['more'] ?? null, $days, 'work_start', 'work_end', WorkingHours::isTime(...), 'working hours must be times such as 09:00 and 18:00.');
        // Left out means the usual wait; an empty box (null) is a mistake, not a choice.
        $grace = array_key_exists('grace_minutes', $input) ? $input['grace_minutes'] : WorkingHours::DEFAULT_GRACE_MINUTES;
        if (!is_int($grace) || $grace < 0 || $grace > WorkingHours::MAX_GRACE_MINUTES) {
            throw new ValidationException('The wait must be a whole number of minutes from 0 to 1440 (0: never switch off).');
        }
        $this->repo->saveSiteHours($siteId, $start, $end, $days, $grace, TimePeriods::store($more));
        return $this->siteSettings($siteId, $actor);
    }

    /** Marks a device as one that may be switched off when nobody answers. */
    public function setAutoOff(int $deviceId, mixed $autoOff, User $actor): void
    {
        if (!is_bool($autoOff)) {
            throw new ValidationException('auto_off must be true or false.');
        }
        $device = $this->repo->deviceAccess($deviceId);
        if ($device === null || !SiteService::canManage($actor, $device['created_by'])) {
            throw new NotFoundException('There is no device with this id.');
        }
        if ($autoOff && $device['safety_critical']) {
            throw new ValidationException("{$device['name']} is safety-critical, so it is never switched off after hours.");
        }
        $this->repo->setAutoOff($deviceId, $autoOff);
    }

    private function hoursFor(?int $siteId): WorkingHours
    {
        $custom = $siteId === null ? null : ($this->repo->siteHours()[$siteId] ?? null);
        if ($custom !== null) {
            return self::fromRow($custom);
        }
        $defaults = WorkingHours::fromSettings($this->settings->all());
        return $siteId !== null && isset($this->repo->homes()[$siteId]) ? $defaults->forHome() : $defaults;
    }

    /** @param array{work_start: string, work_end: string, more_times: string, work_days: string, grace_minutes: int} $row */
    private static function fromRow(array $row): WorkingHours
    {
        return new WorkingHours($row['work_start'], $row['work_end'], WorkingHours::parseDays($row['work_days']), $row['grace_minutes'], TimePeriods::parse($row['more_times']));
    }

    /** The time in a place: UIU's simulated clock or the real one of the others (CR-007). */
    private function now(?int $siteId): string
    {
        $clocks = $this->clocks ?? new ClockRepository(\App\Database::connection());
        return ($siteId === null ? null : $clocks->ofSite($siteId)) ?? date('Y-m-d H:i:s');
    }

    private function siteRepo(): SiteRepository
    {
        return $this->sites ?? new SiteRepository();
    }
}
