<?php
declare(strict_types=1);

namespace App\Repositories;

use PDO;

/** SQL of savings_certificates. */
final class CertificateRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @return array{code: string, payload: string, signature: string}|null */
    public function ofRun(int $runId): ?array
    {
        return $this->one('savings_run_id = ?', $runId);
    }

    /** @return array{code: string, payload: string, signature: string}|null */
    public function byCode(string $code): ?array
    {
        return $this->one('code = ?', $code);
    }

    /** Two clicks at once: the second finds the run taken and changes nothing. */
    public function add(string $code, int $runId, string $payload, string $signature, int $userId): void
    {
        $this->pdo->prepare('INSERT IGNORE INTO savings_certificates (code, savings_run_id, payload, signature, issued_by) VALUES (?, ?, ?, ?, ?)')
            ->execute([$code, $runId, $payload, $signature, $userId]);
    }

    /** @return array{code: string, payload: string, signature: string}|null */
    private function one(string $where, int|string $value): ?array
    {
        $stmt = $this->pdo->prepare("SELECT code, payload, signature FROM savings_certificates WHERE $where");
        $stmt->execute([$value]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? ['code' => (string) $row['code'], 'payload' => (string) $row['payload'], 'signature' => (string) $row['signature']] : null;
    }
}
