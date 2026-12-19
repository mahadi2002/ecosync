<?php
declare(strict_types=1);

namespace App\Devices;

/**
 * The set-up wizard's estimate (SCRUM-112): what appliances use from their rated watts and the
 * hours a day someone says they run. kWh = watts x hours / 1000, so a 75 W fan for 8 hours a day is
 * 0.6 kWh a day. A month counts as 30 days. public/assets/js/setup.js does the same arithmetic in
 * kwhPerDay(), so the summary before saving and the answer after saving agree.
 */
final class EnergyEstimate
{
    public const DAYS_PER_MONTH = 30;

    /** kWh a day for $count appliances of $watts each, on for $hours a day. */
    public static function dailyKwh(int $watts, float $hours, int $count = 1): float
    {
        return $watts * $hours * $count / 1000;
    }

    public static function monthlyKwh(float $dailyKwh): float
    {
        return $dailyKwh * self::DAYS_PER_MONTH;
    }

    /**
     * Daily and monthly kWh and the monthly bill at the tariff, rounded for display.
     *
     * @return array{daily_kwh: float, monthly_kwh: float, monthly_bdt: float, tariff_bdt_per_kwh: float, days_per_month: int}
     */
    public static function summary(float $dailyKwh, float $tariffBdtPerKwh): array
    {
        $monthly = self::monthlyKwh($dailyKwh);
        return [
            'daily_kwh' => round($dailyKwh, 2),
            'monthly_kwh' => round($monthly, 1),
            'monthly_bdt' => round($monthly * $tariffBdtPerKwh),
            'tariff_bdt_per_kwh' => $tariffBdtPerKwh,
            'days_per_month' => self::DAYS_PER_MONTH,
        ];
    }
}
