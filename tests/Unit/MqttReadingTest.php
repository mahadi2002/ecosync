<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Devices\MqttReading;
use PHPUnit\Framework\TestCase;

/** SCRUM-100: lines from mosquitto_sub -v become readings, or are refused, never guessed. */
final class MqttReadingTest extends TestCase
{
    public function testWattsAsANumberOrATasmotaMessage(): void
    {
        self::assertSame(['kind' => 'device', 'name' => 'AC-301', 'value' => 1480.0], MqttReading::parse("ecosync/AC-301/watts 1480\n"));
        self::assertSame(['kind' => 'device', 'name' => 'AC-301', 'value' => 12.5], MqttReading::parse('ecosync/AC-301/watts 12.5'));
        self::assertSame(1234.0, MqttReading::parse('ecosync/AC-301/watts {"Time":"2027-01-05T09:30:00","ENERGY":{"Power":1234}}')['value'] ?? null);
    }

    public function testOccupancyWords(): void
    {
        foreach (['1' => true, 'true' => true, 'ON' => true, '0' => false, 'False' => false, 'off' => false] as $payload => $expected) {
            self::assertSame(['kind' => 'zone', 'name' => 'Room 301', 'value' => $expected], MqttReading::parse("ecosync/Room 301/occupied $payload"));
        }
    }

    public function testAnythingElseIsRefused(): void
    {
        foreach ([
            'ecosync/AC-301/watts lots',
            'ecosync/AC-301/watts {"ENERGY":{"Power":"9"}}',
            'ecosync/AC-301/watts',
            'ecosync/AC-301/volts 230',
            'other/AC-301/watts 5',
            'ecosync/a/b/watts 5',
            'ecosync/Room 301/occupied maybe',
            '',
        ] as $line) {
            self::assertNull(MqttReading::parse($line), $line);
        }
    }
}
