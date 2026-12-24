<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Exceptions\ForbiddenException;
use App\Exceptions\ValidationException;
use App\Models\User;
use App\Repositories\AlertRepository;
use App\Services\AlertService;
use App\Services\SpaceScope;
use App\Simulation\SimulationEngineFactory;
use App\Simulation\NoRules;
use App\Simulation\ScenarioLoader;
use App\Simulation\SimulationEngine;
use App\Repositories\SimulationRepository;

/** SCRUM-33 (FR-14): alerts raised by a scan, no duplicates while unread, mark read. */
final class AlertServiceTest extends DatabaseTestCase
{
    private const DAY = '2026-12-21';

    private function service(): AlertService
    {
        return new AlertService(new AlertRepository($this->pdo()), SimulationEngineFactory::afterHours($this->pdo()));
    }

    protected function setUp(): void
    {
        foreach (['alerts', 'energy_readings', 'occupancy_log', 'device_state_log', 'external_cache'] as $table) {
            $this->pdo()->exec("DELETE FROM $table");
        }
        // Everything OFF and every zone empty unless a test turns something on.
        $this->pdo()->exec("UPDATE devices SET state = 'OFF'");
    }

    private function deviceId(string $name): int
    {
        $stmt = $this->pdo()->prepare('SELECT id FROM devices WHERE name = ?');
        $stmt->execute([$name]);
        return (int) $stmt->fetchColumn();
    }

    private function on(string $name): int
    {
        $this->pdo()->prepare("UPDATE devices SET state = 'ON' WHERE name = ?")->execute([$name]);
        return $this->deviceId($name);
    }

    private function occupancy(int $zoneId, int $occupied, string $time): void
    {
        $this->pdo()->prepare("INSERT INTO occupancy_log (zone_id, occupied, source, sim_time) VALUES (?, ?, 'SCENARIO', ?)")
            ->execute([$zoneId, $occupied, self::DAY . " $time"]);
    }

    private function reading(int $deviceId, float $watts, string $time): void
    {
        $this->pdo()->prepare('INSERT INTO energy_readings (device_id, watts, sim_time) VALUES (?, ?, ?)')
            ->execute([$deviceId, $watts, self::DAY . " $time"]);
    }

    private function stateLog(int $deviceId, string $to, string $time): void
    {
        $this->pdo()->prepare("INSERT INTO device_state_log (device_id, from_state, to_state, source, sim_time) VALUES (?, 'OFF', ?, 'SCENARIO', ?)")
            ->execute([$deviceId, $to, self::DAY . " $time"]);
    }

    /** @return list<array<string, mixed>> */
    private function alerts(): array
    {
        return $this->pdo()->query('SELECT * FROM alerts ORDER BY id')->fetchAll();
    }

    /** @return list<string> "TYPE:SEVERITY" */
    private function kinds(): array
    {
        return array_map(static fn (array $a): string => $a['type'] . ':' . $a['severity'], $this->alerts());
    }

    public function testOverRatedIsCritical(): void
    {
        $id = $this->on('AC-301');
        $this->occupancy(1, 1, '08:00:00');
        $this->reading($id, 1800, '13:00:00');
        $this->stateLog($id, 'ON', '09:00:00');

        $this->service()->scan(self::DAY . ' 14:00:00');

        self::assertSame(['OVER_RATED:CRITICAL'], $this->kinds());
        self::assertSame($id, (int) $this->alerts()[0]['device_id']);
        self::assertStringContainsString('1800', $this->alerts()[0]['message']);
    }

    public function testNormalOrSupersededReadingRaisesNothing(): void
    {
        $id = $this->on('AC-301');
        $this->occupancy(1, 1, '08:00:00');
        $this->reading($id, 1800, '12:00:00');
        $this->reading($id, 1400, '13:00:00'); // the latest reading is back under 1500 W
        $this->stateLog($id, 'ON', '09:00:00');

        $this->service()->scan(self::DAY . ' 14:00:00');

        self::assertSame([], $this->alerts());
    }

    public function testLongRuntimeIsWarning(): void
    {
        $id = $this->on('AC-301');
        $this->occupancy(1, 1, '08:00:00');
        $this->stateLog($id, 'ON', '01:00:00'); // 13 hours before 14:00

        $this->service()->scan(self::DAY . ' 14:00:00');

        self::assertSame(['LONG_RUNTIME:WARNING'], $this->kinds());
    }

