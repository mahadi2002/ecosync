<?php
declare(strict_types=1);

namespace Tests\Integration;

/** The power-cut drill over HTTP: what goes off, what comes back, who may do it. */
final class PowerCutApiTest extends HttpApiTestCase
{
    private const UIU = ['uiu@ecosync.local', 'EcoSync@2026'];
    private const OTHER = ['other@power-cut.test', 'Power@Cut2026'];

    protected function setUp(): void
    {
        $this->pdo()->exec('DELETE FROM login_attempts');
        $this->addUser(...self::OTHER);
        $this->startServer();
    }

    /** @return array<string, string> name => state */
    private function states(): array
    {
        return $this->pdo()->query('SELECT name, state FROM devices ORDER BY id')->fetchAll(\PDO::FETCH_KEY_PAIR);
    }

    private function step(string $csrf, int $minutes): void
    {
        self::assertSame(200, $this->call('POST', 'api/simulation/control.php', ['action' => 'step', 'minutes' => $minutes], $csrf)[0]);
    }

    public function testACutShedsAndGivesBackExactlyWhatItShed(): void
    {
        $csrf = $this->logIn(...self::UIU);
        $this->call('POST', 'api/simulation/control.php', ['action' => 'reset'], $csrf);
        foreach ([240, 240, 240, 150] as $minutes) {
            $this->step($csrf, $minutes);
        }
        $before = $this->states();
        self::assertSame('ON', $before['AC-301']);

        [$status, , $body] = $this->call('POST', 'api/power-cut.php', ['site_id' => 1, 'action' => 'start'], $csrf);
        self::assertSame(200, $status);
        self::assertSame('2026-12-21 14:30:00', $body['data']['since']);
        self::assertGreaterThan(60, $body['data']['kept_only']['minutes']);
        $during = $this->states();
        self::assertSame(['OFF', 'ON', 'ON'], [$during['AC-301'], $during['Server Rack'], $during['Lights-Lab4']]);
        self::assertSame(409, $this->call('POST', 'api/power-cut.php', ['site_id' => 1, 'action' => 'start'], $csrf)[0], 'already down');

        $this->pdo()->exec("UPDATE devices SET state = 'ON', override_until = NULL WHERE name = 'AC-Faculty'"); // as a schedule would
        $this->step($csrf, 15);
        self::assertSame('OFF', $this->states()['AC-Faculty'], 'the next tick sheds it again');
        $row = $this->pdo()->query("SELECT import_w, export_w, grid_down FROM site_energy_minutes WHERE site_id = 1 AND minute_at = '2026-12-21 14:40:00'")->fetch();
        self::assertSame([0.0, 0.0, 1], [(float) $row['import_w'], (float) $row['export_w'], (int) $row['grid_down']]);

        self::assertSame(200, $this->call('POST', 'api/power-cut.php', ['site_id' => 1, 'action' => 'end'], $csrf)[0]);
        $after = $this->states();
        self::assertSame($before['AC-301'], $after['AC-301']);
        self::assertSame($before['Projector-301'], $after['Projector-301']);
        self::assertSame(409, $this->call('POST', 'api/power-cut.php', ['site_id' => 1, 'action' => 'end'], $csrf)[0], 'already up');
    }

    public function testAResetEndsTheCut(): void
    {
        $csrf = $this->logIn(...self::UIU);
        $this->pdo()->exec("UPDATE devices SET state = 'ON', override_until = NULL WHERE name = 'AC-301'");
        $this->call('POST', 'api/power-cut.php', ['site_id' => 1, 'action' => 'start'], $csrf);
        self::assertSame('OFF', $this->states()['AC-301']);
        self::assertSame(200, $this->call('POST', 'api/simulation/control.php', ['action' => 'reset'], $csrf)[0]);
        self::assertSame('ON', $this->states()['AC-301']);
        self::assertNull($this->pdo()->query('SELECT power_cut_since FROM sites WHERE id = 1')->fetchColumn());
    }

    public function testOnlyTheOwnerAndOnlyAllowedChoices(): void
    {
        self::assertSame(401, $this->call('GET', 'api/power-cut.php')[0]);
        $csrf = $this->logIn(...self::OTHER);
        self::assertSame([], $this->call('GET', 'api/power-cut.php')[2]['data']['places']);
        self::assertSame(403, $this->call('POST', 'api/power-cut.php', ['site_id' => 1, 'action' => 'start'])[0], 'CSRF');
        self::assertSame(404, $this->call('POST', 'api/power-cut.php', ['site_id' => 1, 'action' => 'start'], $csrf)[0]);
        self::assertSame(404, $this->call('PATCH', 'api/power-cut.php', ['device_id' => 1, 'in_power_cut' => 'KEEP'], $csrf)[0]);
        $this->cookie = '';
        $csrf = $this->logIn(...self::UIU);
        self::assertSame(400, $this->call('POST', 'api/power-cut.php', ['site_id' => 1, 'action' => 'pause'], $csrf)[0]);
        self::assertSame(400, $this->call('PATCH', 'api/power-cut.php', ['device_id' => 1, 'in_power_cut' => 'MAYBE'], $csrf)[0]);
        self::assertSame(200, $this->call('PATCH', 'api/power-cut.php', ['device_id' => 1, 'in_power_cut' => 'KEEP'], $csrf)[0]);
        self::assertSame(409, $this->call('PATCH', 'api/power-cut.php', ['device_id' => 9, 'in_power_cut' => 'SHED'], $csrf)[0], 'the server rack');
        $this->cookie = '';
        $csrf = $this->logIn('superadmin@ecosync.local', 'EcoSync@2026');
        self::assertSame(403, $this->call('GET', 'api/power-cut.php')[0], 'an account manager');
    }
}
