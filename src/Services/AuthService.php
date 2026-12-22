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

    /** CR-002, the Super Admin only: action => [role before, role after] */
    private const ROLE_ACTIONS = [
        'make_admin' => [User::USER, User::ADMIN],
        'make_user' => [User::ADMIN, User::USER],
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
     * Creates a PENDING User (CR-002). The Super Admin role is accepted only
     * while there is no Super Admin, and that account is ACTIVE at once
     * because nobody else could approve it. Nobody signs up as an Admin: the Super Admin
     * makes one from a User. "ADMIN" is still accepted as the role and means User, because
     * older sign-up pages send it for their "User" choice.
     *
     * @param array<string, mixed> $input full_name, email, password, role (optional)
     */
    public function signup(array $input): User
    {
        $fullName = self::text($input, 'full_name');
        $email = strtolower(self::text($input, 'email'));
        $password = is_string($input['password'] ?? null) ? $input['password'] : '';
        $role = $input['role'] ?? User::USER;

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
        if (!in_array($role, [User::USER, User::ADMIN, User::SUPER_ADMIN], true)) {
            throw new ValidationException('Unknown role');
        }
        if ($role === User::ADMIN) {
            $role = User::USER;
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
        }
        $this->users->recordLogin($user->id);
        // The session is stamped with the hash (Session::logIn), so it must get the new one, not the old.
        return $this->users->findByEmail($user->email) ?? $user;
    }

    /**
     * The accounts $viewer manages (CR-002): the Super Admin sees every account, an Admin the User accounts.
     * Each comes with how many Spaces and rooms it owns, never what is in them.
     *
     * @return list<array<string, int|string|null>>
     */
    public function listUsers(User $viewer): array
    {
        $counts = $this->users->spaceCounts();
        $rows = [];
        foreach ($this->users->all() as $user) {
            if ($viewer->isSuperAdmin() || $user->role === User::USER) {
                $rows[] = $user->toArray() + ($counts[$user->id] ?? ['spaces' => 0, 'rooms' => 0]);
            }
        }
        return $rows;
    }

    /**
     * Approves, deactivates or reactivates an account (FR-03), or (the Super Admin only) makes a User an Admin
     * or an Admin a User again (CR-002). An Admin manages User accounts only; nobody changes their own account
     * here, and the Super Admin account cannot be changed.
     */
    public function changeStatus(int $userId, mixed $action, User $actor): User
    {
        $actions = array_merge(array_keys(self::STATUS_ACTIONS), array_keys(self::ROLE_ACTIONS));
        if (!is_string($action) || !in_array($action, $actions, true)) {
            throw new ValidationException('Action must be ' . implode(', ', $actions));
        }
        if (!$actor->isAccountManager()) {
            throw new ForbiddenException();
        }
        $user = $this->users->findById($userId) ?? throw new NotFoundException('User not found');
        if ($user->isSuperAdmin()) {
            // There is only one, so deactivating it would lock everybody out of this page.
            throw new ConflictException('The Super Admin account cannot be changed');
        }
        if ($user->id === $actor->id) {
            throw new ForbiddenException('You cannot change your own account here');
        }
        if (!$actor->isSuperAdmin() && $user->role !== User::USER) {
            throw new ForbiddenException('Only the Super Admin can change an Admin account');
        }
        if (isset(self::ROLE_ACTIONS[$action])) {
            return $this->changeRole($user, $action, $actor);
        }
        [$from, $to] = self::STATUS_ACTIONS[$action];
        if (!$this->users->changeStatus($userId, $from, $to)) {
            throw new ConflictException("Cannot $action this account now. Refresh the list");
        }
        return $this->users->findById($userId);
    }

    private function changeRole(User $user, string $action, User $actor): User
    {
        if (!$actor->isSuperAdmin()) {
            throw new ForbiddenException('Only the Super Admin can make or unmake an Admin');
        }
        [$from, $to] = self::ROLE_ACTIONS[$action];
        if ($to === User::ADMIN) {
            if (!$user->isActive()) {
                throw new ConflictException('Approve or reactivate the account before making it an Admin');
            }
            // An Admin never opens a Space, so an account that owns one would leave it with nobody to run it.
            $spaces = $this->users->spaceCounts()[$user->id]['spaces'] ?? 0;
            if ($spaces > 0) {
                throw new ConflictException("This account owns $spaces Space(s). An Admin cannot own a Space: use a separate account");
            }
        }
        if (!$this->users->changeRole($user->id, $from, $to)) {
            throw new ConflictException('Cannot change this account now. Refresh the list');
        }
        return $this->users->findById($user->id) ?? throw new NotFoundException('User not found');
    }

    /** @param array<string, mixed> $input */
    private static function text(array $input, string $key): string
    {
        return is_string($input[$key] ?? null) ? trim($input[$key]) : '';
    }
}
