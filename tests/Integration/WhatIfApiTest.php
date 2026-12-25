<?php
declare(strict_types=1);

namespace Tests\Integration;

/** SCRUM-83: who may call the what-if, and what it refuses, over HTTP. */
final class WhatIfApiTest extends HttpApiTestCase
{
    private const URL = 'api/savings/whatif.php';

    protected function setUp(): void
    {
        $pdo = $this->pdo();
        $pdo->exec('DELETE FROM login_attempts');
        $pdo->exec("UPDATE sim_state SET sim_time = '2026-12-21 08:15:00', running = 0, last_tick_real = NULL");
        $this->addUser('whatif-op@test.local', 'WhatIf#Pass1');
        $this->startServer();
    }

    public function testLoggedOutIs401(): void
    {
        [$status] = $this->call('POST', self::URL, ['rule_ids' => [1], 'scenario' => 'uiu-weekday.csv']);
        self::assertSame(401, $status);
    }

    public function testOnlyTheBuildingOperatorComparesAndAnyUserListsTheScenarios(): void
    {
        $csrf = $this->logIn('whatif-op@test.local', 'WhatIf#Pass1');
        [$status] = $this->call('POST', self::URL, ['rule_ids' => [1], 'scenario' => 'uiu-weekday.csv'], $csrf);
        self::assertSame(403, $status, 'CR-002: the what-if replays the UIU day, so it is the building operator\'s');

        [$status, , $body] = $this->call('GET', 'api/scenarios.php');
        self::assertSame(200, $status);
        self::assertContains(['id' => $body['data'][0]['id'], 'name' => 'UIU weekday', 'file' => 'uiu-weekday.csv'], $body['data']);
        self::assertSame(405, $this->call('POST', 'api/scenarios.php', [], $csrf)[0]);

        $this->cookie = '';
        $csrf = $this->logIn('uiu@ecosync.local', 'EcoSync@2026');
        [$status, , $body] = $this->call('POST', self::URL, ['rule_ids' => [1], 'scenario' => 'uiu-weekday.csv'], $csrf);
        self::assertSame(200, $status, 'the UIU account compares (SCRUM-84)');
        self::assertSame('uiu-weekday.csv', $body['data']['scenario']['file']);
    }

    public function testTheScenarioListNeedsALogin(): void
    {
        self::assertSame(401, $this->call('GET', 'api/scenarios.php')[0]);
    }

    public function testWithoutTheCsrfTokenIs403(): void
    {
        $this->logIn('uiu@ecosync.local', 'EcoSync@2026');
        [$status] = $this->call('POST', self::URL, ['rule_ids' => [1], 'scenario' => 'uiu-weekday.csv']);
        self::assertSame(403, $status);
    }

    public function testBadInputIs400(): void
    {
        $csrf = $this->logIn('uiu@ecosync.local', 'EcoSync@2026');
        foreach ([
            ['rule_ids' => [1], 'scenario' => '../../etc/passwd'],
            ['rule_ids' => [1], 'scenario' => 'unknown.csv'],
            ['rule_ids' => [1]],
            ['rule_ids' => [1], 'scenario' => ['uiu-weekday.csv']],
            ['rule_ids' => [999], 'scenario' => 'uiu-weekday.csv'],
            ['rule_ids' => 'all', 'scenario' => 'uiu-weekday.csv'],
        ] as $body) {
            [$status] = $this->call('POST', self::URL, $body, $csrf);
            self::assertSame(400, $status, json_encode($body));
        }
        [$status] = $this->call('GET', self::URL);
        self::assertSame(405, $status);
    }

    public function testTheSuperAdminGetsTheAnswerInUnderFiveSeconds(): void
    {
        $csrf = $this->logIn('uiu@ecosync.local', 'EcoSync@2026');
        $start = microtime(true);
        [$status, , $body] = $this->call('POST', self::URL, ['rule_ids' => [1, 2], 'scenario' => 'uiu-weekday.csv'], $csrf);
        $seconds = microtime(true) - $start;

        self::assertSame(200, $status);
        self::assertSame(['baseline_kwh', 'automated_kwh', 'saved_kwh', 'kg', 'bdt', 'held_back', 'by_rule', 'price_note', 'scenario', 'coverage'], array_keys($body['data']));
        self::assertGreaterThan(30.0, $body['data']['saved_kwh'] + $body['data']['held_back']['kwh'], 'EV pause and AC setpoint');
        self::assertSame(0, (int) $this->pdo()->query('SELECT COUNT(*) FROM savings_runs')->fetchColumn(), 'nothing stored');
        self::assertLessThan(5.0, $seconds);
    }
}
