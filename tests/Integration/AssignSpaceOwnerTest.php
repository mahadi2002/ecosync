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