    public function testTwelveHoursOrLessIsNotLongRuntime(): void
    {
        $id = $this->on('AC-301');
        $this->occupancy(1, 1, '08:00:00');
        $this->stateLog($id, 'ON', '02:00:00'); // exactly 12 hours

        $this->service()->scan(self::DAY . ' 14:00:00');

        self::assertSame([], $this->alerts());
    }

    public function testDeviceOnSinceDayStartWithoutLogCountsFromMidnight(): void
    {
        $this->on('AC-301');
        $this->occupancy(1, 1, '08:00:00');

        $this->service()->scan(self::DAY . ' 13:00:00');

        self::assertSame(['LONG_RUNTIME:WARNING'], $this->kinds());
    }

    public function testEmptyZoneIsInfoDuringWorkingHours(): void
    {
        $this->on('AC-301');
        $this->occupancy(1, 0, '10:00:00');
        $this->stateLog($this->deviceId('AC-301'), 'ON', '09:00:00');

        $this->service()->scan(self::DAY . ' 14:00:00');

        self::assertSame(['EMPTY_ZONE:INFO'], $this->kinds());
    }

    /** J-5, D-08: at 00:01 every light still on in an empty room was an alert, before the rules had their turn. */
    public function testEmptyRoomIsWasteOnlyAfterAnHourOnAndEmpty(): void
    {
        $id = $this->on('AC-301');
        $this->occupancy(1, 1, '09:00:00');
        $this->occupancy(1, 0, '10:00:00');
        $this->stateLog($id, 'ON', '09:00:00');
        self::assertSame(0, $this->service()->scan(self::DAY . ' 10:30:00'), 'empty for 30 minutes');
        self::assertSame(1, $this->service()->scan(self::DAY . ' 11:00:00'), 'empty for an hour');

        $this->pdo()->exec('DELETE FROM alerts');
        $this->stateLog($id, 'ON', '11:30:00');
        self::assertSame(0, $this->service()->scan(self::DAY . ' 12:00:00'), 'switched on 30 minutes ago');
    }

    public function testADeviceItsScheduleKeepsOnInAnEmptyRoomIsNoAlert(): void
    {
        foreach (['Lights-301', 'AC-301'] as $name) {
            $id = $this->on($name);
            $this->reading($id, 100, '02:59:00');
        }
        $this->pdo()->prepare("INSERT INTO device_schedules (device_id, days, on_at, off_at) VALUES (?, 'SUN,MON', 'DUSK', 'DAWN')")
            ->execute([$this->deviceId('Lights-301')]);
        try {
            $this->service()->scan(self::DAY . ' 03:00:00');
        } finally {
            $this->pdo()->exec('DELETE FROM device_schedules');
        }
        self::assertSame([$this->deviceId('AC-301')], array_values(array_unique(array_map(static fn (array $a): int => (int) $a['device_id'], $this->alerts()))),
            'the light is on on purpose; the forgotten AC is told');
        self::assertEqualsCanonicalizing(['EMPTY_ZONE:INFO', 'ANOMALY:WARNING', 'AFTER_HOURS:INFO'], $this->kinds());
    }

    public function testAReadEmptyRoomAlertComesBackOnlyAfterTheDeviceWasSwitchedAgain(): void
    {
        $id = $this->on('AC-301');
        $this->stateLog($id, 'ON', '09:00:00');
        $this->occupancy(1, 0, '09:00:00');
        self::assertSame(1, $this->service()->scan(self::DAY . ' 11:00:00'));
        $this->service()->markRead(null);
        self::assertSame(0, $this->service()->scan(self::DAY . ' 11:01:00'), 'the person has seen it');

        $this->stateLog($id, 'ON', '12:00:00'); // off and on again
        self::assertSame(1, $this->service()->scan(self::DAY . ' 13:00:00'));
        $this->service()->markRead(null);

        self::assertSame(0, $this->service()->scan(self::DAY . ' 13:30:00'));
        self::assertSame(1, $this->service()->scan(self::DAY . ' 11:30:00'), 'after a reset the day is told afresh');
    }

    public function testAnEmptyRoomIsToldOnceEachTimeItIsLeftEmpty(): void
    {
        $id = $this->on('AC-301');
        $this->stateLog($id, 'ON', '07:00:00');
        $this->occupancy(1, 0, '08:00:00');
        self::assertSame(1, $this->emptyRoomAlertsAfter(self::DAY . ' 10:00:00'));
        $this->occupancy(1, 1, '10:30:00');
        self::assertSame(1, $this->emptyRoomAlertsAfter(self::DAY . ' 11:00:00'), 'in use');
        $this->occupancy(1, 0, '13:00:00');
        self::assertSame(1, $this->emptyRoomAlertsAfter(self::DAY . ' 13:30:00'), 'empty for half an hour');
        self::assertSame(2, $this->emptyRoomAlertsAfter(self::DAY . ' 14:00:00'), 'used, and empty again for an hour');
        self::assertSame(2, $this->emptyRoomAlertsAfter(self::DAY . ' 16:30:00'), 'once for this time');
        self::assertSame(2, $this->emptyRoomAlertsAfter('2026-12-23 09:00:00'), 'nor two days later');
    }

