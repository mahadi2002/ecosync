<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Devices\EnergyEstimate;
use PHPUnit\Framework\TestCase;

/**
 * SCRUM-112: the wizard's summary (public/assets/js/estimate.js) and the server's answer
 * (EnergyEstimate) do the same arithmetic. Needs Node.js on the PATH; skipped without it.
 */
final class EstimateJsTest extends TestCase
{
    public function testTheBrowserAndTheServerAgree(): void
    {
        $node = trim((string) shell_exec(PHP_OS_FAMILY === 'Windows' ? 'where node 2>NUL' : 'command -v node 2>/dev/null'));
        if ($node === '') {
            self::markTestSkipped('Node.js is not installed');
        }
        $file = dirname(__DIR__, 2) . '/public/assets/js/estimate.js';
        $script = 'const E = require(' . json_encode($file) . ');'
            . 'console.log(JSON.stringify([E.kwhPerDay(75, 8), E.kwhPerDay(75, 8, 2), E.round(E.monthlyKwh(0.6), 1), E.wattsFromAmps(0.7), E.DAYS_PER_MONTH]));';
        // From a file: on Windows escapeshellarg() drops the quotes inside the script.
        $run = sys_get_temp_dir() . '/ecosync-estimate-' . bin2hex(random_bytes(4)) . '.js';
        file_put_contents($run, $script);
        $out = shell_exec('node ' . escapeshellarg($run));
        unlink($run);
        self::assertIsString($out);
        [$fan, $twoFans, $month, $amps, $days] = json_decode($out, true, 4, JSON_THROW_ON_ERROR);

        self::assertEqualsWithDelta(0.6, $fan, 1e-9, 'a 75 W fan for 8 hours is 0.6 kWh a day');
        self::assertEqualsWithDelta(EnergyEstimate::dailyKwh(75, 8, 2), $twoFans, 1e-9);
        self::assertEqualsWithDelta(EnergyEstimate::monthlyKwh(0.6), $month, 1e-9);
        self::assertSame(154, $amps, '220 x 0.7 A');
        self::assertSame(EnergyEstimate::DAYS_PER_MONTH, $days);
    }
}
