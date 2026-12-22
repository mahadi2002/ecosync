<?php
declare(strict_types=1);

// Makes an existing ACTIVE User account the owner of a Space (CR-002). Run once on the server after the UIU
// account has signed up and been approved, to make it the owner of the UIU campus site (id 1, the default) and so
// the building operator: the simulation clock, rules, sensor keys and the savings run become its controls.
//   php bin/assign-space-owner.php <email> [site_id=1] [--replace]
// Refuses the Super Admin, Admins, the demo account and accounts that are not active. Safe to run twice. A site
// that already has another owner keeps it unless --replace is given.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/../src/bootstrap.php';

use App\Database;
use App\Services\SpaceOwnerService;

$args = array_slice($argv, 1);
$replace = in_array('--replace', $args, true);
$args = array_values(array_filter($args, static fn (string $a): bool => $a !== '--replace'));
$email = $args[0] ?? '';
$siteId = isset($args[1]) ? filter_var($args[1], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) : 1;
if ($email === '' || $siteId === false || count($args) > 2) {
    fwrite(STDERR, "Usage: php bin/assign-space-owner.php <email> [site_id=1] [--replace]\n");
    exit(2);
}
try {
    echo (new SpaceOwnerService(Database::connection()))->assign($email, $siteId, $replace), "\n";
} catch (Throwable $e) {
    fwrite(STDERR, $e->getMessage() . "\n");
    exit(1);
}
