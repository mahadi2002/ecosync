<?php
declare(strict_types=1);

namespace App\Repositories;

use PDO;

/** The authenticator-app key of a manager (encrypted, on the users row) and the recovery codes (hashes only). */
final class SignInCodeRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @return array{secret: ?string, last_step: int} */
    public function find(int $userId): array
    {
        $stmt = $this->pdo->prepare('SELECT totp_secret, totp_last_step FROM users WHERE id = ?');
        $stmt->execute([$userId]);
        $row = $stmt->fetch() ?: [];
        return ['secret' => $row['totp_secret'] ?? null, 'last_step' => (int) ($row['totp_last_step'] ?? 0)];
    }

    /** Also ends every open session of the account: they were opened without a code. False when it is on already. */
    public function turnOn(int $userId, string $sealedSecret, int $step): bool
    {
        $stmt = $this->pdo->prepare('UPDATE users SET totp_secret = ?, totp_last_step = ?, session_version = session_version + 1 WHERE id = ? AND totp_secret IS NULL');
        $stmt->execute([$sealedSecret, $step, $userId]);
        return $stmt->rowCount() === 1;
    }

    /** False when it was off already. */
    public function turnOff(int $userId): bool
    {
        $this->pdo->prepare('DELETE FROM recovery_codes WHERE user_id = ?')->execute([$userId]);
        $stmt = $this->pdo->prepare('UPDATE users SET totp_secret = NULL WHERE id = ? AND totp_secret IS NOT NULL');
        $stmt->execute([$userId]);
        return $stmt->rowCount() === 1;
    }

    /** Uses this step's code up. The UPDATE decides, so two requests at once cannot both use it. */
    public function takeStep(int $userId, int $step): bool
    {
        $stmt = $this->pdo->prepare('UPDATE users SET totp_last_step = ? WHERE id = ? AND totp_last_step < ?');
        $stmt->execute([$step, $userId, $step]);
        return $stmt->rowCount() === 1;
    }

    /** @param list<string> $hashes */
    public function saveRecoveryCodes(int $userId, array $hashes): void
    {
        $this->pdo->prepare('DELETE FROM recovery_codes WHERE user_id = ?')->execute([$userId]);
        $stmt = $this->pdo->prepare('INSERT INTO recovery_codes (user_id, code_hash) VALUES (?, ?)');
        foreach ($hashes as $hash) {
            $stmt->execute([$userId, $hash]);
        }
    }

    public function takeRecoveryCode(int $userId, string $hash): bool
    {
        $stmt = $this->pdo->prepare('DELETE FROM recovery_codes WHERE user_id = ? AND code_hash = ?');
        $stmt->execute([$userId, $hash]);
        return $stmt->rowCount() === 1;
    }

    public function countRecoveryCodes(int $userId): int
    {
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM recovery_codes WHERE user_id = ?');
        $stmt->execute([$userId]);
        return (int) $stmt->fetchColumn();
    }
}
