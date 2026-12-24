<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Exceptions\ConflictException;
use App\Exceptions\ForbiddenException;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Models\User;
use App\Repositories\SiteRepository;
use App\Repositories\ZoneRepository;
use App\Services\SiteService;
use App\Services\ZoneService;

/**
 * SCRUM-110: sites, floors and units, who may manage them (the creator, the Super Admin, nobody
 * else), and zone names that are unique per site instead of system-wide.
 */
final class SiteServiceTest extends DatabaseTestCase
{
    private const SEED_ZONE_COUNT = 5;

    private User $owner;
    private User $other;
    private User $superAdmin;
    /** CR-002: the seeded UIU account, owner of the UIU campus site. */
    private User $uiu;

    protected function setUp(): void
    {
        $pdo = $this->pdo();
        $pdo->exec('DELETE FROM devices WHERE zone_id > ' . self::SEED_ZONE_COUNT);
        $pdo->exec('DELETE FROM zones WHERE id > ' . self::SEED_ZONE_COUNT);
        $pdo->exec('DELETE FROM units WHERE site_id > 1');
        $pdo->exec('DELETE FROM floors WHERE site_id > 1');
        $pdo->exec('DELETE FROM sites WHERE id > 1');
        $this->owner = $this->user('owner@sites.test');
        $this->other = $this->user('other@sites.test');
        $this->superAdmin = new User(1, 'EcoSync Super Admin', 'superadmin@ecosync.local', 'x', User::SUPER_ADMIN, User::ACTIVE, '2026-12-17 00:00:00');
        $this->uiu = new User(2, 'UIU Building', 'uiu@ecosync.local', 'x', User::USER, User::ACTIVE, '2026-12-17 00:00:00');
    }

    private function user(string $email): User
    {
        $pdo = $this->pdo();
        $pdo->prepare('DELETE FROM users WHERE email = ?')->execute([$email]);
        $pdo->prepare("INSERT INTO users (full_name, email, password_hash, role, status) VALUES ('Site User', ?, 'x', 'USER', 'ACTIVE')")
            ->execute([$email]);
        return new User((int) $pdo->lastInsertId(), 'Site User', $email, 'x', User::USER, User::ACTIVE, '2026-12-17 00:00:00');
    }

    private function sites(): SiteService
    {
        return new SiteService(new SiteRepository($this->pdo()));
    }

    private function zones(): ZoneService
    {
        return new ZoneService(new ZoneRepository($this->pdo()));
    }

    /** @return array{site: int, floor: int, unit: int} a site of $by with one floor and one unit */
    private function building(User $by, string $name = 'Green Tower'): array
    {
        $site = $this->sites()->createSite(['name' => $name, 'type' => 'OFFICE_BUILDING'], $by);
        $floor = $this->sites()->createFloor(['site_id' => $site['id'], 'label' => 'Ground floor', 'sort_order' => 0], $by);
        $unit = $this->sites()->createUnit(['floor_id' => $floor['id'], 'name' => 'Suite A', 'type' => 'OFFICE'], $by);
        return ['site' => $site['id'], 'floor' => $floor['id'], 'unit' => $unit['id']];
    }

    /** @param callable(): mixed $call */
    private static function assertForbidden(callable $call, string $what): void
    {
        try {
            $call();
            self::fail("$what: expected 403");
        } catch (ForbiddenException) {
            self::assertTrue(true);
        }
    }

    /** @param callable(): mixed $call */
    private static function assertNotThere(callable $call, string $what): void
    {
        try {
            $call();
            self::fail("$what: expected the answer of an id that does not exist");
        } catch (NotFoundException | ValidationException) {
            self::assertTrue(true);
        }
    }

    public function testAnyActiveUserCreatesASiteAndOwnsIt(): void
    {
        $site = $this->sites()->createSite(['name' => '  Flat 4B ', 'type' => 'flat'], $this->owner);

        self::assertSame('Flat 4B', $site['name']);
        self::assertSame('FLAT', $site['type']);
        self::assertSame($this->owner->id, $site['created_by']);
    }

