<?php

declare(strict_types=1);

// Usage: php site/recorder/progress.php [--input=<saved pulls JSON>] [--out=<progress.json>] [--repo=owner/name]
// Runs in CI only (needs GITHUB_TOKEN for private repos). The token is never printed.
require_once __DIR__ . '/ProgressRecorder.php';

$root = dirname(__DIR__, 2);
$input = null;
$out = $root . '/progress.json';
$repo = 'mahadi2002/ecosync';
foreach (array_slice($argv, 1) as $arg) {
    if (str_starts_with($arg, '--input=')) {
        $input = substr($arg, 8);
    } elseif (str_starts_with($arg, '--out=')) {
        $out = substr($arg, 6);
    } elseif (str_starts_with($arg, '--repo=')) {
        $repo = substr($arg, 7);
    } else {
        fwrite(STDERR, "unknown argument: $arg\n");
        exit(1);
    }
}

/** @return list<mixed> one decoded page; throws with the status only, never the headers */
function progressHttpGetJson(string $url, array $headers): array
{
    $context = stream_context_create(['http' => [
        'method' => 'GET',
        'header' => implode("\r\n", $headers),
        'timeout' => 20,
        'ignore_errors' => true,
    ]]);
    $body = @file_get_contents($url, false, $context);
    $status = 0;
    foreach ((function_exists('http_get_last_response_headers') ? http_get_last_response_headers() : ($http_response_header ?? null)) ?? [] as $line) {
        if (preg_match('~^HTTP/\S+ (\d{3})~', $line, $m) === 1) {
            $status = (int) $m[1];
        }
    }
    if ($body === false || $status !== 200) {
        throw new RuntimeException("GitHub API request failed (HTTP $status)");
    }
    $data = json_decode($body, true);
    if (!is_array($data)) {
        throw new RuntimeException('GitHub API returned invalid JSON');
    }
    return $data;
}

try {
    if ($input !== null) {
        if (!is_file($input)) {
            throw new RuntimeException("--input file not found: $input");
        }
        $pulls = json_decode((string) file_get_contents($input), true);
        if (!is_array($pulls)) {
            throw new RuntimeException('--input is not a JSON list of pull requests');
        }
    } else {
        $token = getenv('GITHUB_TOKEN');
        $pulls = ProgressRecorder::fetchClosedPulls($repo, $token === false ? null : $token, 'progressHttpGetJson');
    }
    $data = ProgressRecorder::summarize($pulls, gmdate('Y-m-d\TH:i:s\Z'));
    $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
    if (file_put_contents($out, $json) === false) {
        throw new RuntimeException("could not write $out");
    }
    echo 'progress: ' . count($data['tickets']) . ' ticket(s), ' . $data['other_count'] . " other merge(s) -> $out\n";
} catch (Throwable $e) {
    fwrite(STDERR, 'progress: ' . $e->getMessage() . "\n");
    exit(1);
}
