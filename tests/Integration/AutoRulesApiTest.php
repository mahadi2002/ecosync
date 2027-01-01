<?php
declare(strict_types=1);

namespace Tests\Integration;

/** Audit J-2 over HTTP: only the owner lets the energy rules run in a place (PATCH api/plan.php), and it is off at first. */
final class AutoRulesApiTest extends HttpApiTestCase
{
    private const OWNER = 'owner@auto-rules.test';
    private const OTHER = 'other@auto-rules.test';
    private const PASSWORD = 'Rules@Api2026';
    private const SUPER = ['superadmin@ecosync.local', 'EcoSync@2026'];
    private const UIU = ['uiu@ecosync.local', 'EcoSync@2026'];

    protected function setUp(): void
    {
        $this->pdo()->exec('DELETE FROM login_attempts');
        $this->pdo()->exec('DELETE FROM sites WHERE id > 1');
        $this->addUser(self::OWNER, self::PASSWORD);
        $this->addUser(self::OTHER, self::PASSWORD);
        $this->startServer();
    }

    private function stored(int $site): int
    {
        return (int) $this->pdo()->query("SELECT auto_rules FROM sites WHERE id = $site")->fetchColumn();
    }

    public function testOnlyTheOwnerSwitchesTheRulesOn(): void
    {
        $csrf = $this->logIn(self::OWNER, self::PASSWORD);
        $id = (int) $this->call('POST', 'api/sites.php', ['name' => 'Lake home', 'type' => 'HOME'], $csrf)[2]['data']['id'];
        self::assertFalse($this->call('GET', 'api/plan.php')[2]['data']['places'][0]['auto_rules'], 'off until the owner asks for it');

        self::assertSame(403, $this->call('PATCH', 'api/plan.php', ['site_id' => $id, 'auto_rules' => true])[0], 'CSRF');
        foreach (['yes', 1, null] as $bad) {
            self::assertSame(400, $this->call('PATCH', 'api/plan.php', ['site_id' => $id, 'auto_rules' => $bad], $csrf)[0]);
        }
        self::assertSame(0, $this->stored($id));
        [$status, , $body] = $this->call('PATCH', 'api/plan.php', ['site_id' => $id, 'auto_rules' => true], $csrf);
        self::assertSame([200, true, 1], [$status, $body['data']['auto_rules'], $this->stored($id)]);
        $mine = $this->call('GET', 'api/place-rules.php')[2]['data'];
        $rules = $mine['places'][0]['rules'];
        self::assertCount(count($mine['suggestions']), $rules, 'a place without rules gets the suggested ones, or nothing would run');
        self::assertSame([12, [true]], [count($rules), array_values(array_unique(array_column($rules, 'enabled')))]);

        $this->cookie = '';
        $csrf = $this->logIn(self::OTHER, self::PASSWORD);
        self::assertSame(404, $this->call('PATCH', 'api/plan.php', ['site_id' => $id, 'auto_rules' => false], $csrf)[0], 'another owner');
        $this->cookie = '';
        $csrf = $this->logIn(...self::SUPER);
        self::assertSame(403, $this->call('PATCH', 'api/plan.php', ['site_id' => $id, 'auto_rules' => false], $csrf)[0], 'an account manager');
        $this->cookie = '';
        self::assertSame(401, $this->call('PATCH', 'api/plan.php', ['site_id' => $id, 'auto_rules' => false])[0], 'signed out');
        self::assertSame(1, $this->stored($id));

        $csrf = $this->logIn(...self::UIU);
        self::assertTrue($this->call('GET', 'api/plan.php')[2]['data']['places'][0]['auto_rules'], 'the UIU building always has them');
        self::assertSame(409, $this->call('PATCH', 'api/plan.php', ['site_id' => 1, 'auto_rules' => false], $csrf)[0]);

        $this->cookie = '';
        $csrf = $this->logIn(self::OWNER, self::PASSWORD);
        self::assertSame(200, $this->call('PATCH', 'api/plan.php', ['site_id' => $id, 'auto_rules' => false], $csrf)[0]);
        self::assertSame(0, $this->stored($id));
    }
}
