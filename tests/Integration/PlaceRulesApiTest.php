<?php
declare(strict_types=1);

namespace Tests\Integration;

/** Rules of a user's own place over HTTP: suggestions, own rules, who may do what. */
final class PlaceRulesApiTest extends HttpApiTestCase
{
    private const OWNER = ['owner@place-rules.test', 'Rules@Place2026'];
    private const OTHER = ['other@place-rules.test', 'Rules@Place2026'];
    private const SUPER = ['superadmin@ecosync.local', 'EcoSync@2026'];

    protected function tearDown(): void
    {
        $this->clean();
        parent::tearDown();
    }

    private function clean(): void
    {
        $this->pdo()->exec('DELETE d FROM devices d JOIN zones z ON z.id = d.zone_id WHERE z.site_id > 1');
        $this->pdo()->exec('DELETE FROM zones WHERE site_id > 1');
        $this->pdo()->exec('DELETE FROM sites WHERE id > 1');
    }

    protected function setUp(): void
    {
        $this->pdo()->exec('DELETE FROM login_attempts');
        $this->clean();
        $this->addUser(...self::OWNER);
        $this->addUser(...self::OTHER);
        $this->startServer();
    }

    private function as(string $email, string $password): string
    {
        $this->cookie = '';
        return $this->logIn($email, $password);
    }

    /** @return array{int, int, int} the place, its room, its fan */
    private function home(string $csrf): array
    {
        $site = (int) $this->call('POST', 'api/sites.php', ['name' => 'Lake home', 'type' => 'HOME'], $csrf)[2]['data']['id'];
        $this->pdo()->exec("INSERT INTO zones (name, floor, type, qr_token, site_id) VALUES ('Lake bedroom', '1', 'HOME_ROOM', MD5(RAND()), $site)");
        $room = (int) $this->pdo()->lastInsertId();
        $this->pdo()->exec("INSERT INTO devices (zone_id, name, category, rated_watt, state, safety_critical) VALUES ($room, 'Lake fan', 'FAN', 75, 'ON', 0), ($room, 'Lake fridge', 'REFRIGERATION', 150, 'ON', 1), ($room, 'Lake heater', 'HEATER', 900, 'OFF', 0)");
        return [$site, $room, (int) $this->pdo()->query("SELECT id FROM devices WHERE name = 'Lake fan'")->fetchColumn()];
    }

    public function testAUserAddsChangesAndRemovesRules(): void
    {
        $csrf = $this->as(...self::OWNER);
        [$site, $room, $fan] = $this->home($csrf);
        $all = $this->call('GET', 'api/place-rules.php')[2]['data'];
        self::assertSame([$site, false, []], [$all['places'][0]['id'], $all['places'][0]['rules_on'], $all['places'][0]['rules']]);
        self::assertCount(12, $all['suggestions']);

        self::assertSame(403, $this->call('POST', 'api/place-rules.php', ['site_id' => $site, 'suggested_id' => 1])[0], 'CSRF');
        $suggestion = $all['suggestions'][0];
        [$status, , $body] = $this->call('POST', 'api/place-rules.php', ['site_id' => $site, 'suggested_id' => $suggestion['id']], $csrf);
        self::assertSame([201, $suggestion['name'], true], [$status, $body['data']['name'], $body['data']['enabled']]);
        self::assertSame(409, $this->call('POST', 'api/place-rules.php', ['site_id' => $site, 'suggested_id' => $suggestion['id']], $csrf)[0], 'added already');
        self::assertTrue($this->call('GET', 'api/place-rules.php')[2]['data']['places'][0]['rules_on'], 'the first rule lets the rules run');

        $own = ['site_id' => $site, 'name' => 'Fan off when nobody is there', 'condition_key' => 'ZONE_EMPTY', 'grace_minutes' => 10, 'action_key' => 'TURN_OFF',
            'target_device_id' => $fan, 'from_time' => '22:00', 'to_time' => '06:00', 'priority' => 50];
        [$status, , $body] = $this->call('POST', 'api/place-rules.php', $own, $csrf);
        self::assertSame([201, $fan, '22:00', '06:00', 10], [$status, $body['data']['target_device_id'], $body['data']['from_time'], $body['data']['to_time'], $body['data']['grace_minutes']]);
        $id = $body['data']['id'];
        [$status, , $body] = $this->call('PATCH', "api/place-rules.php?id=$id", ['enabled' => false], $csrf);
        self::assertSame([200, false, $fan, 'Fan off when nobody is there'], [$status, $body['data']['enabled'], $body['data']['target_device_id'], $body['data']['name']]);
        [, , $body] = $this->call('PATCH', "api/place-rules.php?id=$id", ['target_device_id' => null, 'target_category' => 'FAN', 'zone_id' => $room], $csrf);
        self::assertSame([null, 'FAN', $room], [$body['data']['target_device_id'], $body['data']['target_category'], $body['data']['zone_id']]);

        $csrf = $this->as(...self::OTHER);
        self::assertSame(404, $this->call('PATCH', "api/place-rules.php?id=$id", ['enabled' => true], $csrf)[0], 'another user');
        self::assertSame(404, $this->call('DELETE', "api/place-rules.php?id=$id", [], $csrf)[0]);
        self::assertSame(404, $this->call('POST', 'api/place-rules.php', $own, $csrf)[0]);
        $csrf = $this->as(...self::SUPER);
        self::assertSame(403, $this->call('GET', 'api/place-rules.php')[0], 'an account manager never sees them');

        $csrf = $this->as(...self::OWNER);
        self::assertSame(200, $this->call('DELETE', "api/place-rules.php?id=$id", [], $csrf)[0]);
        self::assertCount(1, $this->call('GET', 'api/place-rules.php')[2]['data']['places'][0]['rules']);
        self::assertSame(12, (int) $this->pdo()->query('SELECT COUNT(*) FROM rules WHERE site_id IS NULL')->fetchColumn(), 'the UIU building keeps its rules');
    }