    /** Scans, reads every alert, and counts the EMPTY_ZONE alerts so far. */
    private function emptyRoomAlertsAfter(string $simTime): int
    {
        $this->service()->scan($simTime);
        $this->service()->markRead(null);
        return count(array_keys($this->kinds(), 'EMPTY_ZONE:INFO', true));
    }

    public function testOccupancyIsTheLatestRowAtOrBeforeSimTime(): void
    {
        $id = $this->on('AC-301');
        $this->stateLog($id, 'ON', '09:00:00');
        $this->occupancy(1, 0, '10:00:00');
        $this->occupancy(1, 1, '15:00:00'); // after the sim time: must not count yet

        $this->service()->scan(self::DAY . ' 14:00:00');

        self::assertSame(['EMPTY_ZONE:INFO'], $this->kinds());
    }

    public function testOccupiedZoneInWorkingHoursRaisesNothing(): void
    {
        $id = $this->on('AC-301');
        $this->stateLog($id, 'ON', '09:00:00');
        $this->occupancy(1, 1, '09:00:00');

        $this->service()->scan(self::DAY . ' 14:00:00');

        self::assertSame([], $this->alerts());
    }

    public function testAfterHoursIsInfo(): void
    {
        $id = $this->on('AC-301');
        $this->stateLog($id, 'ON', '15:00:00');
        $this->occupancy(1, 1, '09:00:00'); // occupied, so only the hours are wrong

        $this->service()->scan(self::DAY . ' 19:00:00');

        self::assertSame(['AFTER_HOURS:INFO'], $this->kinds());
    }

    public function testWorkingHoursEdgesAreInclusiveAtStartExclusiveAtEnd(): void
    {
        $id = $this->on('AC-301');
        $this->occupancy(1, 1, '08:00:00');
        $this->stateLog($id, 'ON', '08:00:00');

        $this->service()->scan(self::DAY . ' 09:00:00');
        self::assertSame([], $this->alerts());

        $this->service()->scan(self::DAY . ' 18:00:00');
        self::assertSame(['AFTER_HOURS:INFO'], $this->kinds());
    }

    public function testEmptyZoneAfterHoursRaisesBoth(): void
    {
        $id = $this->on('AC-301');
        $this->stateLog($id, 'ON', '15:00:00');
        $this->occupancy(1, 0, '17:00:00');

        $this->service()->scan(self::DAY . ' 19:00:00');

        self::assertEqualsCanonicalizing(['EMPTY_ZONE:INFO', 'AFTER_HOURS:INFO'], $this->kinds());
    }

    public function testSafetyCriticalDeviceGetsNoEmptyRoomOrAfterHoursAlert(): void
    {
        // SCRUM-105: the Server Rack is meant to stay ON in an empty Lab 4 at night.
        $id = $this->on('Server Rack');
        $this->stateLog($id, 'ON', '15:00:00');
        $this->occupancy(3, 0, '17:00:00');

        $this->service()->scan(self::DAY . ' 19:00:00');

        self::assertSame([], $this->alerts());
    }

    public function testSafetyCriticalDeviceStillGetsOverRatedButNoLongRuntime(): void
    {
        $id = $this->on('Server Rack');
        $this->stateLog($id, 'ON', '06:00:00');
        $this->occupancy(3, 0, '06:00:00');
        $this->reading($id, 1300, '19:00:00');

        $this->service()->scan(self::DAY . ' 19:00:00');

        self::assertSame(['OVER_RATED:CRITICAL'], $this->kinds()); // it is meant to run all day
    }

    public function testOffDeviceRaisesNothing(): void
    {
        $this->reading($this->deviceId('AC-301'), 9000, '13:00:00');

        $this->service()->scan(self::DAY . ' 19:00:00');

        self::assertSame([], $this->alerts());
    }

