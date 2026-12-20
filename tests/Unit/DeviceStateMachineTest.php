<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Exceptions\ConflictException;
use App\Services\DeviceStateMachine;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Device state machine rules (SCRUM-13, NFR-03, NFR-04). No database needed. */
final class DeviceStateMachineTest extends TestCase
{
    private const STATES = ['ON', 'OFF', 'THROTTLED', 'PAUSED'];
    private const SOURCES = ['MANUAL', 'RULE', 'SCENARIO', 'SCHEDULE', 'AFTER_HOURS', 'COMFORT'];

    /** Sources allowed for an EV charger, by "from>to". */
    private const EV_ALLOWED = [
        'OFF>ON' => ['MANUAL', 'RULE', 'SCHEDULE', 'COMFORT'],
        'ON>OFF' => ['MANUAL', 'RULE', 'SCHEDULE', 'AFTER_HOURS', 'COMFORT'],
        'ON>THROTTLED' => ['RULE'],
        'ON>PAUSED' => ['RULE'],
        'THROTTLED>ON' => ['RULE'],
        'PAUSED>ON' => ['RULE'],
        'THROTTLED>OFF' => ['MANUAL'],
        'PAUSED>OFF' => ['MANUAL'],
    ];

    /** @return iterable<string, array{string, string, string, string, bool}> */
    public static function pairs(): iterable
    {
        foreach (['EV_CHARGER', 'LIGHTING', 'HVAC', 'IT_LOAD'] as $category) {
            foreach (self::STATES as $from) {
                foreach (self::STATES as $to) {
                    foreach (self::SOURCES as $source) {
                        $allowed = in_array($source, self::EV_ALLOWED["$from>$to"] ?? [], true);
                        if ($category !== 'EV_CHARGER' && (in_array($to, ['THROTTLED', 'PAUSED'], true)
                            || (in_array($from, ['THROTTLED', 'PAUSED'], true) && $to === 'ON'))) {
                            $allowed = false;
                        }
                        yield "$category $from>$to $source" => [$from, $to, $category, $source, $allowed];
                    }
                }
            }
        }
    }

    #[DataProvider('pairs')]
    public function testEveryPair(string $from, string $to, string $category, string $source, bool $allowed): void
    {
        $reason = DeviceStateMachine::refusal($from, $to, $category, false, $source);
        if ($allowed) {
            $this->assertNull($reason);
        } else {
            $this->assertIsString($reason);
            $this->assertNotSame('', $reason);
        }
    }

    /** @return iterable<string, array{string, string, string, string, string}> from, to, category, source, expected message */
    public static function refusedWithMessage(): iterable
    {
        yield 'HVAC cannot be throttled' => ['ON', 'THROTTLED', 'HVAC', 'RULE', 'A HVAC device cannot be THROTTLED'];
        yield 'HVAC cannot be paused' => ['ON', 'PAUSED', 'HVAC', 'RULE', 'A HVAC device cannot be PAUSED'];
        yield 'IT load cannot be paused' => ['ON', 'PAUSED', 'IT_LOAD', 'RULE', 'A IT_LOAD device cannot be PAUSED'];
        yield 'HVAC paused cannot be started' => ['PAUSED', 'ON', 'HVAC', 'RULE', 'A HVAC device cannot be PAUSED'];
        yield 'HVAC throttled cannot be started' => ['THROTTLED', 'ON', 'HVAC', 'RULE', 'A HVAC device cannot be THROTTLED'];
        yield 'EV off cannot be throttled' => ['OFF', 'THROTTLED', 'EV_CHARGER', 'RULE', 'A OFF device cannot be changed to THROTTLED'];
        yield 'EV throttled cannot be paused' => ['THROTTLED', 'PAUSED', 'EV_CHARGER', 'RULE', 'A THROTTLED device cannot be changed to PAUSED'];
        yield 'EV paused cannot be throttled' => ['PAUSED', 'THROTTLED', 'EV_CHARGER', 'RULE', 'A PAUSED device cannot be changed to THROTTLED'];
        yield 'EV on cannot be paused by a scenario' => ['ON', 'PAUSED', 'EV_CHARGER', 'SCENARIO', 'A ON device cannot be changed to PAUSED by SCENARIO'];
        yield 'EV throttled cannot be switched on by hand' => ['THROTTLED', 'ON', 'EV_CHARGER', 'MANUAL', 'A THROTTLED device cannot be switched ON by hand'];
        yield 'EV paused cannot be switched off by a rule' => ['PAUSED', 'OFF', 'EV_CHARGER', 'RULE', 'A PAUSED device cannot be changed to OFF by RULE'];
        yield 'EV on cannot be switched on again' => ['ON', 'ON', 'EV_CHARGER', 'MANUAL', 'A ON device is already ON'];
        yield 'off light cannot be switched off again' => ['OFF', 'OFF', 'LIGHTING', 'RULE', 'A OFF device is already OFF'];
    }

