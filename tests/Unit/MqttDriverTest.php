<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Devices\MqttDriver;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tests\Support\FakePublisher;

/** SCRUM-93: the MQTT driver maps a device state to one Tasmota-style command. */
final class MqttDriverTest extends TestCase
{
    /** @return array<string, array{string, string}> */
    public static function stateMap(): array
    {
        return ['ON' => ['ON', 'ON'], 'OFF' => ['OFF', 'OFF'], 'PAUSED is OFF' => ['PAUSED', 'OFF'], 'THROTTLED is ON' => ['THROTTLED', 'ON']];
    }

    #[DataProvider('stateMap')]
    public function testPublishesTheTopicForTheDevice(string $state, string $payload): void
    {
        $publisher = new FakePublisher();
        (new MqttDriver($publisher, static fn (int $id): bool => false))->apply(7, $state);
        self::assertSame([['cmnd/ecosync-7/POWER', $payload]], $publisher->calls);
    }

    public function testASafetyCriticalDeviceIsNeverSentOff(): void
    {
        $publisher = new FakePublisher();
        $driver = new MqttDriver($publisher, static fn (int $id): bool => true);
        $driver->apply(9, 'OFF');
        $driver->apply(9, 'PAUSED');
        self::assertSame([], $publisher->calls);
        $driver->apply(9, 'ON');
        self::assertSame([['cmnd/ecosync-9/POWER', 'ON']], $publisher->calls);
    }

    public function testAFailedPublishThrows(): void
    {
        $this->expectException(RuntimeException::class);
        (new MqttDriver(new FakePublisher(false), static fn (int $id): bool => false))->apply(7, 'ON');
    }

    public function testAnUnknownStateThrowsAndPublishesNothing(): void
    {
        $publisher = new FakePublisher();
        try {
            (new MqttDriver($publisher, static fn (int $id): bool => false))->apply(7, 'SETPOINT');
            self::fail('expected an exception');
        } catch (RuntimeException) {
            self::assertSame([], $publisher->calls);
        }
    }
}