    public function testCreateSiteRejectsBadInput(): void
    {
        foreach ([['name' => '', 'type' => 'HOME'], ['name' => 'X', 'type' => 'CASTLE'], ['name' => str_repeat('n', 101), 'type' => 'HOME']] as $input) {
            try {
                $this->sites()->createSite($input, $this->owner);
                self::fail('expected 400 for ' . json_encode($input));
            } catch (ValidationException) {
                self::assertTrue(true);
            }
        }
    }

    public function testOnlyTheOwnerManagesASiteNotEvenTheSuperAdmin(): void
    {
        $b = $this->building($this->owner);
        $svc = $this->sites();

        self::assertNotThere(fn () => $svc->updateSite($b['site'], ['name' => 'Taken over'], $this->other), 'rename');
        self::assertNotThere(fn () => $svc->createFloor(['site_id' => $b['site'], 'label' => 'Roof'], $this->other), 'add floor');
        self::assertNotThere(fn () => $svc->updateFloor($b['floor'], ['label' => 'X'], $this->other), 'edit floor');
        self::assertNotThere(fn () => $svc->createUnit(['floor_id' => $b['floor'], 'name' => 'Shop 1'], $this->other), 'add unit');
        self::assertNotThere(fn () => $svc->updateUnit($b['unit'], ['name' => 'X'], $this->other), 'edit unit');
        self::assertNotThere(fn () => $svc->deleteUnit($b['unit'], $this->other), 'delete unit');
        self::assertNotThere(fn () => $svc->deleteSite($b['site'], $this->other), 'delete site');

        self::assertSame('Green Tower Annex', $svc->updateSite($b['site'], ['name' => 'Green Tower Annex'], $this->owner)['name']);
        self::assertSame('Lobby', $svc->updateUnit($b['unit'], ['name' => 'Lobby', 'type' => 'COMMON_AREA'], $this->owner)['name']);
        self::assertSame('Level 1', $svc->updateFloor($b['floor'], ['label' => 'Level 1'], $this->owner)['label']);
        self::assertNotThere(fn () => $svc->updateSite($b['site'], ['name' => 'Green Society'], $this->superAdmin), 'the Super Admin manages accounts, not Spaces');
        self::assertForbidden(fn () => $svc->createSite(['name' => 'Admin flat', 'type' => 'FLAT'], $this->superAdmin), 'nor makes one');
    }

    public function testTheSeededUiuSiteIsManagedByTheUiuAccountOnly(): void
    {
        $floor = (int) $this->pdo()->query("SELECT id FROM floors WHERE site_id = 1 AND label = 'Floor 3'")->fetchColumn();

        self::assertNotThere(fn () => $this->sites()->createUnit(['floor_id' => $floor, 'name' => 'Corridor'], $this->owner), 'another User on UIU');
        self::assertNotThere(fn () => $this->sites()->createUnit(['floor_id' => $floor, 'name' => 'Corridor'], $this->superAdmin), 'the Super Admin on UIU');
        $unit = $this->sites()->createUnit(['floor_id' => $floor, 'name' => 'Corridor'], $this->uiu);
        self::assertSame(1, $unit['site_id'], 'the unit takes the site of its floor');
        $this->sites()->deleteUnit($unit['id'], $this->uiu);
    }

    public function testDeleteOnlyWhenEmpty(): void
    {
        $b = $this->building($this->owner);
        $svc = $this->sites();
        $this->zones()->create(['name' => 'Room 1', 'type' => 'OFFICE', 'unit_id' => $b['unit']], $this->owner);

        foreach ([fn () => $svc->deleteUnit($b['unit'], $this->owner), fn () => $svc->deleteFloor($b['floor'], $this->owner),
                  fn () => $svc->deleteSite($b['site'], $this->owner)] as $i => $delete) {
            try {
                $delete();
                self::fail("delete $i: expected 409");
            } catch (ConflictException) {
                self::assertTrue(true);
            }
        }

        $this->pdo()->exec("DELETE FROM zones WHERE unit_id = {$b['unit']}");
        $svc->deleteUnit($b['unit'], $this->owner);
        $svc->deleteFloor($b['floor'], $this->owner);
        $svc->deleteSite($b['site'], $this->owner);
        self::assertSame(0, (int) $this->pdo()->query("SELECT COUNT(*) FROM sites WHERE id = {$b['site']}")->fetchColumn());
    }

