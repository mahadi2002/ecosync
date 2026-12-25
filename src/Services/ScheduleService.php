<?php
declare(strict_types=1);

namespace App\Services;

use App\Database;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Models\User;
use App\Repositories\ScheduleRepository;
use App\Repositories\ClockRepository;
use App\Repositories\SiteRepository;
use App\Schedules\ScheduleWindow;
use App\Schedules\SunTimes;
use App\Schedules\TimePeriods;

/**
 * Device schedules (SCRUM-121): list, save (one per device) and delete.
 *
 * CR-002: a User sees the schedules of their own Spaces, and only the owner of the device's Space adds,
 * changes or deletes one (SiteService::canManage); in the UIU Space that is the UIU account. A
 * safety-critical device cannot have a schedule: its off time could never be carried out.
 */
final class ScheduleService
{
    private readonly ScheduleRepository $schedules;
    private readonly SunTimes $sun;

    public function __construct(
        ?ScheduleRepository $schedules = null,
        ?SunTimes $sun = null,
        private readonly ?ClockRepository $clocks = null,
        private readonly ?SiteRepository $sites = null,
    ) {
        $this->schedules = $schedules ?? new ScheduleRepository();
        $this->sun = $sun ?? SunTimes::fromEnv();
    }

    /**
     * can_manage_sites: the sites whose device schedules $viewer may change, so the page shows the
     * Schedule buttons only where saving is allowed (the server checks again on every write).
     *
     * @return array{schedules: list<array<string, mixed>>, sun: array{date: string, dawn: string, dusk: string}, can_manage_sites: list<int>}
     */
    public function list(User $viewer, ?int $siteId = null, ?int $deviceId = null): array
    {
        $sites = $this->sites ?? new SiteRepository();
        $scope = $sites->scopeFor($viewer);
        if ($deviceId !== null) {
            $one = $this->schedules->findByDevice($deviceId);
            $rows = $one === null ? [] : [$one];
        } else {
            $rows = $this->schedules->all($siteId);
        }
        $rows = array_values(array_filter($rows, static fn (array $r): bool => $scope->includes($r['site_id'] ?? null)));
        $manageable = [];
        foreach ($sites->sites() as $site) {
            if (SiteService::canManage($viewer, $site['created_by'])) {
                $manageable[] = $site['id'];
            }
        }
        return ['schedules' => $rows, 'sun' => $this->sunToday($scope), 'can_manage_sites' => $manageable];
    }

    /**
     * Creates or replaces the device's schedule. The newer wish wins: a hand switch made before the save does not
     * hold the schedule back. The answer's "next" says in words what the schedule does next.
     *
     * @param array<string, mixed> $input days (list of MON..SUN), on_at, off_at (HH:MM, DUSK or DAWN),
     *     more (further times: list of {days, on_at, off_at}), enabled (bool, default true)
     * @return array<string, mixed>
     */
    public function save(int $deviceId, array $input, User $actor): array
    {
        $device = $this->requireAccess($deviceId, $actor);
        if ($device['safety_critical']) {
            throw new ValidationException("{$device['name']} is safety-critical, so it cannot have a schedule: a schedule never switches it off.");
        }
        [$days, $onAt, $offAt, $enabled] = self::validate($input);
        $more = TimePeriods::fromInput($input['more'] ?? null, $days, 'on_at', 'off_at', ScheduleWindow::isValidTime(...), 'on and off must be a time such as 18:00, or DUSK or DAWN.');
        $this->schedules->save($deviceId, $days, $onAt, $offAt, $enabled, $actor->id, $more);
        $saved = $this->schedules->findByDevice($deviceId) ?? throw new NotFoundException('The schedule could not be read back.');
        return $saved + ['next' => $this->next($deviceId, [[$onAt, $offAt, $days], ...$more], $enabled)];
    }

