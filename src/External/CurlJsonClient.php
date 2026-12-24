<?php
declare(strict_types=1);

namespace App\External;

/**
 * JsonClient on PHP's curl extension (on by default in XAMPP).
 * TLS certificates are always verified. If XAMPP reports "SSL certificate problem",
 * set curl.cainfo in php.ini (see README), never turn verification off.
 */
final class CurlJsonClient implements JsonClient
{
    public function get(string $url, array $headers = [], int $timeoutSeconds = 5): array
    {
        if (!function_exists('curl_init')) {
            throw new ExternalFetchException('The PHP curl extension is not enabled');
        }
        $lines = [];
        foreach ($headers as $name => $value) {
            $lines[] = $name . ': ' . $value;
        }
        $handle = curl_init($url);
        curl_setopt_array($handle, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => $lines,
            CURLOPT_CONNECTTIMEOUT => min(3, max(1, $timeoutSeconds - 1)),
            CURLOPT_TIMEOUT => $timeoutSeconds,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_USERAGENT => 'EcoSync/1.0 (university project)',
        ]);
        $body = curl_exec($handle);
        $error = curl_error($handle);
        $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        curl_close($handle);

        if ($body === false) {
            throw new ExternalFetchException('Request failed: ' . $error);
        }
        if ($status !== 200) {
            throw new ExternalFetchException('HTTP ' . $status);
        }
        $data = json_decode((string) $body, true);
        if (!is_array($data)) {
            throw new ExternalFetchException('The answer was not JSON');
        }
        return $data;
    }
}
