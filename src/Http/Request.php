<?php
declare(strict_types=1);

namespace App\Http;

use App\Exceptions\ValidationException;

final class Request
{
    public static function method(): string
    {
        return strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
    }

    /**
     * The JSON body as an array.
     *
     * @return array<string, mixed>
     */
    public static function json(): array
    {
        $data = json_decode((string) file_get_contents('php://input'), true);
        if (!is_array($data)) {
            throw new ValidationException('Send the data as a JSON object');
        }
        return $data;
    }

    /** A positive whole number from the query string, such as ?id=3. */
    public static function queryId(string $name = 'id'): int
    {
        $id = filter_var($_GET[$name] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($id === false) {
            throw new ValidationException("$name must be a positive number");
        }
        return $id;
    }
}
