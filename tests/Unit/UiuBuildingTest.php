<?php
declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use App\Simulation\ScenarioLoader;

/** The UIU building's data (database/uiu-building.sql) and its scenario day belong together: see docs/uiu-building.md. */
final class UiuBuildingTest extends TestCase
{
    private static function root(): string
    {
        return dirname(__DIR__, 2);
    }

    private static function sql(string $file): string
    {
        return (string) file_get_contents(self::root() . "/database/$file");
    }

    public function testEveryScenarioTargetExistsInTheBuildingOrOnThePilotFloor(): void
    {
        $known = self::sql('uiu-building.sql') . self::sql('seed.sql');
        $rows = (new ScenarioLoader(self::root() . '/scenarios'))->load('uiu-building.csv');
        $missing = [];
        foreach ($rows as $row) {
            if (in_array($row->type, ['occupancy', 'reading'], true) && !str_contains($known, "'" . $row->target . "'")) {
                $missing[$row->target] = true;
            }
        }
        self::assertSame([], array_keys($missing));
    }

    public function testNoFloorHasMoreThanThirtySixRoomsAndNoClassroomIsBelowTheSecondFloor(): void
    {
        preg_match_all("/INSERT INTO zones .*? SELECT @site, @unit, '([^']+)', '([^']+)', '([A-Z_]+)'/", self::sql('uiu-building.sql'), $m, PREG_SET_ORDER);
        self::assertGreaterThan(150, count($m));
        $perFloor = [];
        foreach ($m as [, $name, $floor, $type]) {
            $perFloor[$floor] = ($perFloor[$floor] ?? 0) + 1;
            if (in_array($type, ['CLASSROOM', 'LAB'], true)) {
                self::assertGreaterThanOrEqual(2, (int) $floor, "$name is on the ground or first floor");
            }
        }
        self::assertLessThanOrEqual(36, max($perFloor));
        self::assertArrayHasKey('Campus grounds', $perFloor);
        self::assertArrayHasKey('Basement', $perFloor);
    }

    /** The loader only adds: running it on the live database must never delete, and may change only the two named values. */
    public function testTheLoaderNeverDeletes(): void
    {
        $sql = self::sql('uiu-building.sql');
        self::assertDoesNotMatchRegularExpression('/\b(DELETE|DROP|TRUNCATE|REPLACE|ALTER)\b/', $sql);
        self::assertSame(2, preg_match_all('/^UPDATE /m', $sql), 'the ground floor label and the solar size');
    }
}
