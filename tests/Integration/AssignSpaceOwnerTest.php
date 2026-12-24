<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Exceptions\ConflictException;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Services\SpaceOwnerService;

/** bin/assign-space-owner.php (CR-002): an ACTIVE User becomes the owner of a Space; safe to run twice. */
final class AssignSpaceOwnerTest extends DatabaseTestCase
{
    private function addUser(string $email, string $role = 'USER', string $status = 'ACTIVE'): int
    {
        $pdo = $this->pdo();
        $pdo->prepare('DELETE FROM users WHERE email = ?')->execute([$email]);
        $pdo->prepare("INSERT INTO users (full_name, email, password_hash, role, status) VALUES ('Owner', ?, 'x', ?, ?)")
            ->execute([$email, $role, $status]);
        return (int) $pdo->lastInsertId();
    }

    private function owner(int $siteId): ?int
    {
        $v = $this->pdo()->query("SELECT created_by FROM sites WHERE id = $siteId")->fetchColumn();
        return $v === null ? null : (int) $v;
    }

    private function service(): SpaceOwnerService
    {
        return new SpaceOwnerService($this->pdo());
    }

    public function testGivesAnUnownedSiteToAnActiveUserAndRunsTwice(): void
    {
        $this->pdo()->exec('UPDATE sites SET created_by = NULL WHERE id = 1');
        $id = $this->addUser('uiu-live@owner.test');

        $first = $this->service()->assign('  UIU-Live@Owner.test ', 1);
        self::assertStringContainsString('had no owner', $first);
        self::assertSame($id, $this->owner(1));

        $second = $this->service()->assign('uiu-live@owner.test', 1);
        self::assertStringContainsString('Nothing changed', $second);
        self::assertSame($id, $this->owner(1));
    }

    public function testKeepsAnotherOwnerUnlessReplaceIsGiven(): void
    {
        $first = $this->addUser('first@owner.test');
        $this->pdo()->exec("UPDATE sites SET created_by = $first WHERE id = 1");
        $second = $this->addUser('second@owner.test');
        try {
            $this->service()->assign('second@owner.test', 1);
            self::fail('a site with another owner must not change hands silently');
        } catch (ConflictException $e) {
            self::assertStringContainsString('--replace', $e->getMessage());
        }
        self::assertSame($first, $this->owner(1));

        self::assertStringContainsString('belonged to first@owner.test', $this->service()->assign('second@owner.test', 1, true));
        self::assertSame($second, $this->owner(1));
    }

    /** M1: the old owner knows the keys, so they stop with the ownership; other places' keys are left alone. */
    public function testReplacingTheOwnerRevokesThePlacesSensorKeys(): void
    {
        $pdo = $this->pdo();
        $pdo->exec('DELETE FROM sensor_keys');
        $first = $this->addUser('first@owner.test');
        $second = $this->addUser('second@owner.test');
        $zone = [];
        foreach (['Keys place', 'Other place'] as $name) {
            $pdo->exec("INSERT INTO sites (name, type, created_by) VALUES ('$name', 'HOME', $first)");
            $site = (int) $pdo->lastInsertId();
            $pdo->exec("INSERT INTO zones (site_id, name, floor, type, qr_token) VALUES ($site, 'Bedroom', '1', 'HOME_ROOM', MD5(RAND()))");
            $zone[$site] = (int) $pdo->lastInsertId();
        }
        [$place, $other] = array_keys($zone);
        $pdo->exec("INSERT INTO sites (name, type, created_by, parked_for) VALUES ('Keys place', 'HOME', $first, $place)");
        $aside = (int) $pdo->lastInsertId();
        $pdo->exec("INSERT INTO zones (site_id, name, floor, type, qr_token) VALUES ($aside, 'Attic', '1', 'HOME_ROOM', MD5(RAND()))");
        $zone[$aside] = (int) $pdo->lastInsertId();
        $pdo->exec("INSERT INTO devices (zone_id, name, category, rated_watt) VALUES ({$zone[$place]}, 'AC', 'HVAC', 1000)");
        $device = (int) $pdo->lastInsertId();
        foreach (["$device, NULL", "NULL, {$zone[$place]}", "NULL, {$zone[$aside]}", "NULL, {$zone[$other]}"] as $i => $target) {
            $pdo->exec("INSERT INTO sensor_keys (device_id, zone_id, key_hash) VALUES ($target, '" . hash('sha256', "owner$i") . "')");
        }

        $said = $this->service()->assign('second@owner.test', $place, true);
        self::assertStringContainsString('3 sensor keys were revoked', $said);
        self::assertStringContainsString('QR codes', $said);
        self::assertSame([$second, $second, $first], [$this->owner($place), $this->owner($aside), $this->owner($other)]);
        self::assertSame([$zone[$other]], array_map(intval(...), $pdo->query('SELECT zone_id FROM sensor_keys WHERE revoked_at IS NULL')->fetchAll(\PDO::FETCH_COLUMN)));
    }

    public function testRefusesAccountManagersAndAccountsThatAreNotActive(): void
    {
        $before = $this->owner(1);
        $this->addUser('admin@owner.test', 'ADMIN');
        $this->addUser('waiting@owner.test', 'USER', 'PENDING');
        foreach (['superadmin@ecosync.local', 'admin@owner.test', 'waiting@owner.test'] as $email) {
            try {
                $this->service()->assign($email, 1);
                self::fail("$email must not become an owner");
            } catch (ValidationException) {
                $this->addToAssertionCount(1);
            }
        }
        self::assertSame($before, $this->owner(1), 'nothing changed');
    }

    public function testUnknownAccountOrSiteIsNotFound(): void
    {
        $this->addUser('someone@owner.test');
        foreach ([['nobody@owner.test', 1], ['someone@owner.test', 999]] as [$email, $site]) {
            try {
                $this->service()->assign($email, $site);
                self::fail('expected not found');
            } catch (NotFoundException) {
                $this->addToAssertionCount(1);
            }
        }
    }
}