    public function testTheDefaultSiteCannotBeDeleted(): void
    {
        $this->expectException(ConflictException::class);
        $this->sites()->deleteSite(1, $this->uiu);
    }

    public function testFloorLabelsAndUnitNamesAreUniqueWhereTheyLive(): void
    {
        $b = $this->building($this->owner);
        $other = $this->building($this->owner, 'Blue Tower');
        $svc = $this->sites();

        $svc->createFloor(['site_id' => $other['site'], 'label' => 'Level 2'], $this->owner);
        $svc->createUnit(['floor_id' => $other['floor'], 'name' => 'Suite B'], $this->owner);
        self::assertSame('Level 2', $svc->createFloor(['site_id' => $b['site'], 'label' => 'Level 2'], $this->owner)['label'], 'same label, other site');

        foreach ([fn () => $svc->createFloor(['site_id' => $b['site'], 'label' => 'Ground floor'], $this->owner),
                  fn () => $svc->createUnit(['floor_id' => $b['floor'], 'name' => 'Suite A'], $this->owner)] as $i => $duplicate) {
            try {
                $duplicate();
                self::fail("duplicate $i: expected 409");
            } catch (ConflictException) {
                self::assertTrue(true);
            }
        }
    }

    public function testANewFloorGoesOnTopUnlessASortOrderIsSent(): void
    {
        $b = $this->building($this->owner);

        self::assertSame(1, $this->sites()->createFloor(['site_id' => $b['site'], 'label' => 'Level 1'], $this->owner)['sort_order']);
        self::assertSame(-1, $this->sites()->createFloor(['site_id' => $b['site'], 'label' => 'Basement', 'sort_order' => '-1'], $this->owner)['sort_order']);
        $this->expectException(ValidationException::class);
        $this->sites()->createFloor(['site_id' => $b['site'], 'label' => 'Moon', 'sort_order' => 5000], $this->owner);
    }

    public function testTheTreeNestsFloorsAndUnitsAndSaysWhoMayManage(): void
    {
        $b = $this->building($this->owner);
        $tree = array_column($this->sites()->tree($this->owner), null, 'id');
        self::assertSame([$b['site']], array_keys($tree), 'CR-002: a User sees only their own Spaces');
        self::assertTrue($tree[$b['site']]['can_manage']);
        self::assertSame('Suite A', $tree[$b['site']]['floors'][0]['units'][0]['name']);
        self::assertSame([], $this->sites()->tree($this->other), "another User's Space is not there");
        self::assertSame([], $this->sites()->tree($this->superAdmin), 'nor for the Super Admin');

        $uiu = array_column($this->sites()->tree($this->uiu), null, 'id');
        self::assertSame('UIU campus', $uiu[1]['name']);
        self::assertTrue($uiu[1]['is_default']);
        self::assertTrue($uiu[1]['can_manage']);
        self::assertSame(['Floor 0', 'Floor 3', 'Floor 4'], array_column($uiu[1]['floors'], 'label'));
        self::assertSame(2, $uiu[1]['floors'][1]['units'][0]['zone_count'], 'Room 301 and Room 302');
    }

    public function testTwoSitesMayEachHaveARoomCalledRoom1ButOneSiteOnlyOnce(): void
    {
        $a = $this->building($this->owner, 'Site A');
        $b = $this->building($this->other, 'Site B');

        $first = $this->zones()->create(['name' => 'Room 1', 'type' => 'OFFICE', 'unit_id' => $a['unit']], $this->owner);
        $second = $this->zones()->create(['name' => 'Room 1', 'type' => 'OFFICE', 'unit_id' => (string) $b['unit']], $this->other);

        self::assertSame($a['site'], $first['site_id']);
        self::assertSame('Site B', $second['site_name']);
        self::assertSame('Ground floor', $second['floor_name']);
        self::assertSame('Suite A', $second['unit_name']);
        self::assertSame(0, $second['floor'], 'the floor number comes from the floor sort order');
        $this->expectException(ConflictException::class);
        $this->zones()->create(['name' => 'room 1', 'type' => 'LAB', 'unit_id' => $a['unit']], $this->owner);
    }

