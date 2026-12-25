<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Repositories\RuleEngineRepository;
use App\Services\OccupancyService;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * SEC-02: anybody with a door code may say "I am using this room", but only who may switch the room can mark it empty.
 * Everybody else ends their own check-in, from the same browser, and that never overrules another person or a sensor.
 */
final class CheckInRolesApiTest extends HttpApiTestCase
{
    private const PASSWORD = 'CheckIn#Pass1';
    private int $zone = 0;
    private string $token = '';

    protected function extraEnv(): string
    {
        return "DEMO_EMAIL=in-demo@test.local\n";
    }

    protected function setUp(): void
    {
        $pdo = $this->pdo();
        $pdo->exec('DELETE FROM login_attempts');
        $pdo->exec("DELETE z FROM zones z JOIN sites s ON s.id = z.site_id WHERE s.name = 'Check-in home'");
        $pdo->exec("DELETE FROM sites WHERE name = 'Check-in home'");
        foreach (['owner', 'other', 'admin', 'demo'] as $who) {
            $this->addUser("in-$who@test.local", self::PASSWORD);
        }
        $pdo->exec("UPDATE users SET role = 'ADMIN' WHERE email = 'in-admin@test.local'");
        $pdo->exec("INSERT INTO sites (name, type, auto_rules, created_by) SELECT 'Check-in home', 'HOME', 1, id FROM users WHERE email = 'in-owner@test.local'");
        $this->token = bin2hex(random_bytes(16));
        $pdo->exec("INSERT INTO zones (site_id, name, floor, type, qr_token) VALUES ({$pdo->lastInsertId()}, 'Study', '1', 'HOME_ROOM', '{$this->token}')");
        $this->zone = (int) $pdo->lastInsertId();
        $pdo->exec("UPDATE sim_state SET sim_time = '2026-12-21 10:00:00'"); // both clocks: the home follows the second (CR-007);
        $this->startServer();
    }

    /** What a sensor or the scenario said at a time of the test's day. */
    private function log(string $source, bool $occupied, string $time): void
    {
        $this->pdo()->prepare('INSERT INTO occupancy_log (zone_id, occupied, source, sim_time) VALUES (?, ?, ?, ?)')
            ->execute([$this->zone, (int) $occupied, $source, "2026-12-21 $time"]);
    }

    /** @return array{int, ?bool, ?string, string} status, occupied, leave, error */
    private function say(bool $occupied): array
    {
        [$status, , $body] = $this->call('POST', 'api/occupancy.php', ['token' => $this->token, 'occupied' => $occupied], $this->csrf());
        return [$status, $body['data']['zone']['occupied'] ?? null, $body['data']['leave'] ?? null, (string) ($body['error'] ?? '')];
    }

    /** @return array{bool, ?string} occupied, leave */
    private function look(): array
    {
        $data = $this->call('GET', "api/occupancy.php?token={$this->token}")[2]['data'];
        return [$data['zone']['occupied'], $data['leave']];
    }

    private function emptyForTheRules(): bool
    {
        $rules = new RuleEngineRepository($this->pdo(), null, true);
        return isset($rules->emptySince('2026-12-21 10:00:00')[$this->zone]);
    }

    public function testAGuestCannotMarkARoomEmptyThatSomebodyElseUses(): void
    {
        $this->log('SCENARIO', true, '09:00:00');
        self::assertSame([true, null], $this->look());
        self::assertSame([403, null, null, OccupancyService::NOT_YOURS], $this->say(false));
        self::assertSame([true, null], $this->look());
        self::assertFalse($this->emptyForTheRules());
    }

    public function testAGuestEndsTheirOwnCheckInAndTheRoomIsEmpty(): void
    {
        self::assertSame([200, true, 'OWN', ''], $this->say(true));
        self::assertSame([true, 'OWN'], $this->look());
        self::assertSame([200, false, null, ''], $this->say(false));
        self::assertSame([false, null], $this->look());
        self::assertTrue($this->emptyForTheRules(), 'the normal empty timer runs');
        self::assertSame(403, $this->say(false)[0], 'once');
    }