    public function testApiDownIsWarningPerSource(): void
    {
        $this->pdo()->exec(
            "INSERT INTO external_cache (source, payload, fetched_at, ok, last_attempt_at) VALUES
             ('WEATHER', '{}', '2026-12-21 08:00:00', 0, '2026-12-21 09:00:00'),
             ('CARBON', '{}', '2026-12-21 08:00:00', 1, '2026-12-21 09:00:00')"
        );

        $this->service()->scan(self::DAY . ' 10:00:00');

        self::assertSame(['API_DOWN:WARNING'], $this->kinds());
        self::assertNull($this->alerts()[0]['device_id']);
        self::assertStringContainsString('No fresh weather data', $this->alerts()[0]['message']);
    }

    public function testSecondScanDoesNotDuplicateUnreadAlerts(): void
    {
        $id = $this->on('AC-301');
        $this->reading($id, 1800, '13:00:00');
        $this->stateLog($id, 'ON', '01:00:00');
        $this->occupancy(1, 0, '10:00:00');
        $this->pdo()->exec(
            "INSERT INTO external_cache (source, payload, fetched_at, ok) VALUES ('CARBON', '{}', '2026-12-21 08:00:00', 0)"
        );

        $first = $this->service()->scan(self::DAY . ' 19:00:00');
        $second = $this->service()->scan(self::DAY . ' 19:00:01');

        self::assertSame(5, $first); // OVER_RATED, LONG_RUNTIME, EMPTY_ZONE, AFTER_HOURS, API_DOWN
        self::assertSame(0, $second);
        self::assertCount(5, $this->alerts());
    }

    public function testApiDownDedupesPerSourceNotAcrossSources(): void
    {
        $this->pdo()->exec(
            "INSERT INTO external_cache (source, payload, fetched_at, ok) VALUES ('WEATHER', '{}', '2026-12-21 08:00:00', 0)"
        );
        $this->service()->scan(self::DAY . ' 10:00:00');
        $this->pdo()->exec("UPDATE external_cache SET ok = 0 WHERE source = 'WEATHER'");
        $this->pdo()->exec(
            "INSERT INTO external_cache (source, payload, fetched_at, ok) VALUES ('CARBON', '{}', '2026-12-21 08:00:00', 0)"
        );

        $created = $this->service()->scan(self::DAY . ' 10:00:05');

        self::assertSame(1, $created); // CARBON is new, WEATHER is still unread
        self::assertCount(2, $this->alerts());
    }

    public function testAfterMarkingReadTheSameConditionRaisesAgain(): void
    {
        $id = $this->on('AC-301');
        $this->reading($id, 1800, '13:00:00');
        $this->occupancy(1, 1, '08:00:00');
        $this->stateLog($id, 'ON', '09:00:00');
        $this->service()->scan(self::DAY . ' 14:00:00');
        $alertId = (int) $this->alerts()[0]['id'];

        self::assertSame(1, $this->service()->markRead([$alertId]));
        $this->service()->scan(self::DAY . ' 14:00:01');

        self::assertCount(2, $this->alerts());
        self::assertSame([1, 0], array_map(static fn (array $a): int => (int) $a['is_read'], $this->alerts()));
    }

    public function testSafetyBlockedIsCritical(): void
    {
        $id = $this->deviceId('Server Rack');

        $this->service()->safetyBlocked($id, 'Lights off in empty zones', self::DAY . ' 12:00:00');

        $alerts = $this->alerts();
        self::assertSame(['SAFETY_BLOCKED:CRITICAL'], $this->kinds());
        self::assertSame($id, (int) $alerts[0]['device_id']);
        self::assertStringContainsString('Server Rack', $alerts[0]['message']);
        self::assertStringContainsString('Lights off in empty zones', $alerts[0]['message']);
        self::assertSame(self::DAY . ' 12:00:00', $alerts[0]['sim_time']);
    }

    public function testSafetyBlockedDoesNotDuplicateWhileUnread(): void
    {
        $id = $this->deviceId('Server Rack');
        $this->service()->safetyBlocked($id, 'Rule A', self::DAY . ' 12:00:00');
        $this->service()->safetyBlocked($id, 'Rule B', self::DAY . ' 12:00:05');

        self::assertCount(1, $this->alerts());
    }

    public function testSafetyBlockedUnknownDeviceIsRejected(): void
    {
        $this->expectException(ValidationException::class);
        $this->service()->safetyBlocked(999999, 'Rule A', self::DAY . ' 12:00:00');
    }

