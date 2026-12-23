<?php
declare(strict_types=1);

// Creates or lists sensor keys from the command line (CR-001, SCRUM-99), for setting up a server.
//   php bin/sensor-key.php create device "AC-301"
//   php bin/sensor-key.php create zone "Room 301"
//   php bin/sensor-key.php create device "AC" --place=7     a place other than the UIU building, by its number
//   php bin/sensor-key.php list                             every key, with its place's number and name
// The key is printed once; only its hash is stored.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/../src/bootstrap.php';

use App\Database;
use App\Repositories\SensorRepository;
use App\Services\SensorService;

$sensors = new SensorRepository(Database::connection());
$service = new SensorService($sensors);
$command = $argv[1] ?? '';

try {
    if ($command === 'create' && in_array($argv[2] ?? '', ['device', 'zone'], true) && isset($argv[3])) {
        $place = preg_match('/^--place=([1-9]\d*)$/', $argv[4] ?? '', $m) === 1 ? (int) $m[1] : null;
        if (isset($argv[4]) && $place === null) {
            throw new InvalidArgumentException('The last argument must be --place=NUMBER');
        }
        $made = $service->createKey([$argv[2] => $argv[3]], $place ?? $sensors->defaultSiteId());
        echo "Key for {$made['kind']} {$made['target']} in place {$made['site_id']} (shown once, keep it secret):\n{$made['key']}\nMQTT topic: " . ($made['topic'] ?? 'none: the name has a /, + or # in it') . "\n";
        exit(0);
    }
    if ($command === 'list') {
        foreach ($service->listKeys() as $k) {
            printf("#%d %s %s in place %s (%s), created %s, last used %s%s\n", $k['id'], $k['kind'], $k['target'], $k['site_id'] ?? '-', $k['site_name'] ?? '-', $k['created_at'],
                $k['last_used_at'] ?? 'never', $k['revoked_at'] === null ? '' : ", revoked {$k['revoked_at']}");
        }
        exit(0);
    }
} catch (Throwable $e) {
    fwrite(STDERR, $e->getMessage() . "\n");
    exit(1);
}
fwrite(STDERR, "Usage: php bin/sensor-key.php create device|zone NAME [--place=ID] | list\n");
exit(2);