    #[DataProvider('refusedWithMessage')]
    public function testRefusalNamesTheRuleThatWasBroken(string $from, string $to, string $category, string $source, string $message): void
    {
        $this->assertSame($message, DeviceStateMachine::refusal($from, $to, $category, false, $source));
    }

    public function testManualSwitchOfARuleOnlyTransitionSaysByHand(): void
    {
        $this->assertSame('A ON device cannot be switched THROTTLED by hand', DeviceStateMachine::refusal('ON', 'THROTTLED', 'EV_CHARGER', false, 'MANUAL'));
    }

    public function testAnAfterHoursSwitchOffNeverTouchesASafetyCriticalDeviceAndNeverSwitchesOn(): void
    {
        // SCRUM-122: nobody answered, so a marked device goes off; that is all this source may do.
        self::assertNull(DeviceStateMachine::refusal('ON', 'OFF', 'LIGHTING', false, 'AFTER_HOURS'));
        self::assertSame(
            'A safety-critical device cannot be changed to OFF by AFTER_HOURS',
            DeviceStateMachine::refusal('ON', 'OFF', 'IT_LOAD', true, 'AFTER_HOURS')
        );
        self::assertSame(
            'A OFF device cannot be changed to ON by AFTER_HOURS',
            DeviceStateMachine::refusal('OFF', 'ON', 'LIGHTING', false, 'AFTER_HOURS')
        );
    }

    public function testAScheduleNeverSwitchesOffASafetyCriticalDevice(): void
    {
        // SCRUM-121: a schedule may switch a safety-critical device on, never off.
        self::assertNull(DeviceStateMachine::refusal('OFF', 'ON', 'IT_LOAD', true, 'SCHEDULE'));
        self::assertSame(
            'A safety-critical device cannot be changed to OFF by SCHEDULE',
            DeviceStateMachine::refusal('ON', 'OFF', 'IT_LOAD', true, 'SCHEDULE')
        );
        self::assertSame(
            'A PAUSED device cannot be changed to ON by SCHEDULE',
            DeviceStateMachine::refusal('PAUSED', 'ON', 'EV_CHARGER', false, 'SCHEDULE'),
            'a paused EV charger belongs to the rules'
        );
    }

    public function testAComfortRuleNeverSwitchesOffASafetyCriticalDevice(): void
    {
        // SCRUM-123: comfort rules switch fans, ACs and heaters on and off; safety rules are unchanged.
        self::assertNull(DeviceStateMachine::refusal('OFF', 'ON', 'HEATER', false, 'COMFORT'));
        self::assertSame(
            'A safety-critical device cannot be changed to OFF by COMFORT',
            DeviceStateMachine::refusal('ON', 'OFF', 'HVAC', true, 'COMFORT')
        );
    }

    public function testScenarioSourceIsNamedInTheRefusal(): void
    {
        $this->assertSame('A ON device cannot be changed to THROTTLED by SCENARIO', DeviceStateMachine::refusal('ON', 'THROTTLED', 'EV_CHARGER', false, 'SCENARIO'));
    }

    public function testHvacMayBeSwitchedOnAndOffByHandAndByRules(): void
    {
        foreach (['MANUAL', 'RULE'] as $source) {
            $this->assertNull(DeviceStateMachine::refusal('OFF', 'ON', 'HVAC', false, $source), $source . ' on');
            $this->assertNull(DeviceStateMachine::refusal('ON', 'OFF', 'HVAC', false, $source), $source . ' off');
        }
    }

    public function testScenarioMayNotChangeAnyStateTransition(): void
    {
        $this->assertSame('A OFF device cannot be changed to ON by SCENARIO', DeviceStateMachine::refusal('OFF', 'ON', 'HVAC', false, 'SCENARIO'));
    }

    public function testUnknownStateChangeNamesBothStatesInItsReason(): void
    {
        $this->assertSame('Unknown device state change BROKEN to ON', DeviceStateMachine::refusal('BROKEN', 'ON', 'HVAC', false, 'MANUAL'));
        $this->assertSame('Unknown change source ROBOT', DeviceStateMachine::refusal('OFF', 'ON', 'HVAC', false, 'ROBOT'));
        $this->assertSame('Unknown device category TOASTER', DeviceStateMachine::refusal('OFF', 'ON', 'TOASTER', false, 'MANUAL'));
    }

    public function testSafetyCriticalDeviceCanOnlyBeStoppedByAManualSwitch(): void
    {
        $this->assertSame('A safety-critical device cannot be changed to OFF by RULE', DeviceStateMachine::refusal('ON', 'OFF', 'LIGHTING', true, 'RULE'));
        $this->assertSame('A safety-critical device cannot be changed to PAUSED by RULE', DeviceStateMachine::refusal('ON', 'PAUSED', 'EV_CHARGER', true, 'RULE'));
        $this->assertNull(DeviceStateMachine::refusal('ON', 'OFF', 'LIGHTING', true, 'MANUAL'));
        $this->assertNull(DeviceStateMachine::refusal('OFF', 'ON', 'LIGHTING', true, 'RULE'));
    }

