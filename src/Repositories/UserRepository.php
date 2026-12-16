<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Models\User;
use PDO;

class UserRepository
{
    private const COLUMNS = 'id, full_name, email, password_hash, role, status, created_at';

    public function __construct(private readonly PDO $pdo)
    {
    }

    public function findById(int $id): ?User
    {
        $stmt = $this->pdo->prepare('SELECT ' . self::COLUMNS . ' FROM users WHERE id = ?');
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row ? User::fromRow($row) : null;
    }

    public function superAdminExists(): bool
    {
        return (bool) $this->pdo->query('SELECT EXISTS (SELECT 1 FROM users WHERE super_admin_flag = 1)')->fetchColumn();
    }

    /** False if no account has this email. */
    public function updatePassword(string $email, string $passwordHash): bool
    {
        $stmt = $this->pdo->prepare('UPDATE users SET password_hash = ? WHERE email = ?');
        $stmt->execute([$passwordHash, $email]);
        return $stmt->rowCount() === 1;
    }
}
