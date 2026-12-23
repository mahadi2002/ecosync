<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Exceptions\ValidationException;
use App\Models\User;
use App\Repositories\AlertRepository;
use App\Services\AlertService;
use App\Services\SpaceScope;

/** D-08: alerts grouped by kind and room, and a whole group marked as read. */
final class AlertGroupsTest extends DatabaseTestCase
{
    protected function setUp(): void
    {
        $this->pdo()->exec('DELETE FROM alerts');
    }

    protected function tearDown(): void
    {
        $this->pdo()->exec('DELETE FROM alerts');
    }

    private function service(?User $user = null): AlertService
    {
        $scope = $user === null ? null : SpaceScope::of($user, $this->pdo());
        return new AlertService(new AlertRepository($this->pdo(), $scope));
    }

    private function add(string $device, string $type, string $severity = 'WARNING', ?string $status = null): int
    {
        $this->pdo()->prepare(
            "INSERT INTO alerts (device_id, type, severity, message, sim_time, action_status)
             SELECT id, ?, ?, CONCAT(name, ' ', ?), '2026-12-21 10:00:00', ? FROM devices WHERE name = ?"
        )->execute([$type, $severity, $type, $status, $device]);
        return (int) $this->pdo()->lastInsertId();
    }

    public function testAlertsAreGroupedByKindAndRoomNewestFirst(): void
    {
        $this->add('AC-301', 'ANOMALY');
        $this->add('Lights-301', 'ANOMALY');
        $this->add('AC-Lab4', 'ANOMALY');
        $newest = $this->add('AC-301', 'OVER_RATED', 'CRITICAL');
        $this->add('AC-301', 'AFTER_HOURS', 'INFO', 'PENDING'); // a question: it has its own list
        $this->pdo()->exec("INSERT INTO alerts (type, severity, message) VALUES ('API_DOWN', 'WARNING', 'No fresh weather data')");

        $out = $this->service()->groups(false, null, 20, 0);

        self::assertSame(['API_DOWN', 'OVER_RATED', 'ANOMALY', 'ANOMALY'], array_column($out['groups'], 'type'));
        self::assertSame([null, 'Room 301', 'Lab 4', 'Room 301'], array_column($out['groups'], 'room'));
        self::assertSame([0, 1, 1, 2], array_column($out['groups'], 'devices'));
        self::assertSame(['WARNING', 'CRITICAL', 'WARNING', 'WARNING'], array_column($out['groups'], 'severity'));
        self::assertSame([$newest, 'AC-301 OVER_RATED'], [$out['groups'][1]['latest_id'], $out['groups'][1]['message']]);
        self::assertSame([4, 4, 5], [$out['total'], $out['unread_groups'], $out['unread_alerts']]);

        $page = $this->service()->groups(false, 'ANOMALY', 1, 1);
        self::assertSame([1, 2, 4], [count($page['groups']), $page['total'], $page['unread_groups']], 'a page of one kind; the unread number stays');
        self::assertSame('Room 301', $page['groups'][0]['room']);

        $items = $this->service()->list(50, false, null, ['type' => 'ANOMALY', 'zone_id' => $page['groups'][0]['zone_id'], 'before' => null]);
        self::assertSame(['Lights-301', 'AC-301'], array_column($items, 'device_name'));
        $older = $this->service()->list(50, false, null, ['type' => 'ANOMALY', 'zone_id' => $page['groups'][0]['zone_id'], 'before' => $items[0]['id']]);
        self::assertSame(['AC-301'], array_column($older, 'device_name'));
    }

    public function testMarkingAGroupReadLeavesLaterAlertsAndOtherGroups(): void
    {
        $this->add('AC-301', 'ANOMALY');
        $seen = $this->add('Lights-301', 'ANOMALY');
        $this->add('Projector-301', 'ANOMALY'); // came after the page was drawn
        $this->add('AC-Lab4', 'ANOMALY');
        $room = (int) $this->pdo()->query("SELECT zone_id FROM devices WHERE name = 'AC-301'")->fetchColumn();

        self::assertSame(2, $this->service()->markGroupRead('ANOMALY', $room, $seen));

        $out = $this->service()->groups(true, null, 20, 0);
        self::assertSame([['Lab 4', 1], ['Room 301', 1]], array_map(static fn (array $g): array => [$g['room'], $g['unread']], $out['groups']));
        self::assertSame([1, 1], array_column($this->service()->groups(false, null, 20, 0)['groups'], 'unread'));
        self::assertSame([1, 3], array_column($this->service()->groups(false, null, 20, 0)['groups'], 'alerts'), 'read ones stay in All');
        $this->expectException(ValidationException::class);
        $this->service()->markGroupRead('NOT_A_KIND', $room, $seen);
    }

    public function testAnotherUserSeesAndMarksNoGroup(): void
    {
        $id = $this->add('AC-301', 'ANOMALY');
        $room = (int) $this->pdo()->query("SELECT zone_id FROM devices WHERE name = 'AC-301'")->fetchColumn();
        $stranger = new User(999, 'Stranger', 'stranger@groups.test', 'x', User::USER, User::ACTIVE, '2026-12-17 00:00:00');

        self::assertSame(0, $this->service($stranger)->groups(false, null, 20, 0)['total']);
        self::assertSame([], $this->service($stranger)->list(50, false, $stranger, ['type' => 'ANOMALY', 'zone_id' => $room, 'before' => null]));
        self::assertSame(0, $this->service($stranger)->markGroupRead('ANOMALY', $room, $id, $stranger));
        self::assertSame(1, $this->service()->groups(true, null, 20, 0)['total']);
    }

    public function testTwoThousandAlertsAreGroupedQuickly(): void
    {
        $this->pdo()->exec(
            "INSERT INTO alerts (device_id, type, severity, message, sim_time, is_read)
             SELECT d.id, ELT(1 + n.seq % 3, 'ANOMALY', 'EMPTY_ZONE', 'LONG_RUNTIME'), 'WARNING', d.name, '2026-12-21 10:00:00', n.seq % 2
             FROM devices d JOIN seq_1_to_200 n ORDER BY n.seq, d.id LIMIT 2000"
        );
        $start = hrtime(true);
        $out = $this->service()->groups(false, null, 20, 0);
        $ms = (hrtime(true) - $start) / 1e6;

        self::assertSame(2000, (int) $this->pdo()->query('SELECT COUNT(*) FROM alerts')->fetchColumn());
        self::assertLessThanOrEqual(20, count($out['groups']));
        self::assertLessThan(500, $ms, 'the list must not wait for 2,000 alerts');
    }
}
