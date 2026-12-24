<?php
declare(strict_types=1);

namespace Tests\Integration;

/** CR-001 (SCRUM-98): with APP_MODE=live even the Super Admin cannot stop or rewind the real clock. */
final class SimulationControlLiveApiTest extends HttpApiTestCase
{
    protected function extraEnv(): string
    {
        return "APP_MODE=live\nAPP_DEBUG=1\n"; // APP_DEBUG: a 500 shows its message in the failure
    }

    protected function setUp(): void
    {
        $this->pdo()->exec('DELETE FROM login_attempts');
        // Three minutes ago, not midnight: the first tick replays every minute it missed, so late in the day
        // the request would outlast the client's timeout.
        $this->pdo()->prepare('UPDATE sim_state SET sim_time = ?')->execute([date('Y-m-d H:i:00', max((int) strtotime('today'), time() - 180))]);
        $this->startServer();
    }

    public function testControlsAreOffAndRefusedInLiveMode(): void
    {
        $csrf = $this->logIn('uiu@ecosync.local', 'EcoSync@2026');
        [, , $body] = $this->call('GET', 'api/simulation/control.php');
        self::assertFalse($body['data']['can_control']);
        [$status, , $body] = $this->call('POST', 'api/simulation/control.php', ['action' => 'reset'], $csrf);
        self::assertSame(409, $status);
        self::assertStringContainsString('live mode', $body['error']);

        [$status, , $body] = $this->call('POST', 'api/simulation/tick.php', null, $csrf);
        self::assertSame(200, $status, (string) json_encode($body));
        self::assertSame('live', $body['data']['mode']);
        self::assertSame(date('Y-m-d'), substr($body['data']['sim_time'], 0, 10), 'the clock is today');
    }
}
