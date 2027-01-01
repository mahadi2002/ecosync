<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Exceptions\ConflictException;
use App\Exceptions\ForbiddenException;
use App\Models\User;
use App\Repositories\DeviceStateRepository;
use App\Repositories\SettingsRepository;
use App\Services\DeviceStateMachine;
use App\Services\DeviceToggleService;
use PHPUnit\Framework\TestCase;

/** Rules for a manual ON/OFF switch (FR-06, NFR-03, NFR-04). No database needed. */
final class DeviceToggleServiceTest extends TestCase
{
    public function testSomeoneWhoDoesNotOwnTheSpaceCannotSwitchOffSafetyCriticalDevice(): void
    {
        $this->expectException(ForbiddenException::class);
        $this->expectExceptionMessage('Safety-critical devices can only be switched off by the owner of their Space');
        DeviceToggleService::checkManualChange('ON', 'OFF', true, false, 'IT_LOAD');
    }

    public function testTheOwnerOfTheSpaceCanSwitchOffSafetyCriticalDevice(): void
    {
        DeviceToggleService::checkManualChange('ON', 'OFF', true, true, 'IT_LOAD');
        $this->addToAssertionCount(1);
    }

    public function testOperatorCanSwitchOnSafetyCriticalDevice(): void
    {
        DeviceToggleService::checkManualChange('OFF', 'ON', true, false, 'IT_LOAD');
        $this->addToAssertionCount(1);
    }

    public function testPausedEvChargerCanBeSwitchedOffByHand(): void
    {
        DeviceToggleService::checkManualChange('PAUSED', 'OFF', false, false, 'EV_CHARGER');
        DeviceToggleService::checkManualChange('THROTTLED', 'OFF', false, false, 'EV_CHARGER');
        $this->addToAssertionCount(2);
    }

    public function testPausedEvChargerCannotBeSwitchedOnByHand(): void
    {
        // The state machine only lets the rules move PAUSED or THROTTLED back to ON.
        $this->expectException(ConflictException::class);
        DeviceToggleService::checkManualChange('PAUSED', 'ON', false, true, 'EV_CHARGER');
    }

    public function testToggleLogsAndThrowsForRefusedManualChange(): void
    {
        $row = ['id' => 9, 'zone_id' => 1, 'name' => 'Bay charger', 'category' => 'EV_CHARGER',
            'safety_critical' => 0, 'state' => 'PAUSED', 'override_until' => null];
        $devices = $this->createMock(DeviceStateRepository::class);
        $devices->method('find')->willReturn($row);
        $devices->method('placeAccess')->willReturn(['site_id' => 1, 'created_by' => 1, 'is_default' => true]);
        $devices->expects($this->never())->method('changeState');
        $settings = $this->createMock(SettingsRepository::class);
        $lines = [];
        $machine = new DeviceStateMachine(function (string $m) use (&$lines): void {
            $lines[] = $m;
        });
        $admin = new User(1, 'Owner', 'owner@example.com', 'x', User::USER, User::ACTIVE, '2026-01-01 00:00:00');

        try {
            (new DeviceToggleService($devices, $settings, $machine))->toggle($admin, 9, 'ON');
            $this->fail('Expected ConflictException');
        } catch (ConflictException $e) {
            $this->assertSame('A PAUSED device cannot be switched ON by hand', $e->getMessage());
        }
        $this->assertCount(1, $lines);
        $this->assertStringContainsString('device #9 Bay charger PAUSED->ON by MANUAL', $lines[0]);
    }
}
