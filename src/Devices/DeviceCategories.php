<?php
declare(strict_types=1);

namespace App\Devices;

/**
 * Every device category (SCRUM-111). Must match the devices.category ENUM in schema.sql.
 * The rules act on a category by name (LIGHTS_OFF on LIGHTING, the AC rules on HVAC, the EV
 * rules on EV_CHARGER), so the household categories added in SCRUM-111 are left alone by them.
 */
final class DeviceCategories
{
    public const ALL = [
        'HVAC', 'LIGHTING', 'EV_CHARGER', 'IT_LOAD',
        'FAN', 'REFRIGERATION', 'ENTERTAINMENT', 'KITCHEN', 'WATER_PUMP', 'OTHER',
        'HEATER', // SCRUM-123: comfort rules switch it on in a cold occupied room
    ];

    public static function isKnown(string $category): bool
    {
        return in_array($category, self::ALL, true);
    }
}
