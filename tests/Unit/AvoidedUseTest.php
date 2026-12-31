<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Energy\AvoidedUse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class AvoidedUseTest extends TestCase
{
    /** @param list<array{0: string, 1: bool, 2: string}> $switches time, on, by; $hours: null when nothing counts */
    #[DataProvider('days')]
    public function testWhatASwitchOffSaves(array $switches, ?array $hours): void
    {
        $changes = array_map(static fn (array $s): array => ['device_id' => 1, 'at' => "2027-01-05 $s[0]", 'on' => $s[1], 'by' => $s[2]], $switches);
        $found = AvoidedUse::of($changes, '2027-01-05 08:00:00', '2027-01-05 20:00:00');
        if ($hours === null) {
            self::assertSame([], $found);
            return;
        }
        self::assertEqualsWithDelta($hours, $found[0]['hours'], 0.0001);
        self::assertCount(1, $found);
    }

    public static function days(): iterable
    {
        yield 'an hour at most, split at the full hour' => [[['09:00:00', true, 'PERSON'], ['10:30:00', false, 'RULE']], [10 => 0.5, 11 => 0.5]];
        yield 'until a person needs it again' => [[['09:00:00', true, 'PERSON'], ['10:00:00', false, 'RULE'], ['10:15:00', true, 'PERSON']], [10 => 0.25]];
        yield 'switched on before the period' => [[['07:00:00', true, 'PERSON'], ['08:00:00', false, 'SCHEDULE']], [8 => 1.0]];
        yield 'on since it was added' => [[['12:00:00', false, 'AFTER_HOURS']], [12 => 1.0]];
        yield 'the period ends' => [[['19:00:00', true, 'PERSON'], ['19:45:00', false, 'RULE']], [19 => 0.25]];
        yield 'a person switched it off' => [[['09:00:00', true, 'PERSON'], ['10:00:00', false, 'PERSON']], null];
        yield 'EcoSync switched it on itself' => [[['09:00:00', true, 'COMFORT'], ['10:00:00', false, 'RULE']], null];
        yield 'before the period' => [[['06:00:00', true, 'PERSON'], ['07:30:00', false, 'RULE']], null];
    }

    public function testTheNextDeviceDoesNotEndTheHour(): void
    {
        $changes = [
            ['device_id' => 1, 'at' => '2027-01-05 09:00:00', 'on' => false, 'by' => 'RULE'],
            ['device_id' => 2, 'at' => '2027-01-05 09:10:00', 'on' => false, 'by' => 'RULE'],
        ];
        $found = AvoidedUse::of($changes, '2027-01-05 00:00:00', '2027-01-06 00:00:00');
        self::assertEqualsWithDelta([1.0, 1.0], array_map(static fn (array $f): float => array_sum($f['hours']), $found), 0.0001);
    }
}
