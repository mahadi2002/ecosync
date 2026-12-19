<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Devices\RatedWatts;
use PHPUnit\Framework\TestCase;

/** SCRUM-111: a label that shows only amps gives about 220 x A watts. */
final class RatedWattsTest extends TestCase
{
    public function testAmpsAreTurnedIntoWattsAt220Volts(): void
    {
        self::assertSame(110, RatedWatts::fromAmps(0.5));
        self::assertSame(220, RatedWatts::fromAmps(1));
        self::assertSame(1540, RatedWatts::fromAmps(7));
        self::assertSame(29, RatedWatts::fromAmps(0.13), '28.6 W rounds to 29');
        self::assertSame(0, RatedWatts::fromAmps(0.001), 'too small to be a device');
    }
}
