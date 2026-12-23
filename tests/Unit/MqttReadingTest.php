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
        self::assertSame(['kind' => 'device', 'name' => 'AC-301', 'value' => 1480.0, 'site_id' => null], MqttReading::parse("ecosync/AC-301/watts 1480\n"));
        self::assertSame(['kind' => 'device', 'name' => 'AC-301', 'value' => 12.5, 'site_id' => null], MqttReading::parse('ecosync/AC-301/watts 12.5'));
        self::assertSame(1234.0, MqttReading::parse('ecosync/AC-301/watts {"Time":"2027-01-05T09:30:00","ENERGY":{"Power":1234}}')['value'] ?? null);
    }

    public function testOccupancyWords(): void
    {
        foreach (['1' => true, 'true' => true, 'ON' => true, '0' => false, 'False' => false, 'off' => false] as $payload => $expected) {
            self::assertSame(['kind' => 'zone', 'name' => 'Room 301', 'value' => $expected, 'site_id' => null], MqttReading::parse("ecosync/Room 301/occupied $payload"));
        }
    }

    public function testTheTopicNamesThePlace(): void
    {
        self::assertSame(['kind' => 'device', 'name' => 'AC', 'value' => 900.0, 'site_id' => 7], MqttReading::parse('ecosync/place-7/AC/watts 900'));
        self::assertSame(['kind' => 'zone', 'name' => 'Bed room', 'value' => true, 'site_id' => 12], MqttReading::parse('ecosync/place-12/Bed room/occupied ON'));
        self::assertSame('ecosync/place-7/AC/watts', MqttReading::topic(7, 'AC', 'watts'));
        self::assertNull(MqttReading::topic(7, 'AC 1/2', 'watts'), 'a slash would add a level to the topic');
        // An old topic for a device that happens to be called "place-7" stays an old topic.
        self::assertNull(MqttReading::parse('ecosync/place-7/watts 5')['site_id'] ?? null);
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
            'ecosync/place-/AC/watts 5',
            'ecosync/place-0/AC/watts 5',
            'ecosync/place-7x/AC/watts 5',
            'ecosync/place-7/a/b/watts 5',
            'ecosync/Room 301/occupied maybe',
            '',
        ] as $line) {
            self::assertNull(MqttReading::parse($line), $line);
        }
    }
}
