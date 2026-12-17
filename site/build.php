<?php

declare(strict_types=1);

// Usage: php site/build.php [--root=<repo root>] [--out=<dir>]
require_once __DIR__ . '/SiteBuilder.php';

$root = dirname(__DIR__);
$out = null;
foreach (array_slice($argv, 1) as $arg) {
    if (str_starts_with($arg, '--root=')) {
        $root = substr($arg, 7);
    } elseif (str_starts_with($arg, '--out=')) {
        $out = substr($arg, 6);
    } else {
        fwrite(STDERR, "unknown argument: $arg\n");
        exit(1);
    }
}
$out ??= rtrim($root, '/') . '/site/dist';

$autoload = $root . '/vendor/autoload.php';
if (!is_file($autoload)) {
    $autoload = dirname(__DIR__) . '/vendor/autoload.php';
}
if (!is_file($autoload)) {
    fwrite(STDERR, "vendor/autoload.php is missing: run composer install\n");
    exit(1);
}
require $autoload;

$errors = (new SiteBuilder($root, $out))->build();
foreach ($errors as $e) {
    fwrite(STDERR, $e . "\n");
}
if ($errors !== []) {
    exit(1);
}
echo "site built: $out\n";
