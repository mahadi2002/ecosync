<?php
declare(strict_types=1);

namespace Tests\Integration;

/** J-5 over HTTP: every waiting after-hours question of one floor or one room answered with one click. */
final class AfterHoursTogetherApiTest extends HttpApiTestCase
{
    private const STRANGER = 'stranger@after-hours-together.test';
    private const PASSWORD = 'AfterHours@Api2026';

    protected function setUp(): void
    {
        $pdo = $this->pdo();
        foreach (['login_attempts', 'alerts', 'device_state_log', 'site_hours'] as $table) {
            $pdo->exec("DELETE FROM $table");
        }
        $pdo->exec("UPDATE devices SET state = 'OFF', override_until = NULL, safety_critical = IF(name = 'Projector-301', 0, safety_critical)");
        $pdo->exec("UPDATE sim_state SET sim_time = '2026-12-21 18:30:00', running = 0 WHERE id = 1");
        $this->addUser(self::STRANGER, self::PASSWORD);
        $this->startServer();
    }

    protected function tearDown(): void
    {
        $this->pdo()->exec("UPDATE sim_state SET sim_time = '2026-12-21 00:00:00' WHERE id = 1");
        $this->pdo()->exec('DELETE FROM alerts');
        $this->pdo()->exec("UPDATE devices SET safety_critical = 0 WHERE name = 'Projector-301'");
        parent::tearDown();
    }

    private function ask(string $device): int
    {
        $this->pdo()->prepare("UPDATE devices SET state = 'ON' WHERE name = ?")->execute([$device]);
        $this->pdo()->prepare(
            "INSERT INTO alerts (device_id, type, severity, message, sim_time, action_status)
             SELECT id, 'AFTER_HOURS', 'INFO', name, '2026-12-21 18:30:00', 'PENDING' FROM devices WHERE name = ?"
        )->execute([$device]);
        return (int) $this->pdo()->lastInsertId();
    }

    /** @return array<string, string> device => state */
    private function states(): array
    {
        return $this->pdo()->query("SELECT name, state FROM devices WHERE name IN ('AC-301', 'Lights-301', 'AC-302', 'Projector-301', 'Lights-302')")
            ->fetchAll(\PDO::FETCH_KEY_PAIR);
    }

    public function testTurnOffAFloorSkipsSafetyCriticalDevicesAndNamesThem(): void
    {
        foreach (['AC-301', 'Lights-301', 'AC-302', 'Projector-301'] as $device) {
            $seen = $this->ask($device);
        }
        $this->pdo()->exec("UPDATE devices SET safety_critical = 1 WHERE name = 'Projector-301'"); // marked after the question came
        $this->ask('Lights-302'); // asked after the page was drawn
        $csrf = $this->logIn('uiu@ecosync.local', 'EcoSync@2026');
        $items = $this->call('GET', 'api/after-hours.php')[2]['data'];
        self::assertCount(5, $items);
        $floor = $items[0]['floor_id'];
        self::assertSame([$floor], array_values(array_unique(array_column($items, 'floor_id'))), 'the pilot rooms are on one floor');
        $body = ['floor_id' => $floor, 'action' => 'TURN_OFF', 'up_to' => $seen];
        self::assertSame(403, $this->call('POST', 'api/after-hours.php', $body)[0], 'CSRF');

        [$status, , $out] = $this->call('POST', 'api/after-hours.php', $body, $csrf);

        self::assertSame(200, $status);
        self::assertSame(3, $out['data']['turned_off']);
        self::assertSame(['Projector-301'], array_column($out['data']['left_on'], 'device'));
        self::assertSame(['AC-301' => 'OFF', 'Lights-301' => 'OFF', 'AC-302' => 'OFF', 'Projector-301' => 'ON', 'Lights-302' => 'ON'],
            array_replace(array_fill_keys(['AC-301', 'Lights-301', 'AC-302', 'Projector-301', 'Lights-302'], ''), $this->states()));
        self::assertSame([['3', 'MANUAL']], $this->pdo()->query(
            "SELECT CAST(COUNT(*) AS CHAR), l.source FROM device_state_log l JOIN users u ON u.id = l.user_id
             WHERE u.email = 'uiu@ecosync.local' AND l.to_state = 'OFF' GROUP BY l.source"
        )->fetchAll(\PDO::FETCH_NUM), 'each switch is in the log with the person');
        self::assertEqualsCanonicalizing(['Projector-301', 'Lights-302'], array_column($this->call('GET', 'api/after-hours.php')[2]['data'], 'device'));
        self::assertSame(0, $this->call('POST', 'api/after-hours.php', $body, $csrf)[2]['data']['turned_off'], 'a second click changes nothing');
    }

    public function testKeepARoomOnUntilTomorrow(): void
    {
        $this->ask('AC-301');
        $this->ask('Lights-301');
        $this->ask('AC-302');
        $csrf = $this->logIn('uiu@ecosync.local', 'EcoSync@2026');
        $room = (int) $this->pdo()->query("SELECT zone_id FROM devices WHERE name = 'AC-301'")->fetchColumn();
        self::assertSame(400, $this->call('POST', 'api/after-hours.php', ['zone_id' => $room, 'action' => 'KEEP_ON', 'until' => 'later'], $csrf)[0]);

        [$status, , $out] = $this->call('POST', 'api/after-hours.php', ['zone_id' => $room, 'action' => 'KEEP_ON', 'until' => 'TOMORROW'], $csrf);

        self::assertSame([200, 2], [$status, $out['data']['kept_on']]);
        self::assertSame('2026-12-22 09:00:00', $out['data']['keep_until']);
        self::assertSame('ON', $this->states()['AC-301']);
        self::assertSame(['AC-302'], array_column($this->call('GET', 'api/after-hours.php')[2]['data'], 'device'), 'the other room still waits');
    }

    public function testOnlyTheOwnerAnswersAndOnlyOnePlaceAtATime(): void
    {
        $this->ask('AC-301');
        [$room, $floor] = $this->pdo()->query(
            "SELECT z.id, u.floor_id FROM devices d JOIN zones z ON z.id = d.zone_id JOIN units u ON u.id = z.unit_id WHERE d.name = 'AC-301'"
        )->fetch(\PDO::FETCH_NUM);
        $csrf = $this->logIn(self::STRANGER, self::PASSWORD);
        foreach ([['floor_id' => (int) $floor], ['zone_id' => (int) $room], ['floor_id' => 999999]] as $where) {
            foreach ([['action' => 'TURN_OFF'], ['action' => 'KEEP_ON', 'until' => 'TOMORROW']] as $answer) {
                self::assertSame(404, $this->call('POST', 'api/after-hours.php', $where + $answer, $csrf)[0], "another User's place is not there");
            }
        }
        self::assertSame('ON', $this->states()['AC-301']);
        self::assertSame('PENDING', $this->pdo()->query('SELECT action_status FROM alerts')->fetchColumn());

        $this->cookie = '';
        $csrf = $this->logIn('uiu@ecosync.local', 'EcoSync@2026');
        self::assertSame(400, $this->call('POST', 'api/after-hours.php', ['floor_id' => (int) $floor, 'zone_id' => (int) $room, 'action' => 'TURN_OFF'], $csrf)[0]);
        self::assertSame(400, $this->call('POST', 'api/after-hours.php', ['floor_id' => 'x', 'action' => 'TURN_OFF'], $csrf)[0]);
        self::assertSame(400, $this->call('POST', 'api/after-hours.php', ['floor_id' => (int) $floor, 'action' => 'DANCE'], $csrf)[0]);
    }
}
