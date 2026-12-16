<?php
declare(strict_types=1);

namespace App\Services;

use App\Exceptions\ConflictException;
use App\Exceptions\ForbiddenException;
use App\Exceptions\UnauthorizedException;
use App\Exceptions\ValidationException;
use App\Models\User;
use App\Repositories\UserRepository;

/** Accounts: signup and login (FR-01, FR-02, NFR-01). */
final class AuthService
{
    /** Hash of a random string nobody knows. Same cost as the default on PHP 8.1 to 8.3. */
    private const DUMMY_HASH = '$2y$10$MdQr6tmA73Nel/4Nl5TKFOC1gG2wZUmwx1m6ynZ4K5FQ0dG8NmD3m';

    public function __construct(private readonly UserRepository $users)
    {
    }

    /**
     * Creates a PENDING Admin/Operator. The Super Admin role is accepted only
     * while there is no Super Admin, and that account is ACTIVE at once
     * because nobody else could approve it.
     *
     * @param array<string, mixed> $input full_name, email, password, role (optional)
     */
    public function signup(array $input): User
    {
        $fullName = self::text($input, 'full_name');
        $email = strtolower(self::text($input, 'email'));
        $password = is_string($input['password'] ?? null) ? $input['password'] : '';
        $role = $input['role'] ?? User::ADMIN;

        if (mb_strlen($fullName) < 2 || mb_strlen($fullName) > 100) {
            throw new ValidationException('Name must be 2 to 100 characters');
        }
        if (strlen($email) > 190 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw new ValidationException('Enter a valid email address');
        }
        // bcrypt ignores everything after 72 bytes, so a longer password is refused.
        if (mb_strlen($password) < 8 || strlen($password) > 72) {
            throw new ValidationException('Password must be 8 to 72 characters');
        }
        if (!in_array($role, [User::ADMIN, User::SUPER_ADMIN], true)) {
            throw new ValidationException('Unknown role');
        }
        if ($role === User::SUPER_ADMIN && $this->users->superAdminExists()) {
            throw new ConflictException('A Super Admin already exists');
        }

        $id = $this->users->create(
            $fullName,
            $email,
            password_hash($password, PASSWORD_DEFAULT),
            $role,
            $role === User::SUPER_ADMIN ? User::ACTIVE : User::PENDING
        );
        return $this->users->findById($id);
    }

    /** Checks the password first, then the status, so only the owner learns the status. */
    public function login(string $email, string $password): User
    {
        $user = $this->users->findByEmail(strtolower(trim($email)));

        // With no such user, still verify against a dummy hash. Otherwise the
        // faster answer would show which emails are registered.
        if (!password_verify($password, $user?->passwordHash ?? self::DUMMY_HASH) || $user === null) {
            throw new UnauthorizedException('Invalid email or password');
        }
        if (!$user->isActive()) {
            throw new ForbiddenException('Account not active');
        }
        return $user;
    }

    /** @param array<string, mixed> $input */
    private static function text(array $input, string $key): string
    {
        return is_string($input[$key] ?? null) ? trim($input[$key]) : '';
    }
}
