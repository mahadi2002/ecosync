<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Exceptions\ConflictException;
use App\Exceptions\ForbiddenException;
use App\Exceptions\UnauthorizedException;
use App\Models\User;
use App\Repositories\DeviceStateRepository;
use App\Repositories\SettingsRepository;
use App\Repositories\UserRepository;
use App\Services\AuthService;
use App\Services\DeviceToggleService;
use PDOException;

/**
 * The five SCRUM-21 checks, run against a real MySQL/MariaDB test database
 * built from database/schema.sql and seed.sql (NFR-01, FR-01, FR-04, FR-05, FR-06, NFR-03).
 */
final class Sprint2RulesTest extends DatabaseTestCase
{
    /** 1. Passwords are stored as hashes and only the right password logs in. */
    public function testPasswordIsHashedAndVerified(): void
    {
        $auth = new AuthService(new UserRepository($this->pdo()));
        $auth->signup(['full_name' => 'Test Operator', 'email' => 'operator@test.local', 'password' => 'Correct#Pass1']);
        $this->pdo()->exec("UPDATE users SET status = 'ACTIVE' WHERE email = 'operator@test.local'");

        $stored = (string) $this->pdo()->query("SELECT password_hash FROM users WHERE email = 'operator@test.local'")->fetchColumn();
        $this->assertNotSame('Correct#Pass1', $stored);
        $this->assertTrue(password_verify('Correct#Pass1', $stored));

        $this->assertSame('operator@test.local', $auth->login('operator@test.local', 'Correct#Pass1')->email);
        $this->expectException(UnauthorizedException::class);
        $auth->login('operator@test.local', 'Wrong#Pass1');
    }

    /** 2. Only one Super Admin: refused by the service and by the database itself. */
    public function testOnlyOneSuperAdminAllowed(): void
    {
        $auth = new AuthService(new UserRepository($this->pdo()));
        try {
            $auth->signup(['full_name' => 'Second Admin', 'email' => 'second@test.local', 'password' => 'Another#Pass1', 'role' => User::SUPER_ADMIN]);
            $this->fail('The service accepted a second Super Admin');
        } catch (ConflictException) {
            $this->addToAssertionCount(1);
        }

        // Even if the PHP check is skipped, the UNIQUE index on super_admin_flag refuses it.
        $this->expectException(PDOException::class);
        $this->pdo()->exec(
            "INSERT INTO users (full_name, email, password_hash, role, super_admin_flag, status)
             VALUES ('Sneaky', 'sneaky@test.local', 'x', 'SUPER_ADMIN', 1, 'ACTIVE')"
        );
    }

    /** 3. A zone that still has devices cannot be deleted (FR-04). */
    public function testZoneWithDevicesCannotBeDeleted(): void
    {
        $zoneId = (int) $this->pdo()->query("SELECT id FROM zones WHERE name = 'Lab 4'")->fetchColumn();
        try {
            $this->pdo()->exec("DELETE FROM zones WHERE id = $zoneId");
            $this->fail('A zone with devices was deleted');
        } catch (PDOException $e) {
            $this->assertSame('23000', $e->getCode());
        }
        $this->assertSame(1, (int) $this->pdo()->query("SELECT COUNT(*) FROM zones WHERE id = $zoneId")->fetchColumn());
    }

    /** 4. An Admin/Operator cannot switch off a safety-critical device (FR-06, NFR-03). */
    public function testOperatorCannotSwitchOffSafetyCriticalDevice(): void
    {
        $deviceId = (int) $this->pdo()->query("SELECT id FROM devices WHERE name = 'Server Rack'")->fetchColumn();
        $operator = new User(999, 'Operator', 'op@test.local', 'x', User::ADMIN, User::ACTIVE, '2026-12-17 00:00:00');
        $service = new DeviceToggleService(new DeviceStateRepository($this->pdo()), new SettingsRepository($this->pdo()));

        try {
            $service->toggle($operator, $deviceId, 'OFF');
            $this->fail('An operator switched off a safety-critical device');
        } catch (ForbiddenException) {
            $this->addToAssertionCount(1);
        }
        $state = $this->pdo()->query("SELECT state FROM devices WHERE id = $deviceId")->fetchColumn();
        $this->assertSame('ON', $state);
    }

    /**
     * 5. rated_watt must be a number from 1 to 20000 (FR-05). The database refuses anything else,
     * whatever the PHP layer does. Service-level checks come with the devices API (SCRUM-12).
     *
     * @dataProvider badWatts
     */
    public function testRatedWattValidation(mixed $watts): void
    {
        $stmt = $this->pdo()->prepare(
            "INSERT INTO devices (zone_id, name, category, rated_watt) VALUES (1, 'Bad Device', 'LIGHTING', :watts)"
        );
        $this->expectException(PDOException::class);
        $stmt->execute(['watts' => $watts]);
    }

    /** @return array<string, array{mixed}> */
    public static function badWatts(): array
    {
        return ['zero' => [0], 'negative' => [-5], 'too high' => [20001], 'not a number' => ['abc']];
    }
}
