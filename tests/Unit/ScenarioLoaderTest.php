<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Simulation\ScenarioException;
use App\Simulation\ScenarioLoader;
use App\Simulation\ScenarioRow;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ScenarioLoaderTest extends TestCase
{
    private const HEAD = "sim_time,type,target,value\n";

    public function testParsesRowsIntoMinutes(): void
    {
        $rows = ScenarioLoader::parse(self::HEAD . "00:00,occupancy,Room 301,0\n08:30,reading,AC-301,1450.5\n");

        self::assertCount(2, $rows);
        self::assertSame(0, $rows[0]->minute);
        self::assertSame(ScenarioRow::OCCUPANCY, $rows[0]->type);
        self::assertSame(510, $rows[1]->minute);
        self::assertSame('08:30', $rows[1]->time());
        self::assertSame('AC-301', $rows[1]->target);
        self::assertSame(1450.5, $rows[1]->value);
        self::assertSame(3, $rows[1]->line);
    }

    public function testAcceptsBomCrlfBlankLinesAndQuotedNames(): void
    {
        $text = "\xEF\xBB\xBFsim_time,type,target,value\r\n\r\n09:00,occupancy,\"Room 301\",1\r\n";
        $rows = ScenarioLoader::parse($text);

        self::assertCount(1, $rows);
        self::assertSame('Room 301', $rows[0]->target);
    }

    /** @return array<string, array{string, string}> */
    public static function badFiles(): array
    {
        return [
            'empty'            => ['', 'empty'],
            'wrong header'     => ["time,type,target,value\n", 'header'],
            'three columns'    => [self::HEAD . "08:00,reading,AC-301\n", '4 columns'],
            'hour 24'          => [self::HEAD . "24:00,reading,AC-301,10\n", 'HH:MM'],
            'no leading zero'  => [self::HEAD . "8:00,reading,AC-301,10\n", 'HH:MM'],
            'out of order'     => [self::HEAD . "09:00,reading,AC-301,10\n08:00,reading,AC-301,10\n", 'time order'],
            'unknown type'     => [self::HEAD . "08:00,power,AC-301,10\n", 'occupancy, reading, carbon, solar, temperature, co2 or pm25'],
            'carbon target'    => [self::HEAD . "17:00,carbon,AC-301,680\n", 'target grid'],
            'solar target'     => [self::HEAD . "11:00,solar,grid,600\n", 'target sky'],
            'carbon too high'  => [self::HEAD . "17:00,carbon,grid,1501\n", 'at most 1500'],
            'solar too high'   => [self::HEAD . "11:00,solar,sky,1201\n", 'at most 1200'],
            'carbon as text'   => [self::HEAD . "17:00,carbon,grid,high\n", 'number'],
            'empty target'     => [self::HEAD . "08:00,reading,,10\n", 'target'],
            'negative value'   => [self::HEAD . "08:00,reading,AC-301,-5\n", 'number'],
            'text value'       => [self::HEAD . "08:00,reading,AC-301,abc\n", 'number'],
            'occupancy 2'      => [self::HEAD . "08:00,occupancy,Room 301,2\n", '0 or 1'],
            'reading too high' => [self::HEAD . "08:00,reading,AC-301,20001\n", 'at most'],
            'room too hot'     => [self::HEAD . "08:00,temperature,Room 301,61\n", 'temperature value must be at most 60'], // SCRUM-123
            'co2 too high'     => [self::HEAD . "08:00,co2,Room 301,10001\n", 'co2 value must be at most 10000'],
        ];
    }

    #[DataProvider('badFiles')]
    public function testRejectsBadFilesWithLineNumber(string $text, string $expected): void
    {
        $this->expectException(ScenarioException::class);
        $this->expectExceptionMessageMatches('/' . preg_quote($expected, '/') . '/');
        ScenarioLoader::parse($text);
    }

    public function testParsesRoomClimateRowsAndChecksTheirZones(): void
    {
        // SCRUM-123: temperature, co2 and pm25 rows name a zone.
        $rows = ScenarioLoader::parse(self::HEAD . "08:30,temperature,Room 301,27.5\n08:30,co2,Room 301,1250\n09:00,pm25,Lab 4,12.5\n");
        self::assertSame(['temperature', 'co2', 'pm25'], array_map(static fn ($r) => $r->type, $rows));
        self::assertSame([27.5, 1250.0, 12.5], array_map(static fn ($r) => $r->value, $rows));
        self::assertSame([], ScenarioLoader::unknownTargets($rows, ['Room 301', 'Lab 4'], []));
        self::assertSame(['Line 2: no zone named "Room 301"'], ScenarioLoader::unknownTargets(array_slice($rows, 0, 1), ['Lab 4'], []));
    }

    public function testParsesCarbonAndSolarRows(): void
    {
        $rows = ScenarioLoader::parse(self::HEAD . "11:00,solar,sky,620\n17:00,carbon,grid,680\n");

        self::assertSame([ScenarioRow::SOLAR, ScenarioRow::CARBON], [$rows[0]->type, $rows[1]->type]);
        self::assertSame(620.0, $rows[0]->value);
        self::assertSame(1020, $rows[1]->minute);
    }

    public function testLevelsAreTheLatestRowsAtOrBeforeTheMinute(): void
    {
        $rows = ScenarioLoader::parse(self::HEAD
            . "08:00,occupancy,Room 301,1\n11:00,solar,sky,620\n17:00,carbon,grid,680\n17:00,solar,sky,60\n20:00,carbon,grid,560\n");

        self::assertSame(['carbon' => null, 'solar' => null], ScenarioLoader::levelsAt($rows, 600), 'nothing set before 11:00');
        self::assertSame(['carbon' => null, 'solar' => 620.0], ScenarioLoader::levelsAt($rows, 660), 'a row holds from its own minute');
        self::assertSame(['carbon' => 680, 'solar' => 60.0], ScenarioLoader::levelsAt($rows, 1080));
        self::assertSame(['carbon' => 560, 'solar' => 60.0], ScenarioLoader::levelsAt($rows, 1439));
    }

    public function testLevelRowsAreNotCheckedAgainstZonesOrDevices(): void
    {
        $rows = ScenarioLoader::parse(self::HEAD . "11:00,solar,sky,620\n17:00,carbon,grid,680\n");

        self::assertSame([], ScenarioLoader::unknownTargets($rows, ['Room 301'], ['AC-301']));
    }

    public function testErrorNamesTheLine(): void
    {
        try {
            ScenarioLoader::parse(self::HEAD . "08:00,reading,AC-301,10\n08:05,reading,AC-301,x\n");
            self::fail('Expected ScenarioException');
        } catch (ScenarioException $e) {
            self::assertStringStartsWith('Line 3:', $e->getMessage());
        }
    }

    public function testDueBetweenNeverReturnsARowTwice(): void
    {
        $rows = ScenarioLoader::parse(self::HEAD
            . "00:00,occupancy,Lab 4,0\n08:30,occupancy,Lab 4,1\n08:30,reading,AC-Lab4,1900\n09:00,occupancy,Lab 4,0\n");

        $first = ScenarioLoader::dueBetween($rows, -1, 510);
        $second = ScenarioLoader::dueBetween($rows, 510, 540);

        self::assertCount(3, $first);
        self::assertCount(1, $second);
        self::assertSame(540, $second[0]->minute);
        self::assertSame([], ScenarioLoader::dueBetween($rows, 540, 1439));
    }

    public function testUnknownTargetsAreListed(): void
    {
        $rows = ScenarioLoader::parse(self::HEAD . "08:00,occupancy,Room 999,1\n08:00,reading,AC-301,10\n08:00,reading,Room 301,10\n");

        $problems = ScenarioLoader::unknownTargets($rows, ['Room 301'], ['AC-301']);

        self::assertSame([
            'Line 2: no zone named "Room 999"',
            'Line 4: no device named "Room 301"',
        ], $problems);
    }

    /** @return array<string, array{string}> */
    public static function unsafeNames(): array
    {
        return [
            'parent folder' => ['../.env'],
            'absolute path' => ['/etc/passwd'],
            'subfolder'     => ['sub/uiu.csv'],
            'not csv'       => ['fallback-external.json'],
            'upper case'    => ['UIU.csv'],
        ];
    }

    #[DataProvider('unsafeNames')]
    public function testLoadOnlyAcceptsPlainCsvNames(string $name): void
    {
        $this->expectException(ScenarioException::class);
        (new ScenarioLoader(dirname(__DIR__, 2) . '/scenarios'))->load($name);
    }

    public function testShippedUiuWeekdayScenarioIsValid(): void
    {
        $rows = (new ScenarioLoader(dirname(__DIR__, 2) . '/scenarios'))->load('uiu-weekday.csv');

        self::assertGreaterThan(40, count($rows));
        self::assertSame(0, $rows[0]->minute);
        // SCRUM-89: the evening peak is high carbon and midday is strong sun, so rules 1, 2 and 4 get their chance.
        self::assertSame('HIGH', \App\Services\DashboardService::carbonLevel(ScenarioLoader::levelsAt($rows, 18 * 60)['carbon']));
        self::assertSame('HIGH', \App\Services\DashboardService::solarLevel(ScenarioLoader::levelsAt($rows, 12 * 60)['solar']));
        self::assertSame('MEDIUM', \App\Services\DashboardService::carbonLevel(ScenarioLoader::levelsAt($rows, 9 * 60)['carbon']));
    }

    /** The charger is ON from midnight, so without a reading an empty bay would count its full 7 kW until a car comes. */
    #[DataProvider('daysWithACar')]
    public function testTheChargerDrawsNothingUntilACarComes(string $file): void
    {
        $readings = array_values(array_filter(
            (new ScenarioLoader(dirname(__DIR__, 2) . '/scenarios'))->load($file),
            static fn (object $row): bool => $row->type === 'reading' && $row->target === 'EV-Charger-1'
        ));

        self::assertSame([0, 0.0], [$readings[0]->minute, (float) $readings[0]->value]);
        self::assertGreaterThan(0, (float) $readings[1]->value, 'then the car charges');
    }

    /** @return array<string, array{string}> */
    public static function daysWithACar(): array
    {
        return ['weekday' => ['uiu-weekday.csv'], 'exam week' => ['uiu-exam-week.csv'], 'building' => ['uiu-building.csv']];
    }

    public function testShippedExamWeekScenarioKeepsItsWindows(): void
    {
        $rows = (new ScenarioLoader(dirname(__DIR__, 2) . '/scenarios'))->load('uiu-exam-week.csv');
        $carbon = static fn (int $h, int $m = 0): string => \App\Services\DashboardService::carbonLevel(ScenarioLoader::levelsAt($rows, $h * 60 + $m)['carbon']);

        // SCRUM-82: high carbon exactly from 18:00 to 21:00, solar as on the weekday.
        self::assertSame('MEDIUM', $carbon(17, 59));
        self::assertSame('HIGH', $carbon(18));
        self::assertSame('HIGH', $carbon(20, 59));
        self::assertSame('MEDIUM', $carbon(21));
        $weekday = (new ScenarioLoader(dirname(__DIR__, 2) . '/scenarios'))->load('uiu-weekday.csv');
        foreach ([0, 7, 10, 11, 12, 14, 17, 18] as $h) {
            self::assertSame(ScenarioLoader::levelsAt($weekday, $h * 60)['solar'], ScenarioLoader::levelsAt($rows, $h * 60)['solar'], "solar at $h:00");
        }
        self::assertSame(['Room 301' => [480, 1260], 'Room 302' => [480, 1260], 'Lab 4' => [480, 1320], 'Faculty Office' => [510, 1080], 'Parking EV Bay' => [1020, 1260]], self::busyWindows($rows));
    }

    public function testShippedHolidayScenarioKeepsItsWindows(): void
    {
        $rows = (new ScenarioLoader(dirname(__DIR__, 2) . '/scenarios'))->load('uiu-holiday.csv');
        $solar = static fn (int $h, int $m = 0): string => \App\Services\DashboardService::solarLevel(ScenarioLoader::levelsAt($rows, $h * 60 + $m)['solar']);

        // SCRUM-82: only the Faculty Office is used, strong sun exactly from 11:00 to 15:00.
        self::assertSame(['Faculty Office' => [600, 780]], self::busyWindows($rows));
        self::assertSame('MEDIUM', $solar(10, 59));
        self::assertSame('HIGH', $solar(11));
        self::assertSame('HIGH', $solar(14, 59));
        self::assertSame('MEDIUM', $solar(15));
        $drawing = [];
        foreach ($rows as $r) {
            if ($r->type === ScenarioRow::READING) {
                $drawing[$r->target] = $r->value; // last reading of the day per device
            }
        }
        self::assertSame(['Server Rack' => 1140.0, 'Network Switch' => 140.0, 'AC-Faculty' => 0.0, 'Lights-Faculty' => 0.0], $drawing);
    }

    /**
     * Minute each zone becomes occupied and minute it empties again, for zones used once a day.
     *
     * @param list<ScenarioRow> $rows
     * @return array<string, array{int, int}>
     */
    private static function busyWindows(array $rows): array
    {
        $windows = [];
        foreach ($rows as $r) {
            if ($r->type !== ScenarioRow::OCCUPANCY) {
                continue;
            }
            if ($r->value === 1.0) {
                $windows[$r->target] = [$r->minute, -1];
            } elseif (isset($windows[$r->target])) {
                $windows[$r->target][1] = $r->minute;
            }
        }
        return $windows;
    }
}
