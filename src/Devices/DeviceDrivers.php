<?php
declare(strict_types=1);

namespace App\Devices;

use App\Env;
use App\Repositories\AlertRepository;
use App\Repositories\DeviceDriverRepository;
use App\Repositories\SettingsRepository;
use App\Repositories\StateChangeListener;
use App\Services\AlertService;
use PDO;

/** Builds the driver wiring for the API files (the publisher is replaceable for tests). */
final class DeviceDrivers
{
    public static function resolver(PDO $pdo, ?Publisher $publisher = null): DriverResolver
    {
        $devices = new DeviceDriverRepository($pdo);
        $publisher ??= new MosquittoPublisher(
            'mosquitto_pub',
            Env::get('MQTT_HOST', '127.0.0.1'),
            (int) Env::get('MQTT_PORT', '1883'),
        );
        return new DriverResolver(['mqtt' => new MqttDriver($publisher, $devices->isSafetyCritical(...))]);
    }

    public static function listener(PDO $pdo, ?Publisher $publisher = null): StateChangeListener
    {
        return new DriverDispatcher(
            new DeviceDriverRepository($pdo),
            self::resolver($pdo, $publisher),
            new AlertService(new AlertRepository($pdo), new SettingsRepository($pdo)),
        );
    }
}