    /**
     * @param list<array{string, string, list<string>}> $periods
     */
    private function next(int $deviceId, array $periods, bool $enabled): string
    {
        if (!$enabled) {
            return 'It is paused, so it does nothing yet.';
        }
        $now = ($this->clocks ?? new ClockRepository(Database::connection()))->ofDevice($deviceId) ?? date('Y-m-d H:i:s');
        $window = ScheduleWindow::withSun($this->sun)->nowOrNext($periods, $now);
        if ($window === null) {
            return '';
        }
        $this->schedules->endManualHourAt($deviceId, max($now, $window['start']));
        if ($window['start'] <= $now) {
            return 'Its time is now: it is kept on until ' . substr($window['end'], 11, 5) . '.';
        }
        $date = substr($window['start'], 0, 10);
        $day = match ($date) {
            substr($now, 0, 10) => 'today',
            date('Y-m-d', (int) strtotime(substr($now, 0, 10) . ' +1 day')) => 'tomorrow',
            default => 'on ' . date('l', (int) strtotime($date)),
        };
        return "It switches on $day at " . substr($window['start'], 11, 5) . '.';
    }

    public function delete(int $id, User $actor): void
    {
        $missing = 'There is no schedule with this id.';
        $schedule = $this->schedules->find($id) ?? throw new NotFoundException($missing);
        $this->requireAccess((int) $schedule['device_id'], $actor, $missing);
        $this->schedules->delete($id);
    }

    /**
     * @param array<string, mixed> $input
     * @return array{0: list<string>, 1: string, 2: string, 3: bool}
     */
    public static function validate(array $input): array
    {
        $days = $input['days'] ?? null;
        if (!is_array($days) || $days === [] || !array_is_list($days)) {
            throw new ValidationException('Choose at least one day.');
        }
        foreach ($days as $day) {
            if (!is_string($day) || !in_array($day, ScheduleWindow::DAYS, true)) {
                throw new ValidationException('Days must be MON, TUE, WED, THU, FRI, SAT or SUN.');
            }
        }
        $days = array_values(array_filter(ScheduleWindow::DAYS, static fn (string $d): bool => in_array($d, $days, true)));

        $times = [];
        foreach (['on_at' => 'on time', 'off_at' => 'off time'] as $key => $label) {
            $value = $input[$key] ?? null;
            if (!is_string($value) || !ScheduleWindow::isValidTime(strtoupper(trim($value)))) {
                throw new ValidationException("The $label must be a time such as 18:00, or DUSK or DAWN.");
            }
            $times[$key] = strtoupper(trim($value));
        }
        if ($times['on_at'] === $times['off_at']) {
            throw new ValidationException('The on time and the off time must be different.');
        }

        $enabled = $input['enabled'] ?? true;
        if (!is_bool($enabled)) {
            throw new ValidationException('enabled must be true or false.');
        }
        return [$days, $times['on_at'], $times['off_at'], $enabled];
    }

    /**
     * Somebody else's device looks the same as none (SEC-10).
     *
     * @return array{id: int, name: string, safety_critical: bool, site_id: ?int, created_by: ?int}
     */
    private function requireAccess(int $deviceId, User $actor, string $missing = 'There is no device with this id.'): array
    {
        $device = $this->schedules->deviceAccess($deviceId);
        if ($device === null || !SiteService::canManage($actor, $device['created_by'])) {
            throw new NotFoundException($missing);
        }
        return $device;
    }

    /** @return array{date: string, dawn: string, dusk: string} dawn and dusk on the day the viewer's pages show */
    private function sunToday(SpaceScope $scope): array
    {
        $clocks = $this->clocks ?? new ClockRepository(Database::connection());
        $simTime = $clocks->time($clocks->forScope($scope));
        $date = $simTime !== null ? substr($simTime, 0, 10) : date('Y-m-d');
        $fmt = static fn (int $m): string => sprintf('%02d:%02d', intdiv($m, 60), $m % 60);
        return [
            'date' => $date,
            'dawn' => $fmt($this->sun->minuteOf('DAWN', $date)),
            'dusk' => $fmt($this->sun->minuteOf('DUSK', $date)),
        ];
    }
}
