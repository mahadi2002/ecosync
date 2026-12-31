<?php
declare(strict_types=1);

namespace Tests\Integration;

/** "20 kWh by 21:00" on the UIU weekday: the charger waits out the dirty hours and the car is still ready. */
final class ChargeJobsApiTest extends HttpApiTestCase
{
    private const UIU = ['uiu@ecosync.local', 'EcoSync@2026'];
    private const CHARGER = 13;

    protected function setUp(): void
    {
        $this->pdo()->exec('DELETE FROM login_attempts');
        $this->startServer();
    }

    /** @return array<string, mixed> */
    private function job(): array
    {
        return $this->call('GET', 'api/charge-jobs.php')[2]['data']['chargers'][0];
    }

    private function to16(): string
    {
        $csrf = $this->logIn(...self::UIU);
        $this->call('POST', 'api/simulation/control.php', ['action' => 'reset'], $csrf);
        for ($i = 0; $i < 4; $i++) {
            $this->call('POST', 'api/simulation/control.php', ['action' => 'step', 'minutes' => 240], $csrf);
        }
        return $csrf;
    }

    public function testTheCarIsReadyAlthoughTheChargerPausedAtHighCarbon(): void
    {
        $csrf = $this->to16();
        [$status] = $this->call('POST', 'api/charge-jobs.php', ['device_id' => self::CHARGER, 'kwh' => 20, 'ready_by' => '21:00'], $csrf);
        self::assertSame(200, $status);
        $seen = [];
        for ($i = 0; $i < 20; $i++) {
            $this->call('POST', 'api/simulation/control.php', ['action' => 'step', 'minutes' => 15], $csrf);
            $now = $this->job();
            $seen[substr($now['now'], 11, 5)] = $now;
        }
        self::assertSame('PAUSED', $seen['17:00']['state'], 'high carbon, and there is time');
        self::assertSame('PAUSED', $seen['18:45']['state']);
        self::assertSame(['ON', true], [$seen['19:00']['state'], $seen['19:00']['job']['must_run']], 'no time left: it runs although carbon is high');
        self::assertSame('DONE', $seen['21:00']['job']['status']);
        self::assertGreaterThanOrEqual(20.0, $seen['21:00']['job']['delivered_kwh']);
        self::assertLessThan(22.0, $seen['21:00']['job']['delivered_kwh']);
        self::assertSame('OFF', $seen['21:00']['state']);
        self::assertLessThan($seen['21:00']['job']['carbon']['kg_at_once'], $seen['21:00']['job']['carbon']['kg']);
        $this->call('POST', 'api/simulation/control.php', ['action' => 'reset'], $csrf);
        self::assertSame(['ON', null], [$this->job()['state'], $this->job()['job']], 'the next day starts with the charger as it was');
    }

    public function testWhatIsRefusedAndCancelled(): void
    {
        $csrf = $this->to16();
        $post = fn (array $body): int => $this->call('POST', 'api/charge-jobs.php', $body + ['device_id' => self::CHARGER, 'kwh' => 10, 'ready_by' => '21:00'], $csrf)[0];
        self::assertSame(400, $post(['kwh' => 60]), 'more than it can give');
        self::assertSame(400, $post(['kwh' => 0]));
        self::assertSame(400, $post(['ready_by' => '25:00']));
        self::assertSame(404, $post(['device_id' => 6]), 'not a charger');
        self::assertSame(404, $post(['device_id' => 999]));
        self::assertSame(200, $post([]));
        self::assertSame(200, $this->call('DELETE', 'api/charge-jobs.php?id=13', [], $csrf)[0]);
        self::assertNull($this->job()['job']);
        $this->addUser('other@charge.test', 'Charge@2026x');
        $this->cookie = '';
        $csrf = $this->logIn('other@charge.test', 'Charge@2026x');
        self::assertSame(404, $this->call('POST', 'api/charge-jobs.php', ['device_id' => self::CHARGER, 'kwh' => 5, 'ready_by' => '21:00'], $csrf)[0], 'somebody else');
        self::assertSame([], $this->call('GET', 'api/charge-jobs.php')[2]['data']['chargers']);
    }
}