    public function testTheRoomStaysInUseUntilTheLastGuestLeft(): void
    {
        $this->say(true);
        $first = $this->cookie;
        $this->cookie = '';
        self::assertSame([true, null], $this->look(), 'a second phone cannot end the first one\'s check-in');
        $this->say(true);
        $second = $this->cookie;
        $this->cookie = $first;
        self::assertSame([200, true, null, ''], $this->say(false));
        self::assertFalse($this->emptyForTheRules());
        $this->cookie = $second;
        self::assertSame([200, false, null, ''], $this->say(false));
        self::assertTrue($this->emptyForTheRules());
    }

    /** @return array<string, array{string}> */
    public static function sources(): array
    {
        return ['sensor' => ['SENSOR'], 'scenario' => ['SCENARIO']];
    }

    #[DataProvider('sources')]
    public function testAGuestWhoComesAndGoesDoesNotOverruleTheSensorOrTheScenario(string $source): void
    {
        $this->log($source, true, '09:00:00');
        $this->say(true);
        self::assertSame([200, true, null, ''], $this->say(false));
        self::assertFalse($this->emptyForTheRules());

        // It said "empty" after that: the guest's leaving ends it.
        $this->log($source, false, '09:30:00');
        $this->say(true);
        self::assertSame([200, false, null, ''], $this->say(false));
    }

    public function testACheckInNobodyEndedIsForgottenAfterTwelveHours(): void
    {
        $this->say(true);
        $this->pdo()->exec("UPDATE occupancy_log SET created_at = NOW() - INTERVAL 13 HOUR WHERE zone_id = {$this->zone}");
        $this->cookie = '';
        $this->say(true);
        self::assertSame([200, false, null, ''], $this->say(false));
    }

    public function testTheOwnerMarksItEmptyWhateverWasSaid(): void
    {
        $this->log('SCENARIO', true, '09:00:00');
        $this->say(true); // a guest
        $guest = $this->cookie;
        $this->cookie = '';
        $this->logIn('in-owner@test.local', self::PASSWORD);
        self::assertSame([true, 'ANY'], $this->look());
        self::assertSame([200, false, 'ANY', ''], $this->say(false));
        self::assertTrue($this->emptyForTheRules());
        $this->cookie = $guest;
        self::assertSame(200, $this->say(false)[0]);
    }

    /** @return array<string, array{string}> */
    public static function strangers(): array
    {
        return ['another User' => ['in-other@test.local'], 'an Admin' => ['in-admin@test.local']];
    }

    #[DataProvider('strangers')]
    public function testSignedInPeopleWhoDoNotOwnThePlaceAreGuestsHere(string $email): void
    {
        $this->log('SCENARIO', true, '09:00:00');
        $this->logIn($email, self::PASSWORD);
        self::assertSame([true, null], $this->look());
        self::assertSame(403, $this->say(false)[0]);
        self::assertSame([200, true, 'OWN', ''], $this->say(true));
        self::assertSame([200, true, null, ''], $this->say(false), 'their own check-in only');
    }

    public function testTheDemoAccountMarksOnlyTheUiuBuildingsRoomsEmpty(): void
    {
        self::assertSame(200, $this->call('POST', 'api/auth/demo.php', null, $this->csrf())[0]);
        self::assertSame([false, null], $this->look());
        self::assertSame(403, $this->say(false)[0]);
        $this->token = (string) $this->pdo()->query("SELECT qr_token FROM zones WHERE name = 'Room 302'")->fetchColumn();
        self::assertSame([200, true, 'ANY', ''], $this->say(true));
        self::assertSame([200, false, 'ANY', ''], $this->say(false));
    }

    public function testTheVisitorIsNeverInAnAnswer(): void
    {
        [, , $body] = $this->call('POST', 'api/occupancy.php', ['token' => $this->token, 'occupied' => true], $this->csrf());
        $stored = (string) $this->pdo()->query("SELECT visitor FROM occupancy_log WHERE zone_id = {$this->zone} AND source = 'QR'")->fetchColumn();
        self::assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $stored);
        self::assertStringNotContainsString($stored, (string) json_encode($body));
        self::assertSame(['zone', 'leave', 'caretaker', 'sim_time', 'switched_off'], array_keys($body['data']));
    }
}
