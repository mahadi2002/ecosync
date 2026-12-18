<?php
declare(strict_types=1);

// Creates or lists sensor keys from the command line (CR-001, SCRUM-99), for setting up a server.
//   php bin/sensor-key.php create device "AC-301"
//   php bin/sensor-key.php create zone "Room 301"
//   php bin/sensor-key.php list
// The key is printed once; only its hash is stored.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/../src/bootstrap.php';

use App\Database;
use App\Repositories\SensorRepository;
use App\Services\SensorService;

$service = new SensorService(new SensorRepository(Database::connection()));
$command = $argv[1] ?? '';

try {
    if ($command === 'create' && in_array($argv[2] ?? '', ['device', 'zone'], true) && isset($argv[3])) {
        $made = $service->createKey([$argv[2] => $argv[3]]);
        echo "Key for {$made['kind']} {$made['target']} (shown once, keep it secret):\n{$made['key']}\n";
        exit(0);
    }
    if ($command === 'list') {
        foreach ($service->listKeys() as $k) {
            printf("#%d %s %s, created %s, last used %s%s\n", $k['id'], $k['kind'], $k['target'], $k['created_at'],
                $k['last_used_at'] ?? 'never', $k['revoked_at'] === null ? '' : ", revoked {$k['revoked_at']}");
        }
        exit(0);
    }
} catch (Throwable $e) {
    fwrite(STDERR, $e->getMessage() . "\n");
    exit(1);
}
fwrite(STDERR, "Usage: php bin/sensor-key.php create device|zone NAME | list\n");
exit(2);
