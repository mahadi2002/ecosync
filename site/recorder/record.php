<?php

declare(strict_types=1);

// Usage: TEST_DB_USER=... TEST_DB_PASS=... [TEST_DB_NAME=ecosync_test_recorder] php site/recorder/record.php --out=<dir>
// Rebuilds the throwaway database, records the demo day and writes timeline.json, refusals.json, checkin.json.

require __DIR__ . '/../../vendor/autoload.php';
require __DIR__ . '/Recorder.php';

date_default_timezone_set('Asia/Dhaka');

$out = null;
foreach (array_slice($argv, 1) as $arg) {
    if (str_starts_with($arg, '--out=')) {
        $out = substr($arg, 6);
    }
}
if ($out === null || $out === '') {
    fwrite(STDERR, "Usage: php site/recorder/record.php --out=<dir>\n");
    exit(2);
}

try {
    $recorder = new Site\Recorder\Recorder(
        getenv('TEST_DB_NAME') ?: 'ecosync_test_recorder',
        (string) getenv('TEST_DB_USER'),
        (string) getenv('TEST_DB_PASS'),
        getenv('TEST_DB_HOST') ?: '127.0.0.1',
        (int) (getenv('TEST_DB_PORT') ?: 3306),
    );
    $recorder->record($out);
} catch (Throwable $e) {
    fwrite(STDERR, 'record.php: ' . $e->getMessage() . "\n");
    exit(1);
}
echo "Recorded to $out\n";
