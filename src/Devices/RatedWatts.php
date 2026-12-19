<?php
declare(strict_types=1);

namespace App\Devices;

/**
 * Where a device's rated_watt came from (SCRUM-111). Most labels print watts (W). Some print only
 * amps (A); on Bangladesh's 220 V mains that is about 220 x A watts, an estimate that is rough for
 * motors (fans, pumps, fridges), whose power factor is below 1.
 */
final class RatedWatts
{
    public const VOLTS = 220;
    public const MIN = 1;
    public const MAX = 20000;
    public const LABEL = 'LABEL';
    public const AMPS_ESTIMATE = 'AMPS_ESTIMATE';
    /** The appliance catalogue's typical value, used when neither watts nor amps were given. */
    public const TYPICAL = 'TYPICAL';

    /** Watts for a label that shows only amps, rounded to a whole watt. */
    public static function fromAmps(float $amps): int
    {
        return (int) round(self::VOLTS * $amps);
    }
}
