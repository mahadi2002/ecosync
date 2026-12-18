<?php
declare(strict_types=1);

/**
 * Coverage gate for CI (SCRUM-80, NFR-06): fails when line coverage drops below the floor,
 * or when a class that must stay fully covered loses a line.
 *
 * Usage: php bin/coverage-gate.php build/clover.xml [minPercent=85]
 */

/** Classes whose every line must stay covered: the safety-critical core (NFR-03). */
const COVERAGE_FULL = ['src/Simulation/RuleEngine.php', 'src/Services/DeviceStateMachine.php'];

/**
 * @param list<string> $full repo-relative paths that must be at 100%
 * @return array{percent: float, problems: list<string>}
 */
function coverage_gate(string $cloverXml, float $minPercent, array $full = COVERAGE_FULL): array
{
    $xml = @simplexml_load_string($cloverXml);
    if ($xml === false) {
        return ['percent' => 0.0, 'problems' => ['clover.xml is not valid XML']];
    }
    $total = 0;
    $covered = 0;
    $seen = [];
    $problems = [];
    foreach ($xml->xpath('//file') ?: [] as $file) {
        $metrics = $file->metrics;
        $statements = (int) $metrics['statements'];
        $hit = (int) $metrics['coveredstatements'];
        $total += $statements;
        $covered += $hit;
        foreach ($full as $path) {
            if (str_ends_with(str_replace('\\', '/', (string) $file['name']), '/' . $path)) {
                $seen[$path] = true;
                if ($hit < $statements) {
                    $problems[] = sprintf('%s: %d of %d lines covered, must be all', $path, $hit, $statements);
                }
            }
        }
    }
    foreach ($full as $path) {
        if (!isset($seen[$path])) {
            $problems[] = "$path is missing from the coverage report";
        }
    }
    $percent = $total === 0 ? 0.0 : round(100 * $covered / $total, 2);
    if ($percent < $minPercent) {
        $problems[] = sprintf('line coverage %.2f%% is below %.2f%%', $percent, $minPercent);
    }
    return ['percent' => $percent, 'problems' => $problems];
}

if (PHP_SAPI === 'cli' && isset($argv[0]) && realpath($argv[0]) === __FILE__) {
    $file = $argv[1] ?? 'build/clover.xml';
    $min = (float) ($argv[2] ?? 85);
    $xml = is_file($file) ? (string) file_get_contents($file) : '';
    $result = $xml === '' ? ['percent' => 0.0, 'problems' => ["$file not found"]] : coverage_gate($xml, $min);
    printf("Line coverage: %.2f%% (floor %.2f%%)\n", $result['percent'], $min);
    foreach ($result['problems'] as $problem) {
        fwrite(STDERR, "FAIL $problem\n");
    }
    exit($result['problems'] === [] ? 0 : 1);
}
