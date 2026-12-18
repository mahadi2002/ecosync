<?php
declare(strict_types=1);

// Sets up the public demo account (CR-001, SCRUM-102): creates the DEMO_EMAIL user as an
// Admin/Operator if missing, and records the devices as they are now for the nightly reset.
// Run once on the server after seeding, and again whenever the floor's starting state changes.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/../src/bootstrap.php';

use App\Database;
use App\Repositories\UserRepository;
use App\Services\DemoAccountService;

$pdo = Database::connection();
try {
    $id = (new DemoAccountService(new UserRepository($pdo), $pdo))->setUp();
} catch (Throwable $e) {
    fwrite(STDERR, $e->getMessage() . "\n");
    exit(1);
}
echo 'Demo account #', $id, ' (', DemoAccountService::email(), ") ready; devices recorded for the nightly reset.\n";
