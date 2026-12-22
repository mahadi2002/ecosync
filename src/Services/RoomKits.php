<?php
declare(strict_types=1);

namespace App\Services;

/**
 * What the building builder puts in a room of each kind (CR-005). Several of the same thing are one
 * device with the group's total watts, as on one switch: "Lights (6)", 120 W. Typical watts, to be edited.
 */
final class RoomKits
{
    /** kind => [label, zone type, list of [name, category, how many, watts each]] */
    private const KITS = [
        'CLASSROOM' => ['Classrooms', 'CLASSROOM', [
            ['Lights', 'LIGHTING', 6, 20], ['Fans', 'FAN', 6, 75], ['AC 1', 'HVAC', 1, 1800], ['AC 2', 'HVAC', 1, 1800],
            ['Computer', 'IT_LOAD', 1, 200], ['CC camera', 'IT_LOAD', 1, 5], ['Projector', 'IT_LOAD', 1, 300], ['Smart board', 'IT_LOAD', 1, 150],
        ]],
        'LAB' => ['Computer labs', 'LAB', [
            ['Lights', 'LIGHTING', 6, 20], ['Fans', 'FAN', 6, 75], ['AC 1', 'HVAC', 1, 1800], ['AC 2', 'HVAC', 1, 1800],
            ['PCs', 'IT_LOAD', 36, 200], ['CC camera', 'IT_LOAD', 1, 5], ['Projector', 'IT_LOAD', 1, 300], ['Smart board', 'IT_LOAD', 1, 150],
        ]],
        'OFFICE' => ['Offices', 'OFFICE', [
            ['Lights', 'LIGHTING', 6, 20], ['Fans', 'FAN', 2, 75], ['AC', 'HVAC', 1, 1800],
            ['Computers', 'IT_LOAD', 4, 200], ['Printer', 'IT_LOAD', 1, 50], ['CC camera', 'IT_LOAD', 1, 5],
        ]],
        'HOME_ROOM' => ['Living rooms', 'HOME_ROOM', [
            ['Lights', 'LIGHTING', 3, 10], ['Fan', 'FAN', 1, 75], ['AC', 'HVAC', 1, 1200], ['TV', 'ENTERTAINMENT', 1, 80],
        ]],
        'SHOP' => ['Shops', 'COMMON', [
            ['Lights', 'LIGHTING', 12, 20], ['Fans', 'FAN', 2, 75], ['AC', 'HVAC', 1, 1800], ['CC camera', 'IT_LOAD', 2, 5],
        ]],
        'EMPTY' => ['Empty rooms', 'OFFICE', []],
    ];
    /** A floor's shared corridor. */
    private const CORRIDOR = [['Corridor lights', 'LIGHTING', 24, 20], ['CC cameras', 'IT_LOAD', 6, 5]];

    /** @return list<array{kind: string, label: string, devices: int, watts: int, contents: string}> for the page */
    public static function options(): array
    {
        $out = [];
        foreach (self::KITS as $kind => [$label, , $items]) {
            $out[] = [
                'kind' => $kind,
                'label' => $label,
                'devices' => count($items),
                'watts' => array_sum(array_map(static fn (array $i): int => $i[2] * $i[3], $items)),
                'contents' => implode(', ', array_map(static fn (array $i): string => $i[2] > 1 ? "$i[2] $i[0]" : $i[0], $items)),
            ];
        }
        return $out;
    }

    public static function exists(string $kind): bool
    {
        return isset(self::KITS[$kind]);
    }

    public static function zoneType(string $kind): string
    {
        return self::KITS[$kind][1];
    }

    /** @return list<array{name: string, category: string, watts: int}> */
    public static function devices(string $kind): array
    {
        return self::expand(self::KITS[$kind][2]);
    }

    /** @return list<array{name: string, category: string, watts: int}> */
    public static function corridor(): array
    {
        return self::expand(self::CORRIDOR);
    }

    /**
     * @param list<array{0: string, 1: string, 2: int, 3: int}> $items
     * @return list<array{name: string, category: string, watts: int}>
     */
    private static function expand(array $items): array
    {
        return array_map(static fn (array $i): array => [
            'name' => $i[2] > 1 ? "$i[0] ($i[2])" : $i[0],
            'category' => $i[1],
            'watts' => $i[2] * $i[3],
        ], $items);
    }
}