    public function testSafetyCriticalFlagDoesNotLetAnInvalidTransitionThrough(): void
    {
        $this->assertSame('A OFF device cannot be changed to THROTTLED', DeviceStateMachine::refusal('OFF', 'THROTTLED', 'EV_CHARGER', true, 'RULE'));
        $this->assertSame('A HVAC device cannot be PAUSED', DeviceStateMachine::refusal('ON', 'PAUSED', 'HVAC', true, 'RULE'));
    }

    public function testRuleCannotSwitchOffSafetyCriticalDevice(): void
    {
        $this->assertNotNull(DeviceStateMachine::refusal('ON', 'OFF', 'HVAC', true, 'RULE'));
        $this->assertNull(DeviceStateMachine::refusal('ON', 'OFF', 'HVAC', false, 'RULE'));
        $this->assertNotNull(DeviceStateMachine::refusal('ON', 'PAUSED', 'EV_CHARGER', true, 'RULE'));
        $this->assertNotNull(DeviceStateMachine::refusal('ON', 'THROTTLED', 'EV_CHARGER', true, 'RULE'));
    }

    public function testRuleMaySwitchSafetyCriticalDeviceOn(): void
    {
        $this->assertNull(DeviceStateMachine::refusal('OFF', 'ON', 'HVAC', true, 'RULE'));
    }

    public function testManualMaySwitchOffSafetyCriticalDevice(): void
    {
        $this->assertNull(DeviceStateMachine::refusal('ON', 'OFF', 'HVAC', true, 'MANUAL'));
    }

    public function testUnknownValuesAreRefused(): void
    {
        $this->assertNotNull(DeviceStateMachine::refusal('BROKEN', 'ON', 'HVAC', false, 'MANUAL'));
        $this->assertNotNull(DeviceStateMachine::refusal('OFF', 'BROKEN', 'HVAC', false, 'MANUAL'));
        $this->assertNotNull(DeviceStateMachine::refusal('OFF', 'ON', 'HVAC', false, 'ROBOT'));
        $this->assertNotNull(DeviceStateMachine::refusal('OFF', 'ON', 'TOASTER', false, 'MANUAL'));
    }

    public function testMessagesAreReadable(): void
    {
        $this->assertSame('A LIGHTING device cannot be PAUSED', DeviceStateMachine::refusal('ON', 'PAUSED', 'LIGHTING', false, 'RULE'));
        $this->assertSame('A PAUSED device cannot be switched ON by hand', DeviceStateMachine::refusal('PAUSED', 'ON', 'EV_CHARGER', false, 'MANUAL'));
    }

    public function testRefusalIsLoggedOnceAndThrown(): void
    {
        $lines = [];
        $machine = new DeviceStateMachine(function (string $m) use (&$lines): void {
            $lines[] = $m;
        });
        $device = ['id' => 42, 'name' => 'Hall light', 'category' => 'LIGHTING', 'safety_critical' => 0, 'state' => 'ON'];
        try {
            $machine->assertAllowed($device, 'PAUSED', 'RULE');
            $this->fail('Expected ConflictException');
        } catch (ConflictException $e) {
            $this->assertSame('A LIGHTING device cannot be PAUSED', $e->getMessage());
        }
        $this->assertCount(1, $lines);
        $this->assertSame('EcoSync: refused state change device #42 Hall light ON->PAUSED by RULE: A LIGHTING device cannot be PAUSED', $lines[0]);
    }

    public function testAllowedChangeIsNotLogged(): void
    {
        $lines = [];
        $machine = new DeviceStateMachine(function (string $m) use (&$lines): void {
            $lines[] = $m;
        });
        $device = ['id' => 7, 'name' => 'Charger', 'category' => 'EV_CHARGER', 'safety_critical' => false, 'state' => 'ON'];
        $machine->assertAllowed($device, 'THROTTLED', 'RULE');
        $this->assertSame([], $lines);
    }

    public function testControlCharactersInNameCannotFakeLogLines(): void
    {
        $lines = [];
        $machine = new DeviceStateMachine(function (string $m) use (&$lines): void {
            $lines[] = $m;
        });
        $device = ['id' => 5, 'name' => "Lamp\nEcoSync: fake\r\tline", 'category' => 'LIGHTING', 'safety_critical' => 0, 'state' => 'ON'];
        try {
            $machine->assertAllowed($device, 'PAUSED', 'RULE');
        } catch (ConflictException) {
        }
        $this->assertCount(1, $lines);
        $this->assertDoesNotMatchRegularExpression('/\p{Cc}/u', $lines[0]);
        $this->assertStringContainsString('Lamp EcoSync: fake  line', $lines[0]);
    }
}
