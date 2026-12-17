<?php
declare(strict_types=1);

namespace App\External;

/** GETs a URL and decodes the JSON answer. Tests swap in a fake. */
interface JsonClient
{
    /**
     * @param array<string, string> $headers header name => value
     * @return array<mixed>
     * @throws ExternalFetchException
     */
    public function get(string $url, array $headers = [], int $timeoutSeconds = 5): array;
}
