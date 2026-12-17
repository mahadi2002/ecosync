<?php
declare(strict_types=1);

namespace App\Simulation;

/**
 * Reads 24-hour scenario files from scenarios/ (SCRUM-30, FR-12, FR-13).
 *
 * Format, header included:
 *   sim_time,type,target,value
 *   08:30,occupancy,Room 301,1
 *   08:30,reading,AC-301,1450
 *
 * Rows must be in time order. A reading is what the device draws while it is ON;
 * whether it is ON is decided by the rules and manual switches, not by the file.
 *
 * Only a plain file name such as "uiu-weekday.csv" is accepted, so a scenarios.csv_path
 * value can never point outside the scenarios folder.
 */
final class ScenarioLoader
{
    public const HEADER = ['sim_time', 'type', 'target', 'value'];
    public const MAX_BYTES = 1_048_576;
    public const MAX_ROWS = 10_000;
    public const MAX_WATTS = 20_000;

    public function __construct(private readonly string $scenarioDir)
    {
    }

    /** @return list<ScenarioRow> */
    public function load(string $fileName): array
    {
        if (preg_match('/^[a-z0-9][a-z0-9-]{0,60}\.csv$/', $fileName) !== 1) {
            throw new ScenarioException('Scenario file name must look like uiu-weekday.csv');
        }
        $path = rtrim($this->scenarioDir, '/\\') . DIRECTORY_SEPARATOR . $fileName;
        if (!is_file($path)) {
            throw new ScenarioException("Scenario file not found: $fileName");
        }
        $size = filesize($path);
        if ($size === false || $size > self::MAX_BYTES) {
            throw new ScenarioException("Scenario file is larger than 1 MB: $fileName");
        }
        $text = file_get_contents($path);
        if ($text === false) {
            throw new ScenarioException("Scenario file can't be read: $fileName");
        }
        return self::parse($text);
    }

    /** @return list<ScenarioRow> */
    public static function parse(string $text): array
    {
        if (str_starts_with($text, "\xEF\xBB\xBF")) {
            $text = substr($text, 3); // Excel adds a UTF-8 BOM
        }
        $lines = preg_split('/\r\n|\n|\r/', $text);
        $rows = [];
        $headerSeen = false;
        $lastMinute = -1;

        foreach ($lines as $i => $raw) {
            $lineNo = $i + 1;
            if (trim($raw) === '') {
                continue;
            }
            $cells = array_map('trim', str_getcsv($raw, ',', '"', ''));
            if (!$headerSeen) {
                if (array_map('strtolower', $cells) !== self::HEADER) {
                    throw new ScenarioException('Line 1: header must be sim_time,type,target,value');
                }
                $headerSeen = true;
                continue;
            }
            if (count($cells) !== 4) {
                throw new ScenarioException("Line $lineNo: expected 4 columns, found " . count($cells));
            }
            [$time, $type, $target, $value] = $cells;

            if (preg_match('/^([01]\d|2[0-3]):([0-5]\d)$/', $time, $m) !== 1) {
                throw new ScenarioException("Line $lineNo: time must be HH:MM between 00:00 and 23:59");
            }
            $minute = (int) $m[1] * 60 + (int) $m[2];
            if ($minute < $lastMinute) {
                throw new ScenarioException("Line $lineNo: rows must be in time order ($time comes after an earlier row)");
            }
            if ($type !== ScenarioRow::OCCUPANCY && $type !== ScenarioRow::READING) {
                throw new ScenarioException("Line $lineNo: type must be occupancy or reading");
            }
            if ($target === '' || mb_strlen($target) > 100) {
                throw new ScenarioException("Line $lineNo: target must be a zone or device name of 1 to 100 characters");
            }
            if (preg_match('/^\d+(\.\d+)?$/', $value) !== 1) {
                throw new ScenarioException("Line $lineNo: value must be a number of 0 or more");
            }
            $number = (float) $value;
            if ($type === ScenarioRow::OCCUPANCY && $value !== '0' && $value !== '1') {
                throw new ScenarioException("Line $lineNo: occupancy value must be 0 or 1");
            }
            if ($type === ScenarioRow::READING && $number > self::MAX_WATTS) {
                throw new ScenarioException("Line $lineNo: reading must be at most " . self::MAX_WATTS . ' W');
            }
            if (count($rows) >= self::MAX_ROWS) {
                throw new ScenarioException('Scenario has more than ' . self::MAX_ROWS . ' rows');
            }
            $rows[] = new ScenarioRow($minute, $type, $target, $number, $lineNo);
            $lastMinute = $minute;
        }
        if (!$headerSeen) {
            throw new ScenarioException('Scenario file is empty');
        }
        return $rows;
    }

    /**
     * Rows whose time is after $fromMinute and at or before $toMinute, so two ticks
     * never apply the same row. Use $fromMinute = -1 to include 00:00.
     *
     * @param list<ScenarioRow> $rows
     * @return list<ScenarioRow>
     */
    public static function dueBetween(array $rows, int $fromMinute, int $toMinute): array
    {
        return array_values(array_filter(
            $rows,
            static fn (ScenarioRow $r): bool => $r->minute > $fromMinute && $r->minute <= $toMinute
        ));
    }

    /**
     * Targets that match no zone (occupancy rows) or no device (reading rows).
     *
     * @param list<ScenarioRow> $rows
     * @param list<string> $zoneNames
     * @param list<string> $deviceNames
     * @return list<string> messages, empty when every target exists
     */
    public static function unknownTargets(array $rows, array $zoneNames, array $deviceNames): array
    {
        $zones = array_flip($zoneNames);
        $devices = array_flip($deviceNames);
        $problems = [];
        foreach ($rows as $r) {
            $known = $r->type === ScenarioRow::OCCUPANCY ? isset($zones[$r->target]) : isset($devices[$r->target]);
            if (!$known) {
                $kind = $r->type === ScenarioRow::OCCUPANCY ? 'zone' : 'device';
                $problems[] = "Line {$r->line}: no $kind named \"{$r->target}\"";
            }
        }
        return $problems;
    }
}
