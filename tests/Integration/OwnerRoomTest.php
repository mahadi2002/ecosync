<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Exceptions\ForbiddenException;
use App\Exceptions\NotFoundException;
use App\Models\User;
use App\Repositories\UserRepository;
use App\Repositories\ZoneRepository;
use App\Services\ZoneService;

/** An owner adds a room by its floor number: it goes to their own place, never to the UIU campus. */
final class OwnerRoomTest extends DatabaseTestCase
{
    private int $userId;
    private int $siteId;

    protected function setUp(): void
    {
        $pdo = $this->pdo();
        $this->tearDown();
        $pdo->exec("INSERT INTO users (full_name, email, password_hash, role, status) VALUES ('Room Owner', 'room.owner@example.test', 'x', 'USER', 'ACTIVE')");
        $this->userId = (int) $pdo->lastInsertId();
    }

    protected function tearDown(): void
    {
        $pdo = $this->pdo();
        foreach (['zones', 'units', 'floors'] as $table) {
            $pdo->exec("DELETE t FROM $table t JOIN sites s ON s.id = t.site_id JOIN users u ON u.id = s.created_by WHERE u.email = 'room.owner@example.test'");
        }
        $pdo->exec("DELETE s FROM sites s JOIN users u ON u.id = s.created_by WHERE u.email = 'room.owner@example.test'");
        $pdo->exec("DELETE FROM users WHERE email = 'room.owner@example.test'");
    }

    private function makePlace(): void
    {
        $pdo = $this->pdo();
        $pdo->exec("INSERT INTO sites (name, type, created_by) VALUES ('Thor', 'HOME', {$this->userId})");
        $this->siteId = (int) $pdo->lastInsertId();
    }

    private function owner(): User
    {
        $user = (new UserRepository($this->pdo()))->findById($this->userId);
        self::assertNotNull($user);
        return $user;
    }

    private function service(): ZoneService
    {
        return new ZoneService(new ZoneRepository($this->pdo()));
    }

    public function testANewRoomGoesToTheOwnersPlaceAndMakesItsFloor(): void
    {
        $this->makePlace();
        $room = $this->service()->create(['name' => 'Iron', 'type' => 'LAB', 'floor' => '8'], $this->owner());
        self::assertSame($this->siteId, (int) $room['site_id']);
        self::assertSame('Floor 8', $room['floor_name']);

        $second = $this->service()->create(['name' => 'Steel', 'type' => 'LAB', 'floor' => '8'], $this->owner());
        self::assertSame($room['unit_id'], $second['unit_id'], 'the same floor is used again');

        $moved = $this->service()->update((int) $second['id'], ['name' => 'Steel', 'type' => 'LAB', 'floor' => '0'], $this->owner());
        self::assertSame('Ground floor', $moved['floor_name']);
        self::assertSame($this->siteId, (int) $moved['site_id']);
    }

    public function testSomebodyWithoutAPlaceIsToldToSetOneUp(): void
    {
        $this->expectException(ForbiddenException::class);
        $this->expectExceptionMessage('Set up your own place first');
        $this->service()->create(['name' => 'Iron', 'type' => 'LAB', 'floor' => '8'], $this->owner());
    }

    public function testTheUiuCampusCannotBeAskedFor(): void
    {
        $this->makePlace();
        $this->expectException(NotFoundException::class);
        $this->service()->create(['name' => 'Iron', 'type' => 'LAB', 'floor' => '4', 'site_id' => 1], $this->owner());
    }
}
