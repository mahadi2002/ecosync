<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Exceptions\ConflictException;
use App\Exceptions\ForbiddenException;
use App\Models\User;
use App\Services\DeviceToggleService;
use PHPUnit\Framework\TestCase;

/** Rules for a manual ON/OFF switch (FR-06, NFR-03, NFR-04). No database needed. */
final class DeviceToggleServiceTest extends TestCase
{
    public function testOperatorCannotSwitchOffSafetyCriticalDevice(): void
    {
        $this->expectException(ForbiddenException::class);
        DeviceToggleService::checkManualChange('ON', 'OFF', true, User::ADMIN);
    }

    public function testSuperAdminCanSwitchOffSafetyCriticalDevice(): void
    {
        DeviceToggleService::checkManualChange('ON', 'OFF', true, User::SUPER_ADMIN);
        $this->addToAssertionCount(1);
    }

    public function testOperatorCanSwitchOnSafetyCriticalDevice(): void
    {
        DeviceToggleService::checkManualChange('OFF', 'ON', true, User::ADMIN);
        $this->addToAssertionCount(1);
    }

    public function testPausedEvChargerCanBeSwitchedOffByHand(): void
    {
        DeviceToggleService::checkManualChange('PAUSED', 'OFF', false, User::ADMIN);
        DeviceToggleService::checkManualChange('THROTTLED', 'OFF', false, User::ADMIN);
        $this->addToAssertionCount(2);
    }

    public function testPausedEvChargerCannotBeSwitchedOnByHand(): void
    {
        // The state machine only lets the rules move PAUSED or THROTTLED back to ON.
        $this->expectException(ConflictException::class);
        DeviceToggleService::checkManualChange('PAUSED', 'ON', false, User::SUPER_ADMIN);
    }
}
