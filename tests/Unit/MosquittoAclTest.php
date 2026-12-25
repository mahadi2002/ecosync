<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Devices\MqttDriver;
use App\Devices\MqttReading;
use PHPUnit\Framework\TestCase;

/** J3-2: the sample access list lets a plug hear its own commands, and nobody else's. */
final class MosquittoAclTest extends TestCase
{
    /** @return array<string, list<array{string, string}>> login => [[read or write, topic]] in the examples, which are commented out */
    private static function logins(): array
    {
        $logins = [];
        $login = '';
        foreach (file(dirname(__DIR__, 2) . '/deploy/mosquitto/ecosync.acl', FILE_IGNORE_NEW_LINES) ?: [] as $line) {
            if (preg_match('/^# user (\S+)$/', $line, $m) === 1) {
                $login = $m[1];
            } elseif ($login !== '' && preg_match('/^# topic (read|write|readwrite) (.+)$/', $line, $m) === 1) {
                $logins[$login][] = [$m[1], $m[2]];
            }
        }
        return $logins;
    }

    /** A topic filter as MQTT matches it. */
    private static function allows(string $filter, string $topic): bool
    {
        $pattern = strtr(preg_quote($filter, '~'), ['\+' => '[^/]+', '/\#' => '(/.*)?']);
        return preg_match("~^$pattern$~", $topic) === 1;
    }

    /** @param list<array{string, string}> $rules */
    private static function may(array $rules, string $access, string $topic): bool
    {
        foreach ($rules as [$kind, $filter]) {
            if (str_contains($kind, $access) && self::allows($filter, $topic)) {
                return true;
            }
        }
        return false;
    }

    public function testAPlugHearsItsOwnCommandsOnly(): void
    {
        $plug = self::logins()['plug-ac-301'];
        self::assertTrue(self::may($plug, 'read', MqttDriver::topic(1)));
        foreach ([2, 10, 11] as $other) {
            self::assertFalse(self::may($plug, 'read', MqttDriver::topic($other)), "device $other");
        }
        self::assertFalse(self::may($plug, 'write', MqttDriver::topic(1)), 'only EcoSync sends commands');
        self::assertTrue(self::may($plug, 'write', (string) MqttReading::topic(1, 'AC-301', 'watts')));
        self::assertFalse(self::may($plug, 'write', (string) MqttReading::topic(1, 'AC-302', 'watts')));
    }

    public function testASensorThatOnlyReportsReadsNothing(): void
    {
        $sensor = self::logins()['sensor-room-301'];
        self::assertSame(['write'], array_column($sensor, 0));
    }

    public function testNothingIsOpenUntilAnOwnerAddsALogin(): void
    {
        foreach (file(dirname(__DIR__, 2) . '/deploy/mosquitto/ecosync.acl', FILE_IGNORE_NEW_LINES) ?: [] as $line) {
            self::assertStringStartsWith('#', $line);
        }
    }
}
