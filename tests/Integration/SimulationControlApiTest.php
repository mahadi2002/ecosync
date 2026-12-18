<?php
declare(strict_types=1);

namespace Tests\Integration;

/** CR-001 (SCRUM-98): only the Super Admin may play, pause, step or reset the shared clock. */
final class SimulationControlApiTest extends HttpApiTestCase
{
    protected function setUp(): void
    {
        $pdo = $this->pdo();
        $pdo->exec('DELETE FROM login_attempts');
        $pdo->exec("UPDATE sim_state SET sim_time = '2026-12-21 08:15:00', running = 0, last_tick_real = NULL");
        $this->addAdmin('control-op@test.local', 'Control#Pass1');
        $this->startServer();
    }

    public function testAnOperatorSeesTheClockButCannotControlIt(): void
    {
        $csrf = $this->logIn('control-op@test.local', 'Control#Pass1');
        [$status, , $body] = $this->call('GET', 'api/simulation/control.php');
        self::assertSame(200, $status);
        self::assertFalse($body['data']['can_control']);
        foreach (['play', 'pause', 'step', 'reset'] as $action) {
            [$status] = $this->call('POST', 'api/simulation/control.php', ['action' => $action], $csrf);
            self::assertSame(403, $status, $action);
        }
        self::assertSame('2026-12-21 08:15:00', $this->pdo()->query('SELECT sim_time FROM sim_state')->fetchColumn());
    }

    public function testTheSuperAdminControlsTheClock(): void
    {
        $csrf = $this->logIn('superadmin@ecosync.local', 'EcoSync@2026');
        [, , $body] = $this->call('GET', 'api/simulation/control.php');
        self::assertTrue($body['data']['can_control']);
        self::assertSame('simulation', $body['data']['mode']);
        [$status, , $body] = $this->call('POST', 'api/simulation/control.php', ['action' => 'step', 'minutes' => 15], $csrf);
        self::assertSame(200, $status);
        self::assertSame('2026-12-21 08:30:00', $body['data']['sim_time']);
    }
}
