<?php
declare(strict_types=1);

namespace Tests\Support;

use App\Devices\Publisher;

/** Records every publish instead of talking to a broker. */
final class FakePublisher implements Publisher
{
    /** @var list<array{string, string}> topic, payload */
    public array $calls = [];

    public function __construct(private readonly bool $succeeds = true)
    {
    }

    public function publish(string $topic, string $payload): bool
    {
        $this->calls[] = [$topic, $payload];
        return $this->succeeds;
    }
}
