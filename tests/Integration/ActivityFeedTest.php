<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Exceptions\ValidationException;
use App\Repositories\ActivityRepository;
use App\Services\ActivityService;
use PHPUnit\Framework\Attributes\DataProvider;

/** SCRUM-64 (FR-15): activity feed against the real schema. */
final class ActivityFeedTest extends DatabaseTestCase
{
    protected function setUp(): void
    {
        $p = $this->pdo();
        $p->exec('DELETE FROM device_state_log');
        $p->exec("DELETE FROM rules WHERE name = 'Empty room off'");
        $p->exec("DELETE FROM users WHERE email = 'op@secret.example'");
        $p->exec("INSERT INTO users (full_name, email, password_hash, role, status)
                  VALUES ('Op Erator', 'op@secret.example', 'HASHVALUE', 'USER', 'ACTIVE')");
        $uid = (int) $p->lastInsertId();
        $p->exec("INSERT INTO rules (name, condition_key, action_key, priority) VALUES ('Empty room off', 'EMPTY', 'OFF', 5)");
        $rid = (int) $p->lastInsertId();
        $dev = (int) $p->query('SELECT id FROM devices ORDER BY id LIMIT 1')->fetchColumn();
        // Three rows in the SAME second, then one later.
        $ins = $p->prepare('INSERT INTO device_state_log (device_id, from_state, to_state, source, user_id, rule_id, sim_time, created_at)
                            VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
        $ins->execute([$dev, 'ON', 'OFF', 'MANUAL', $uid, null, '2026-12-01 08:00:00', '2026-12-17 10:00:00']);
        $ins->execute([$dev, 'OFF', 'ON', 'RULE', null, $rid, '2026-12-01 08:01:00', '2026-12-17 10:00:00']);
        $ins->execute([$dev, 'ON', 'THROTTLED', 'SCENARIO', null, null, null, '2026-12-17 10:00:00']);
        $ins->execute([$dev, 'THROTTLED', 'OFF', 'MANUAL', $uid, null, null, '2026-12-17 10:00:05']);
    }

    private function svc(): ActivityService
    {
        return new ActivityService(new ActivityRepository($this->pdo()));
    }

    public function testNewestFirstAndShape(): void
    {
        $r = $this->svc()->feed(null, null);
        $ids = array_column($r['items'], 'id');
        $sorted = $ids;
        rsort($sorted);
        $this->assertSame($sorted, $ids);
        $this->assertCount(4, $ids);
        $this->assertSame((string) $ids[0], $r['next_since']);
        foreach (['kind', 'at', 'sim_time', 'text'] as $k) {
            $this->assertArrayHasKey($k, $r['items'][0]);
        }
        $this->assertSame('rule', $r['items'][2]['kind']);
        $this->assertStringContainsString('Empty room off', $r['items'][2]['text']);
        $this->assertStringContainsString('Op Erator', $r['items'][3]['text']);
    }

    public function testARuleRowSaysWhyAndAnOldOneStillShows(): void
    {
        $p = $this->pdo();
        $rule = (int) $p->query("SELECT id FROM rules WHERE name = 'Empty room off'")->fetchColumn();
        [$dev, $name] = $p->query('SELECT id, name FROM devices ORDER BY id LIMIT 1')->fetch(\PDO::FETCH_NUM);
        $add = $p->prepare("INSERT INTO device_state_log (device_id, from_state, to_state, source, rule_id, reason) VALUES (?, ?, ?, 'RULE', ?, ?)");
        $add->execute([$dev, 'ON', 'OFF', $rule, 'Room 301 was empty for 30 minutes']);
        $add->execute([$dev, 'ON', 'ON', $rule, 'was set to 26 °C because grid carbon was high at 680 g/kWh']);
        $texts = array_column($this->svc()->feed(null, null)['items'], 'text');
        $this->assertSame("$name was set to 26 °C because grid carbon was high at 680 g/kWh (rule: Empty room off)", $texts[0]);
        $this->assertSame("$name went off: Room 301 was empty for 30 minutes (rule: Empty room off)", $texts[1]);
        $this->assertContains("Rule \"Empty room off\" changed $name: OFF to ON", $texts, 'a row from before reasons were kept');
    }

    public function testSinceReturnsOnlyNewerAndNeverRepeatsSameSecondRows(): void
    {
        $all = $this->svc()->feed(null, null)['items']; // ids desc
        $oldest = $all[3]['id'];
        $seen = [];
        $since = (string) $oldest;
        // Page through one row at a time using the cursor; same-second rows must not repeat or vanish.
        $r = $this->svc()->feed($since, '200');
        $this->assertSame([$all[0]['id'], $all[1]['id'], $all[2]['id']], array_column($r['items'], 'id'));
        $again = $this->svc()->feed($r['next_since'], null);
        $this->assertSame([], $again['items']);
        $this->assertSame($r['next_since'], $again['next_since']);
        $this->assertNotContains($oldest, array_column($r['items'], 'id'));
        unset($seen);
    }

    public function testLimitClamp(): void
    {
        $this->assertCount(2, $this->svc()->feed(null, '2')['items']);
        $this->assertCount(4, $this->svc()->feed(null, '9999')['items']);
        $this->assertSame(200, ActivityService::MAX_LIMIT);
    }

    /** @return array<string, array{mixed, mixed}> */
    public static function badInput(): array
    {
        return [
            'since text' => ['abc', null], 'since negative' => ['-1', null], 'since datetime' => ['2026-12-17 10:00:00', null],
            'since array' => [['1'], null], 'since float' => ['1.5', null],
            'limit zero' => [null, '0'], 'limit negative' => [null, '-3'], 'limit text' => [null, 'x'], 'limit array' => [null, ['5']],
        ];
    }

    #[DataProvider('badInput')]
    public function testBadInputIsValidationError(mixed $since, mixed $limit): void
    {
        $this->expectException(ValidationException::class);
        $this->svc()->feed($since, $limit);
    }

    public function testNoEmailOrPasswordHashInOutput(): void
    {
        $json = json_encode($this->svc()->feed(null, null), JSON_THROW_ON_ERROR);
        $this->assertStringNotContainsString('op@secret.example', $json);
        $this->assertStringNotContainsString('HASHVALUE', $json);
        $this->assertStringNotContainsString('password', $json);
        $this->assertStringNotContainsString('email', $json);
    }

    /** Only UIU's day can be reset, so only its old switches may say "Before Reset"; other places show the real time. */
    public function testSaysWhetherTheDeviceIsInTheSimulatedBuilding(): void
    {
        $pdo = $this->pdo();
        $pdo->exec("INSERT INTO sites (name, type) VALUES ('Feed home', 'HOME')");
        $site = (int) $pdo->lastInsertId();
        $pdo->exec("INSERT INTO zones (site_id, name, floor, type, qr_token) VALUES ($site, 'Feed room', '1', 'HOME_ROOM', MD5(RAND()))");
        $pdo->exec("INSERT INTO devices (zone_id, name, category, rated_watt) VALUES ({$pdo->lastInsertId()}, 'Feed lamp', 'LIGHTING', 10)");
        $lamp = (int) $pdo->lastInsertId();
        $uiu = (int) $pdo->query('SELECT MIN(id) FROM devices')->fetchColumn();
        foreach ([$uiu, $lamp] as $id) {
            $pdo->exec("INSERT INTO device_state_log (device_id, from_state, to_state, source) VALUES ($id, 'ON', 'OFF', 'MANUAL')");
        }
        self::assertSame([false, true], array_column($this->svc()->feed(null, '2')['items'], 'simulated'));
        $pdo->exec("DELETE FROM devices WHERE id = $lamp");
        $pdo->exec("DELETE FROM zones WHERE site_id = $site");
        $pdo->exec("DELETE FROM sites WHERE id = $site");
    }
}
