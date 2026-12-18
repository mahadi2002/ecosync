<?php
declare(strict_types=1);

namespace App\Devices;

use InvalidArgumentException;

/**
 * Publishes with the mosquitto_pub command line tool (free, from the mosquitto-clients package).
 * No shell is involved: proc_open gets an argument array. The only variable parts are a host and
 * port that are validated, a topic built from an integer, and a payload from a fixed allowlist.
 * Not done here: broker login and TLS (see docs/real-devices.md).
 */
final class MosquittoPublisher implements Publisher
{
    private const PAYLOADS = ['ON', 'OFF'];

    public function __construct(
        private readonly string $binary,
        private readonly string $host,
        private readonly int $port,
        private readonly float $timeoutSeconds = 3.0,
    ) {
    }

    public function publish(string $topic, string $payload): bool
    {
        try {
            $argv = $this->argv($topic, $payload);
        } catch (InvalidArgumentException) {
            return false; // nothing is run for an invalid target
        }
        $pipes = [];
        $process = @proc_open($argv, [0 => ['file', '/dev/null', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes);
        if (!is_resource($process)) {
            return false; // binary missing or not executable
        }
        $deadline = microtime(true) + $this->timeoutSeconds;
        $exit = -1;
        while (true) {
            $status = proc_get_status($process);
            if (!$status['running']) {
                $exit = $status['exitcode'];
                break;
            }
            if (microtime(true) >= $deadline) {
                proc_terminate($process, 9);
                break;
            }
            usleep(10000);
        }
        proc_close($process);
        return $exit === 0;
    }

    /**
     * @return list<string> the command and its arguments
     * @throws InvalidArgumentException for a bad host, port, topic or payload
     */
    public function argv(string $topic, string $payload): array
    {
        if (preg_match('/^[A-Za-z0-9.-]{1,253}$/', $this->host) !== 1 || $this->host[0] === '-') {
            throw new InvalidArgumentException('Invalid MQTT host');
        }
        if ($this->port < 1 || $this->port > 65535) {
            throw new InvalidArgumentException('Invalid MQTT port');
        }
        if (preg_match('#^cmnd/ecosync-[0-9]+/POWER$#', $topic) !== 1) {
            throw new InvalidArgumentException('Invalid MQTT topic');
        }
        if (!in_array($payload, self::PAYLOADS, true)) {
            throw new InvalidArgumentException('Invalid MQTT payload');
        }
        return [$this->binary, '-h', $this->host, '-p', (string) $this->port, '-q', '1', '-t', $topic, '-m', $payload];
    }
}