    public function testRulesThatCannotWorkOrAreUnsafeAreRefused(): void
    {
        $csrf = $this->as(...self::OWNER);
        [$site, $room, $fan] = $this->home($csrf);
        $rule = ['site_id' => $site, 'name' => 'Mine', 'condition_key' => 'ZONE_EMPTY', 'action_key' => 'TURN_OFF', 'target_category' => 'FAN', 'priority' => 50];
        $fridge = (int) $this->pdo()->query("SELECT id FROM devices WHERE name = 'Lake fridge'")->fetchColumn();
        foreach ([
            'no target' => ['target_category' => null],
            'unknown kind' => ['target_category' => 'ROCKET'],
            'fridge off' => ['target_category' => 'REFRIGERATION'],
            'safety-critical device off' => ['target_device_id' => $fridge],
            'heater on' => ['action_key' => 'TURN_ON', 'target_category' => 'HEATER'],
            'device of the UIU building' => ['target_device_id' => 1],
            'room of the UIU building' => ['zone_id' => 1],
            'one time only' => ['from_time' => '22:00'],
            'the same time twice' => ['from_time' => '22:00', 'to_time' => '22:00'],
            'no such time' => ['from_time' => '25:00', 'to_time' => '06:00'],
            'the clock without times' => ['condition_key' => 'ALWAYS'],
            'lights of a room, without a room condition' => ['condition_key' => 'CARBON_HIGH', 'action_key' => 'LIGHTS_OFF'],
            'no name' => ['name' => ' '],
        ] as $what => $wrong) {
            self::assertSame(400, $this->call('POST', 'api/place-rules.php', $wrong + $rule, $csrf)[0], $what);
        }
        self::assertSame(201, $this->call('POST', 'api/place-rules.php', $rule, $csrf)[0]);
        self::assertSame(409, $this->call('POST', 'api/place-rules.php', ['name' => 'MINE'] + $rule, $csrf)[0], 'the same name');
    }

    public function testTheAdminsKeepTheSuggestions(): void
    {
        $csrf = $this->as(...self::OWNER);
        self::assertSame(403, $this->call('GET', 'api/suggested-rules.php')[0]);
        [$site] = $this->home($csrf);

        $csrf = $this->as(...self::SUPER);
        $new = ['name' => 'Lights off sooner', 'condition_key' => 'ZONE_EMPTY', 'action_key' => 'LIGHTS_OFF', 'priority' => 3, 'grace_minutes' => 5];
        [$status, , $body] = $this->call('POST', 'api/suggested-rules.php', $new, $csrf);
        self::assertSame([201, true], [$status, $body['data']['offered']]);
        $id = $body['data']['id'];
        self::assertSame(409, $this->call('POST', 'api/suggested-rules.php', $new, $csrf)[0]);
        self::assertSame(400, $this->call('POST', 'api/suggested-rules.php', ['name' => 'Mine', 'action_key' => 'TURN_OFF'] + $new, $csrf)[0], 'a suggestion names no device');
        self::assertFalse($this->call('PATCH', "api/suggested-rules.php?id=$id", ['offered' => false], $csrf)[2]['data']['offered']);

        $csrf = $this->as(...self::OWNER);
        self::assertNotContains($id, array_column($this->call('GET', 'api/place-rules.php')[2]['data']['suggestions'], 'id'));
        self::assertSame(404, $this->call('POST', 'api/place-rules.php', ['site_id' => $site, 'suggested_id' => $id], $csrf)[0], 'not offered any more');
        self::assertSame(200, $this->call('PATCH', 'api/plan.php', ['site_id' => $site, 'auto_rules' => true], $csrf)[0]);
        self::assertCount(12, $this->call('GET', 'api/place-rules.php')[2]['data']['places'][0]['rules'], 'letting the rules run in an empty place adds every suggestion');

        $csrf = $this->as(...self::SUPER);
        self::assertSame(200, $this->call('DELETE', "api/suggested-rules.php?id=$id", [], $csrf)[0]);
        self::assertSame(404, $this->call('DELETE', "api/suggested-rules.php?id=$id", [], $csrf)[0]);
    }
}
