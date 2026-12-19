<?php
declare(strict_types=1);

namespace Tests\Integration;

/** SCRUM-107: a list or an object where text belongs is a 400 with a message, never a 500. */
final class NonTextInputApiTest extends HttpApiTestCase
{
    protected function setUp(): void
    {
        $this->pdo()->exec('DELETE FROM login_attempts');
        $this->startServer();
    }

    public function testListsInTextFieldsAre400WithAMessage(): void
    {
        $csrf = $this->logIn('superadmin@ecosync.local', 'EcoSync@2026');
        $zone = ['name' => 'Room 998', 'floor' => 9, 'type' => 'LAB', 'description' => 'x'];
        $device = ['zone_id' => 1, 'name' => 'Fan-998', 'category' => 'HVAC', 'rated_watt' => 100, 'priority' => 'LOW'];
        $rule = ['name' => 'Rule 998', 'condition_key' => 'ZONE_EMPTY', 'action_key' => 'LIGHTS_OFF', 'priority' => 50, 'grace_minutes' => 10];
        $cases = [];
        foreach (['name', 'type', 'description'] as $field) {
            $cases[] = ['api/zones.php', [$field => ['x']] + $zone, $field];
            $cases[] = ['api/zones.php', [$field => ['a' => 'x']] + $zone, $field];
        }
        foreach (['name', 'category', 'priority'] as $field) {
            $cases[] = ['api/devices.php', [$field => ['x']] + $device, $field];
        }
        foreach (['name', 'condition_key', 'action_key'] as $field) {
            $cases[] = ['api/rules.php', [$field => ['x']] + $rule, $field];
        }
        foreach ($cases as [$url, $body, $field]) {
            [$status, , $answer] = $this->call('POST', $url, $body, $csrf);
            self::assertSame(400, $status, "$url $field");
            self::assertSame("$field must be text", $answer['error'] ?? null, "$url $field");
        }
        self::assertSame(0, (int) $this->pdo()->query("SELECT COUNT(*) FROM zones WHERE name LIKE '%998%'")->fetchColumn());
    }

    public function testAListAsTheZoneFilterIs400(): void
    {
        $this->logIn('superadmin@ecosync.local', 'EcoSync@2026');
        [$status, , $answer] = $this->call('GET', 'api/devices.php?zone_id[]=1');
        self::assertSame(400, $status);
        self::assertSame('zone_id must be text', $answer['error'] ?? null);
        [$status] = $this->call('GET', 'api/devices.php?zone_id=1');
        self::assertSame(200, $status, 'a plain id still works');
    }
}
