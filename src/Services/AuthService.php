<?php
declare(strict_types=1);

namespace App\Services;

use App\Exceptions\ConflictException;
use App\Exceptions\ForbiddenException;
use App\Exceptions\NotFoundException;
use App\Exceptions\UnauthorizedException;
use App\Exceptions\ValidationException;
use App\Models\User;
use App\Repositories\UserRepository;

/** Accounts: signup, login and approval (FR-01, FR-02, FR-03, NFR-01). */
final class AuthService
{
    /** action => [status before, status after] */
    private const STATUS_ACTIONS = [
        'approve' => [User::PENDING, User::ACTIVE],
        'deactivate' => [User::ACTIVE, User::INACTIVE],
        'reactivate' => [User::INACTIVE, User::ACTIVE],
    ];

    /** bcrypt cost 12 (OWASP asks for 10 or more). Older hashes are upgraded at the owner's next login. */
    public const HASH_OPTIONS = ['cost' => 12];

    /** Hash of a random string nobody knows, at the cost above: an unknown email takes as long as a known one. */
    private const DUMMY_HASH = '$2y$12$w2PMOTci.WQJGMrsIA7oq.kg0BuYpeub051JmtuZmjtiVsIs0us4O';

    public function __construct(private readonly UserRepository $users)
    {
    }

    public static function hashPassword(string $password): string
    {
        return password_hash($password, PASSWORD_DEFAULT, self::HASH_OPTIONS);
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
        // bcrypt stops at a null character: password_hash() throws an error on it.
        if (str_contains($password, "\0")) {
            throw new ValidationException('Password contains a character that is not allowed');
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
            self::hashPassword($password),
            $role,
            $role === User::SUPER_ADMIN ? User::ACTIVE : User::PENDING
        );
        return $this->users->findById($id);
    }

    /** Checks the password first, then the status, so only the owner learns the status. */
    public function login(string $email, string $password): User
    {
        // password_verify() ignores everything after a null character, so the right
        // password plus "\0anything" would pass. No stored password can contain one.
        if (str_contains($password, "\0")) {
            throw new UnauthorizedException('Invalid email or password');
        }
        // MySQL treats "ü" and "u" as equal, so "süperadmin@..." would find superadmin@...
        // and get its own login limit. Signup only accepts plain addresses, so login does too.
        $email = strtolower(trim($email));
        $user = filter_var($email, FILTER_VALIDATE_EMAIL) === false ? null : $this->users->findByEmail($email);

        // With no such user, still verify against a dummy hash. Otherwise the
        // faster answer would show which emails are registered.
        if (!password_verify($password, $user->passwordHash ?? self::DUMMY_HASH) || $user === null) {
            throw new UnauthorizedException('Invalid email or password');
        }
        if (!$user->isActive()) {
            throw new ForbiddenException('Account not active');
        }
        // A hash made at a lower cost (the seed, or before cost 12) is replaced now that the password is known.
        if (password_needs_rehash($user->passwordHash, PASSWORD_DEFAULT, self::HASH_OPTIONS)) {
            $this->users->updatePassword($user->email, self::hashPassword($password));
            // The session is stamped with the hash (Session::logIn), so it must get the new one, not the old.
            return $this->users->findByEmail($user->email) ?? $user;
        }
        return $user;
    }

    /** @return list<User> */
    public function listUsers(): array
    {
        return $this->users->all();
    }

    /** Approves, deactivates or reactivates an account (FR-03). The caller checks the role. */
    public function changeStatus(int $userId, mixed $action): User
    {
        if (!is_string($action) || !isset(self::STATUS_ACTIONS[$action])) {
            throw new ValidationException('Action must be approve, deactivate or reactivate');
        }
        $user = $this->users->findById($userId) ?? throw new NotFoundException('User not found');
        if ($user->isSuperAdmin()) {
            // There is only one, so deactivating it would lock everybody out of this page.
            throw new ConflictException('The Super Admin account cannot be changed');
        }
        [$from, $to] = self::STATUS_ACTIONS[$action];
        if (!$this->users->changeStatus($userId, $from, $to)) {
            throw new ConflictException("Cannot $action this account now. Refresh the list");
        }
        return $this->users->findById($userId);
    }

    /** @param array<string, mixed> $input */
    private static function text(array $input, string $key): string
    {
        return is_string($input[$key] ?? null) ? trim($input[$key]) : '';
    }
}
