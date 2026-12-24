<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Env;
use App\Exceptions\NotFoundException;
use App\Repositories\UserRepository;
use App\Services\DemoAccountService;

/** CR-001 (SCRUM-102): DemoAccountService in-process. DEMO_EMAIL is loaded once per test process. */
final class DemoAccountServiceTest extends DatabaseTestCase
{
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        $file = (string) tempnam(sys_get_temp_dir(), 'env');
        file_put_contents($file, "DEMO_EMAIL=demo@test.local\n");
        Env::load($file); // first value wins: harmless if another test loaded the same address
        unlink($file);
    }

    private function service(): DemoAccountService
    {
        return new DemoAccountService(new UserRepository($this->pdo()), $this->pdo());
    }

    public function testSetUpCreatesTheOperatorOnceAndRecordsTheDevices(): void
    {
        $pdo = $this->pdo();
        $pdo->exec("DELETE FROM users WHERE email = 'demo@test.local'");
        self::assertNull($this->service()->user());

        $id = $this->service()->setUp();
        self::assertSame($id, $this->service()->setUp(), 'a second run keeps the same account');
        $user = $this->service()->signInUser();
        self::assertSame('USER', $user->role);
        self::assertTrue(DemoAccountService::isDemo($user));
        self::assertFalse(DemoAccountService::isDemo(null));
        self::assertSame(
            (int) $pdo->query('SELECT COUNT(*) FROM devices')->fetchColumn(),
            (int) $pdo->query('SELECT COUNT(*) FROM demo_snapshot')->fetchColumn()
        );

        $pdo->exec("UPDATE users SET status = 'INACTIVE' WHERE email = 'demo@test.local'");
        self::assertNull($this->service()->user(), 'an inactive demo account cannot sign in');
        $this->expectException(NotFoundException::class);
        $this->service()->signInUser();
    }

    public function testTheDemoAddressCannotBeASuperAdmin(): void
    {
        $pdo = $this->pdo();
        $pdo->exec("DELETE FROM users WHERE email = 'demo@test.local'");
        $pdo->exec("UPDATE users SET email = 'demo@test.local' WHERE role = 'SUPER_ADMIN'");
        try {
            self::assertNull($this->service()->user());
            $this->expectException(NotFoundException::class);
            $this->service()->setUp();
        } finally {
            $pdo->exec("UPDATE users SET email = 'superadmin@ecosync.local' WHERE role = 'SUPER_ADMIN'");
        }
    }

    public function testTheDemoAccountCannotBeMadeAnAdmin(): void
    {
        $pdo = $this->pdo();
        $pdo->exec("DELETE FROM users WHERE email = 'demo@test.local'");
        $id = $this->service()->setUp();
        $users = new UserRepository($pdo);
        $boss = $users->findById((int) $pdo->query("SELECT id FROM users WHERE role = 'SUPER_ADMIN' LIMIT 1")->fetchColumn());
        self::assertNotNull($boss);
        $this->expectException(\App\Exceptions\ConflictException::class);
        (new \App\Services\AuthService($users))->changeStatus($id, 'make_admin', $boss);
    }
}
