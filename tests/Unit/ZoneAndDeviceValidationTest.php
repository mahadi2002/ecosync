<?php
declare(strict_types=1);

require __DIR__ . '/../../src/bootstrap.php';

use App\Exceptions\ConflictException;
use App\Exceptions\ValidationException;
use App\Models\User;
use App\Repositories\DeviceRepository;
use App\Repositories\ZoneRepository;
use App\Services\DeviceService;
use App\Services\ZoneService;

$failures = [];

$assertThrows = static function (string $expectedClass, callable $fn, string $label) use (&$failures): void {
    try {
        $fn();
        $failures[] = "FAIL: Expected {$expectedClass} for [{$label}], but no exception was thrown.";
    } catch (Throwable $e) {
        if (!$e instanceof $expectedClass) {
            $actualClass = $e::class;
            $failures[] = "FAIL: Expected {$expectedClass} for [{$label}], got {$actualClass}: {$e->getMessage()}";
        }
    }
};

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

$pdo->exec('
    CREATE TABLE zones (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        name TEXT NOT NULL UNIQUE,
        floor INTEGER NOT NULL,
        type TEXT NOT NULL,
        description TEXT NOT NULL DEFAULT "",
        occupied INTEGER NOT NULL DEFAULT 0,
        last_occupied_at TEXT NULL,
        qr_token TEXT NOT NULL,
        created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
    );
');

$pdo->exec('
    CREATE TABLE devices (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        zone_id INTEGER NOT NULL,
        name TEXT NOT NULL,
        category TEXT NOT NULL,
        rated_watt INTEGER NOT NULL,
        priority TEXT NOT NULL DEFAULT "LOW",
        safety_critical INTEGER NOT NULL DEFAULT 0,
        state TEXT NOT NULL DEFAULT "OFF",
        override_until TEXT NULL,
        active_hours REAL NOT NULL DEFAULT 0,
        energy_kwh REAL NOT NULL DEFAULT 0,
        created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
    );
');

$pdo->exec("INSERT INTO zones (id, name, floor, type, description, qr_token) VALUES (5, 'Room 303', 3, 'CLASSROOM', 'Test room', 'token303')");
$pdo->exec("INSERT INTO devices (id, zone_id, name, category, rated_watt, priority, safety_critical, state) VALUES (1, 5, 'AC-303', 'HVAC', 1500, 'LOW', 0, 'OFF')");

// 1. Zone delete block when zone still has devices
$zoneService = new ZoneService(new ZoneRepository($pdo));
$assertThrows(
    ConflictException::class,
    static fn () => $zoneService->delete(5),
    'ZoneService::delete blocks deleting zone with devices'
);

// 2. rated_watt validation
$deviceService = new DeviceService(new DeviceRepository($pdo));
$actor = new User(
    1,
    'Super Admin',
    'admin@example.com',
    'hashed-password',
    User::SUPER_ADMIN,
    User::ACTIVE,
    '2026-12-17 00:00:00'
);

$baseDeviceInput = [
    'zone_id' => 5,
    'name' => 'Test AC',
    'category' => 'HVAC',
    'priority' => 'LOW',
];

foreach ([0, -5, 20001, 'abc', 12.5] as $invalidWatt) {
    $assertThrows(
        ValidationException::class,
        static fn () => $deviceService->create($baseDeviceInput + ['rated_watt' => $invalidWatt], $actor),
        'DeviceService::create rejects rated_watt=' . var_export($invalidWatt, true)
    );
}

foreach ([1, 1500, 20000] as $validWatt) {
    $created = $deviceService->create($baseDeviceInput + ['rated_watt' => $validWatt], $actor);
    if (!is_array($created) || (int) ($created['id'] ?? 0) <= 0) {
        $failures[] = "FAIL: Expected valid rated_watt={$validWatt} to pass validation.";
    }
}

if ($failures !== []) {
    foreach ($failures as $failure) {
        fwrite(STDERR, $failure . PHP_EOL);
    }
    exit(1);
}

echo "OK: Zone delete block and rated_watt validation unit tests passed." . PHP_EOL;
