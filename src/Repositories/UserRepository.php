<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Exceptions\ConflictException;
use App\Models\User;
use PDO;
use PDOException;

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

    public function findByEmail(string $email): ?User
    {
        $stmt = $this->pdo->prepare('SELECT ' . self::COLUMNS . ' FROM users WHERE email = ?');
        $stmt->execute([$email]);
        $row = $stmt->fetch();
        return $row ? User::fromRow($row) : null;
    }

    /** Returns the new ID. The UNIQUE indexes decide, so two signups at once cannot both win. */
    public function create(string $fullName, string $email, string $passwordHash, string $role, string $status): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO users (full_name, email, password_hash, role, super_admin_flag, status) VALUES (?, ?, ?, ?, ?, ?)'
        );
        try {
            $stmt->execute([$fullName, $email, $passwordHash, $role, $role === User::SUPER_ADMIN ? 1 : null, $status]);
        } catch (PDOException $e) {
            if (($e->errorInfo[1] ?? 0) !== 1062) { // 1062 = duplicate entry
                throw $e;
            }
            throw new ConflictException(str_contains($e->getMessage(), 'uk_users_super_admin')
                ? 'A Super Admin already exists'
                : 'This email is already registered');
        }
        return (int) $this->pdo->lastInsertId();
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