    public function testListIsNewestFirstWithLimitAndUnreadFilter(): void
    {
        $ids = [];
        foreach (['AC-301', 'AC-302', 'AC-Lab4'] as $name) {
            $ids[$name] = $this->deviceId($name);
            $this->service()->safetyBlocked($ids[$name], 'Rule', self::DAY . ' 12:00:00');
        }
        $all = $this->service()->list(50, false);
        self::assertSame([$ids['AC-Lab4'], $ids['AC-302'], $ids['AC-301']], array_column($all, 'device_id'));

        self::assertCount(2, $this->service()->list(2, false));

        $this->service()->markRead([(int) $all[0]['id']]);
        $unread = $this->service()->list(50, true);
        self::assertCount(2, $unread);
        self::assertSame([$ids['AC-302'], $ids['AC-301']], array_column($unread, 'device_id'));
        self::assertSame(['id', 'device_id', 'device_name', 'type', 'severity', 'message', 'is_read', 'sim_time', 'created_at',
            'action_status', 'deadline', 'keep_until', 'answered_by'], array_keys($all[0]), 'SCRUM-122: the answer to an after-hours alert');
    }

    public function testListLimitIsValidated(): void
    {
        $this->expectException(ValidationException::class);
        $this->service()->list(0, false);
    }

    public function testMarkReadAllAndNoneFound(): void
    {
        $this->service()->safetyBlocked($this->deviceId('AC-301'), 'Rule', self::DAY . ' 12:00:00');
        $this->service()->safetyBlocked($this->deviceId('AC-302'), 'Rule', self::DAY . ' 12:00:00');

        self::assertSame(0, $this->service()->markRead([999999]));
        self::assertSame(2, $this->service()->markRead(null));
        self::assertSame([], $this->service()->list(50, true));
    }

    /**
     * CR-002 (audit M2): alerts belong to their device's Space. A User who does not own the Space neither sees nor
     * marks them, and the owner (here the UIU account) clears a CRITICAL one too.
     */
    public function testOnlyTheOwnerOfTheSpaceSeesAndMarksItsAlerts(): void
    {
        $this->service()->safetyBlocked($this->deviceId('AC-301'), 'Rule', self::DAY . ' 12:00:00'); // CRITICAL
        $this->service()->deviceUnreachable($this->deviceId('AC-302')); // WARNING
        $critical = (int) array_values(array_filter($this->service()->list(50, true), static fn (array $a): bool => $a['severity'] === 'CRITICAL'))[0]['id'];
        $pdo = $this->pdo();
        $stranger = new User(999, 'Stranger', 'stranger@alerts.test', 'x', User::USER, User::ACTIVE, '2026-12-17 00:00:00');
        $uiu = new User(2, 'UIU Building', 'uiu@ecosync.local', 'x', User::USER, User::ACTIVE, '2026-12-17 00:00:00');
        $as = static fn (User $u): AlertService => new AlertService(new AlertRepository($pdo, SpaceScope::of($u, $pdo)));

        self::assertSame([], $as($stranger)->list(50, true), "another User sees no alert of the UIU Space");
        self::assertSame(0, $as($stranger)->markRead(null, $stranger), 'and marks none');
        $severities = array_values(array_unique(array_column($as($uiu)->list(50, true), 'severity')));
        sort($severities);
        self::assertSame(['CRITICAL', 'WARNING'], $severities);
        self::assertSame(1, $as($uiu)->markRead([$critical], $uiu), 'the owner clears a CRITICAL alert');
        self::assertSame(1, $as($uiu)->markRead(null, $uiu));
        self::assertSame([], $this->service()->list(50, true));
    }

    public function testMarkReadRejectsBadIds(): void
    {
        $this->expectException(ValidationException::class);
        $this->service()->markRead(['abc']);
    }

    public function testAlertsAreForUsersNotForAccountManagers(): void
    {
        $make = static fn (string $role): User => new User(1, 'N', 'n@x.test', 'h', $role, User::ACTIVE, '2026-12-21 00:00:00');

        AlertService::assertMayAccess($make(User::USER));
        foreach ([User::SUPER_ADMIN, User::ADMIN, 'VIEWER'] as $role) {
            try {
                AlertService::assertMayAccess($make($role));
                self::fail("$role must not use alerts");
            } catch (ForbiddenException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testSimulationStepRunsTheScan(): void
    {
        $this->on('AC-301');
        $this->occupancy(1, 0, '00:00:00');
        $engine = new SimulationEngine(
            new SimulationRepository($this->pdo()),
            new ScenarioLoader(dirname(__DIR__, 2) . '/scenarios'),
            new NoRules(),
            alerts: $this->service(),
        );
        $engine->reset();
        $engine->step(60);

        self::assertContains('EMPTY_ZONE:INFO', $this->kinds());
    }
}
