<?php
declare(strict_types=1);

namespace App\Models;

/**
 * An account (CR-002). SUPER_ADMIN and ADMIN are account managers: they approve, deactivate and help accounts and
 * never see a Space's data. USER is an ordinary account: it owns its own Spaces (sites.created_by) and their rooms,
 * appliances, rules and reports. The owner of the default site (UIU campus) is the building operator.
 */
final class User
{
    public const SUPER_ADMIN = 'SUPER_ADMIN';
    public const ADMIN = 'ADMIN';
    public const USER = 'USER';

    public const PENDING = 'PENDING';
    public const ACTIVE = 'ACTIVE';
    public const INACTIVE = 'INACTIVE';

    public function __construct(
        public readonly int $id,
        public readonly string $fullName,
        public readonly string $email,
        public readonly string $passwordHash,
        public readonly string $role,
        public readonly string $status,
        public readonly string $createdAt,
        public readonly ?string $lastLoginAt = null,
        public readonly ?string $username = null,
        public readonly bool $emailVerified = false,
        /** Not in toArray(): only the User sees it (api/auth/me.php, api/account.php). */
        public readonly ?int $monthlyBudgetBdt = null,
        /** A manager's own choice (My account): an email about new sign-ups and reports. */
        public readonly bool $notifyEmail = true,
        /** Raised when the account is switched off; a session from before it is refused (Session::matchesVersion). */
        public readonly int $sessionVersion = 0,
        /** A manager's own choice (My account): signing in also asks for a code of an authenticator app. */
        public readonly bool $codeOn = false,
        /** @var list<int> the shared places whose devices this User may switch (place_members), set by UserRepository::findById. */
        public readonly array $switches = [],
    ) {
    }

    /** @param array<string, mixed> $row */
    public static function fromRow(array $row): self
    {
        return new self(
            (int) $row['id'],
            $row['full_name'],
            $row['email'],
            $row['password_hash'],
            $row['role'],
            $row['status'],
            $row['created_at'],
            isset($row['last_login_at']) ? (string) $row['last_login_at'] : null,
            isset($row['username']) ? (string) $row['username'] : null,
            isset($row['email_verified_at']),
            isset($row['monthly_budget_bdt']) ? (int) $row['monthly_budget_bdt'] : null,
            (int) ($row['notify_email'] ?? 1) === 1,
            (int) ($row['session_version'] ?? 0),
            (int) ($row['code_on'] ?? 0) === 1,
            array_map('intval', $row['switches'] ?? []),
        );
    }

    public function isActive(): bool
    {
        return $this->status === self::ACTIVE;
    }

    public function isSuperAdmin(): bool
    {
        return $this->role === self::SUPER_ADMIN;
    }

    /** The Super Admin and Admins manage accounts; they never open a Space (CR-002). */
    public function isAccountManager(): bool
    {
        return $this->role === self::SUPER_ADMIN || $this->role === self::ADMIN;
    }

    /**
     * What the API may show. The password hash is left out on purpose.
     *
     * @return array<string, int|string|bool|null>
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'full_name' => $this->fullName,
            'username' => $this->username,
            'email' => $this->email,
            'email_verified' => $this->emailVerified,
            'role' => $this->role,
            'status' => $this->status,
            'created_at' => $this->createdAt,
            'last_login_at' => $this->lastLoginAt,
        ];
    }
}
