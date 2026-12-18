<?php
declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__, 2) . '/bin/coverage-gate.php';

/** SCRUM-80: the CI coverage gate. */
final class CoverageGateTest extends TestCase
{
    private static function clover(array $files): string
    {
        $xml = '<?xml version="1.0"?><coverage><project>';
        foreach ($files as $name => [$statements, $covered]) {
            $xml .= "<file name=\"/repo/$name\"><metrics statements=\"$statements\" coveredstatements=\"$covered\"/></file>";
        }
        return $xml . '</project></coverage>';
    }

    private const CORE = ['src/Simulation/RuleEngine.php' => [10, 10], 'src/Services/DeviceStateMachine.php' => [5, 5]];

    public function testPassesAtOrAboveTheFloorWithTheCoreFullyCovered(): void
    {
        $result = \coverage_gate(self::clover(self::CORE + ['src/A.php' => [85, 70]]), 85.0);

        self::assertSame(85.0, $result['percent']);
        self::assertSame([], $result['problems']);
    }

    public function testFailsBelowTheFloor(): void
    {
        $result = \coverage_gate(self::clover(self::CORE + ['src/A.php' => [85, 69]]), 85.0);

        self::assertSame(84.0, $result['percent']);
        self::assertSame(['line coverage 84.00% is below 85.00%'], $result['problems']);
    }

    public function testFailsWhenTheRuleEngineLosesOneLine(): void
    {
        $files = ['src/Simulation/RuleEngine.php' => [10, 9]] + self::CORE + ['src/A.php' => [100, 100]];

        $result = \coverage_gate(self::clover($files), 85.0);

        self::assertSame(['src/Simulation/RuleEngine.php: 9 of 10 lines covered, must be all'], $result['problems']);
    }

    public function testFailsWhenACoreFileIsMissingOrTheXmlIsBroken(): void
    {
        self::assertContains('src/Services/DeviceStateMachine.php is missing from the coverage report',
            \coverage_gate(self::clover(['src/Simulation/RuleEngine.php' => [1, 1]]), 0.0)['problems']);
        self::assertSame(['clover.xml is not valid XML'], \coverage_gate('<nope', 85.0)['problems']);
    }
}