    public function testAUiuNameIsFreeInAnotherSiteButStillTakenInUiu(): void
    {
        $b = $this->building($this->owner);

        self::assertSame('Lab 4', $this->zones()->create(['name' => 'Lab 4', 'type' => 'LAB', 'unit_id' => $b['unit']], $this->owner)['name']);
        $this->expectException(ConflictException::class);
        $this->zones()->create(['name' => 'Lab 4', 'floor' => '4', 'type' => 'LAB'], $this->uiu);
    }

    public function testOnlyTheOwnerChangesRoomsOfASite(): void
    {
        $b = $this->building($this->owner);
        $zones = $this->zones();

        self::assertNotThere(fn () => $zones->create(['name' => 'Sneaky', 'type' => 'OFFICE', 'unit_id' => $b['unit']], $this->other), 'add room');
        $room = $zones->create(['name' => 'Room 1', 'type' => 'OFFICE', 'unit_id' => $b['unit']], $this->owner);
        self::assertNotThere(fn () => $zones->update($room['id'], ['name' => 'Mine', 'type' => 'OFFICE'], $this->other), 'edit room');
        self::assertNotThere(fn () => $zones->delete($room['id'], $this->other), 'delete room');
        self::assertNotThere(fn () => $zones->update(1, ['name' => 'Room 301', 'type' => 'CLASSROOM', 'unit_id' => $b['unit']], $this->other),
            'move a UIU room into a site the user does not manage');

        $renamed = $zones->update($room['id'], ['name' => 'Room 2', 'type' => 'LAB', 'description' => 'Moved'], $this->owner);
        self::assertSame('Room 2', $renamed['name']);
        self::assertSame($b['unit'], $renamed['unit_id'], 'without unit_id the room stays in its unit');
        self::assertNotThere(fn () => $zones->delete($room['id'], $this->superAdmin), 'the Super Admin deletes no room');
        $zones->delete($room['id'], $this->owner);
        self::assertNull((new ZoneRepository($this->pdo()))->findById($room['id']));
    }

    public function testUiuRoomsBelongToTheUiuAccount(): void
    {
        $zones = $this->zones();
        $floors = (int) $this->pdo()->query('SELECT COUNT(*) FROM floors WHERE site_id = 1')->fetchColumn();
        self::assertForbidden(fn () => $zones->create(['name' => 'Seminar 9', 'floor' => '9', 'type' => 'CLASSROOM'], $this->owner), 'another User adds no UIU room');
        self::assertSame($floors, (int) $this->pdo()->query('SELECT COUNT(*) FROM floors WHERE site_id = 1')->fetchColumn(), 'and no floor appears');
        $room = $zones->create(['name' => 'Seminar 9', 'floor' => '9', 'type' => 'CLASSROOM'], $this->uiu);

        self::assertSame('UIU campus', $room['site_name']);
        self::assertSame('Floor 9', $room['floor_name']);
        self::assertSame('Floor 9', $room['unit_name']);
        self::assertNotThere(fn () => $zones->update($room['id'], ['name' => 'Seminar 9', 'floor' => '3', 'type' => 'CLASSROOM'], $this->other), 'nor edits one');
        $moved = $zones->update($room['id'], ['name' => 'Seminar 9', 'floor' => '3', 'type' => 'CLASSROOM'], $this->uiu);
        self::assertSame('Floor 3', $moved['unit_name'], 'a new floor number moves the room to that floor');
        self::assertNotThere(fn () => $zones->delete($room['id'], $this->owner), 'another User deletes no UIU room');
        $zones->delete($room['id'], $this->uiu);
        $this->pdo()->exec("DELETE FROM units WHERE site_id = 1 AND name = 'Floor 9'");
        $this->pdo()->exec("DELETE FROM floors WHERE site_id = 1 AND label = 'Floor 9'");
    }

    public function testAZoneCannotPointAtAUnitOfAnotherSite(): void
    {
        $b = $this->building($this->owner);

        $this->expectException(\PDOException::class);
        $this->pdo()->exec("UPDATE zones SET unit_id = {$b['unit']} WHERE id = 1"); // zone 1 stays in site 1
    }

    public function testAnUnknownUnitIs400(): void
    {
        $this->expectException(ValidationException::class);
        $this->zones()->create(['name' => 'Nowhere', 'type' => 'LAB', 'unit_id' => 99999], $this->owner);
    }
}
