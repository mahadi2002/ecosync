<?php
declare(strict_types=1);

namespace App\Services;

use App\Exceptions\ConflictException;
use App\Exceptions\ForbiddenException;
use App\Exceptions\NotFoundException;
use App\Exceptions\UnauthorizedException;
use App\Exceptions\ValidationException;
use App\Models\User;
use App\Exceptions\UnprocessableException;
use App\Mail\PhpMailer;
use App\Repositories\AccountEventRepository;
use App\Repositories\UserRepository;

/** Accounts: signup, login and approval (FR-01, FR-02, FR-03, NFR-01). */
final class AuthService
{
    /** action => [status before, status after] */
    private const STATUS_ACTIONS = [
        'approve' => [User::PENDING, User::ACTIVE],
        'deactivate' => [User::ACTIVE, User::INACTIVE],
        'reactivate' => [User::INACTIVE, User::ACTIVE],
        'reject' => [User::PENDING, User::INACTIVE], // CR-002: a sign-up the managers do not approve
    ];

    /** action => the audit trail's action (account_events) */
    private const EVENTS = [
        'approve' => 'APPROVE', 'deactivate' => 'DEACTIVATE', 'reactivate' => 'REACTIVATE', 'reject' => 'REJECT',
        'make_admin' => 'PROMOTE_ADMIN', 'make_user' => 'DEMOTE_ADMIN',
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

    /** One text whether an email can reach the address or not: it must not tell anything about the account behind a user name. */
    private const WAITING = 'This account is not confirmed yet. Open the link we emailed you, then sign in there. Without an email, ask the EcoSync team';

    /**
     * $events: the audit trail (CR-002); without it nothing is recorded (older callers and tests).
     * $echo: sign-ups with a known address (SEC-11), for login().
     */
    public function __construct(
        private readonly UserRepository $users,
        private readonly ?AccountEventRepository $events = null,
        private readonly ?SignupEcho $echo = null,
    ) {
    }

    /** Common slips in the big mail providers' names => what was meant. */
    private const EMAIL_SLIPS = [
        'gamil.com' => 'gmail.com', 'gmial.com' => 'gmail.com', 'gmal.com' => 'gmail.com', 'gmai.com' => 'gmail.com', 'gmil.com' => 'gmail.com',
        'gnail.com' => 'gmail.com', 'gmaill.com' => 'gmail.com', 'gmail.con' => 'gmail.com', 'gmail.co' => 'gmail.com', 'gmail.cm' => 'gmail.com',
        'yaho.com' => 'yahoo.com', 'yahooo.com' => 'yahoo.com', 'yahoo.con' => 'yahoo.com',
        'hotmial.com' => 'hotmail.com', 'hotmai.com' => 'hotmail.com', 'outlok.com' => 'outlook.com', 'outloook.com' => 'outlook.com',
    ];

    /**
     * Refuses a mistyped provider for a new address (sign-up and email change, never sign-in). Such an address gets no
     * mail, and r@gamil.com beside r@gmail.com is two accounts that look like one.
     */
    public static function refuseEmailSlip(string $email): void
    {
        [$name, $domain] = explode('@', $email, 2) + [1 => ''];
        $meant = self::EMAIL_SLIPS[strtolower($domain)] ?? null;
        if ($meant !== null) {
            throw new ValidationException("Check the email: did you mean $name@$meant?");
        }
    }

    /** The most used passwords of 8 characters or more, in lower case. */
    private const COMMON_PASSWORDS = ['password', 'password1', 'password12', 'password123', 'passw0rd', 'p@ssw0rd', 'p@ssword',
        '12345678', '123456789', '1234567890', '87654321', '987654321', '0123456789', '11111111', '00000000', '12341234', '11223344',
        '123123123', '88888888', 'qwertyui', 'qwertyuiop', 'qwerty12', 'qwerty123', 'qwerty1234', '1q2w3e4r', '1q2w3e4r5t', '1qaz2wsx',
        'qazwsxedc', 'asdfghjk', 'asdfghjkl', 'zxcvbnm123', 'abcd1234', 'abc12345', 'abcdefgh', 'a1b2c3d4', 'aa123456', 'iloveyou',
        'sunshine', 'princess', 'football', 'baseball', 'superman', 'welcome1', 'welcome123', 'letmein1', 'letmein123', 'admin123',
        'admin1234', 'administrator', 'changeme', 'test1234', 'trustno1', 'bangladesh', 'bangladesh123', 'ecosync123'];

    /** The password rule for sign-up, reset and change. */
    public static function validPassword(mixed $password): string
    {
        $password = is_string($password) ? $password : '';
        // bcrypt ignores everything after 72 bytes, so a longer password is refused.
        if (mb_strlen($password) < 8 || mb_strlen($password) > 72) {
            throw new ValidationException('Password must be 8 to 72 characters');
        }
        if (trim($password) === '') {
            throw new ValidationException('A password cannot be only spaces');
        }
        if (strlen($password) > 72) {
            throw new ValidationException('This password is too long. A Bangla letter counts as three: use 24 or fewer');
        }
        if (in_array(strtolower($password), self::COMMON_PASSWORDS, true)) {
            throw new ValidationException('This password is one of the first that attackers try. Choose another');
        }
        // bcrypt stops at a null character: password_hash() throws an error on it.
        if (str_contains($password, "\0")) {
            throw new ValidationException('Password contains a character that is not allowed');
        }
        return $password;
    }

    /** The rule for a person's name, at sign-up and in My account. */
    public static function validName(mixed $name): string
    {
        $name = is_string($name) ? trim($name) : '';
        if (mb_strlen($name) < 2 || mb_strlen($name) > 100) {
            throw new ValidationException('Name must be 2 to 100 characters');
        }
        // The name greets its owner in an email, which a stranger may have asked for with someone else's address.
        if (preg_match('~[\p{Cc}]|://|www\.~iu', $name) !== 0) {
            throw new ValidationException('Enter a name without links or line breaks');
        }
        return $name;
    }

    public static function hashPassword(string $password): string
    {
        return password_hash($password, PASSWORD_DEFAULT, self::HASH_OPTIONS);
    }

    /**
     * Creates a PENDING User (CR-002); the link in the email opens it (AccountService::confirmSignup), or a manager by hand. The Super Admin role is accepted only
     * while there is no Super Admin, and that account is ACTIVE at once
     * because nobody else could approve it. Nobody signs up as an Admin: the Super Admin
     * makes one from a User. "ADMIN" is still accepted as the role and means User, because
     * older sign-up pages send it for their "User" choice.
     *
     * @param array<string, mixed> $input full_name, email, password, role (optional)
     */
    public function signup(array $input): User
    {
        $fullName = self::validName($input['full_name'] ?? null);
        $email = strtolower(self::text($input, 'email'));
        $role = $input['role'] ?? User::USER;

        if (strlen($email) > 190 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw new ValidationException('Enter a valid email address');
        }
        self::refuseEmailSlip($email);
        $password = self::validPassword($input['password'] ?? null);
        if (strtolower($password) === $email) {
            throw new ValidationException('Do not use your email as the password');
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
            $role === User::SUPER_ADMIN ? User::ACTIVE : User::PENDING,
            AccountService::suggestUsername($email, $this->users)
        );
        return $this->users->findById($id);
    }

    /** $login: the email or the user name (CR-006). Checks the password first, then the status, so only the owner learns the status. */
    public function login(string $login, string $password): User
    {
        // password_verify() ignores everything after a null character, so the right
        // password plus "\0anything" would pass. No stored password can contain one.
        if (str_contains($password, "\0")) {
            throw new UnauthorizedException('Invalid email or password');
        }
        // MySQL treats "ü" and "u" as equal, so "süperadmin@..." would find superadmin@...
        // and get its own login limit. Signup only accepts plain addresses, so login does too.
        $user = $this->users->findByLogin($login);

        // With no such user, still verify against a dummy hash. Otherwise the
        // faster answer would show which emails are registered.
        if (!password_verify($password, $user->passwordHash ?? self::DUMMY_HASH) || $user === null) {
            if ($this->echo?->answers($login, $password) === true) {
                throw new ForbiddenException(self::WAITING);
            }
            throw new UnauthorizedException('Invalid email or password');
        }
        if (!$user->isActive()) {
            throw new ForbiddenException($user->status === User::PENDING
                ? self::WAITING
                : 'This account is not active. Ask the EcoSync team to open it again');
        }
        // A hash made at a lower cost (the seed, or before cost 12) is replaced now that the password is known.
        if (password_needs_rehash($user->passwordHash, PASSWORD_DEFAULT, self::HASH_OPTIONS)) {
            $this->users->updatePassword($user->email, self::hashPassword($password));
        }
        if (!$user->codeOn) { // otherwise login.php does it, after the code
            $this->users->recordLogin($user->id);
        }
        // The session is stamped with the hash (Session::logIn), so it must get the new one, not the old.
        return $this->users->findByEmail($user->email) ?? $user;
    }

    /**
     * The accounts $viewer manages (CR-002): the Super Admin sees every account, an Admin the User accounts.
     * Each comes with how many Spaces and rooms it owns, never what is in them.
     *
     * @return list<array<string, int|string|bool|null>>
     */
    public function listUsers(User $viewer): array
    {
        $counts = $this->users->spaceCounts();
        $operator = $this->users->defaultSiteOwner();
        $rows = [];
        foreach ($this->users->all() as $user) {
            if ($viewer->isSuperAdmin() || $user->role === User::USER) {
                $rows[] = $user->toArray() + ($counts[$user->id] ?? ['spaces' => 0, 'rooms' => 0])
                    + ['deletable' => $viewer->isSuperAdmin() && !$user->isSuperAdmin() && $user->id !== $operator,
                        'operator' => $user->id === $operator, 'by_email' => $user->status === User::PENDING && $this->opensByEmail($user), 'code_on' => $viewer->isSuperAdmin() && $user->codeOn];
            }
        }
        return $rows;
    }

    /** A sign-up that the person finishes with the link in their email. Only the others wait for a manager. */
    private function opensByEmail(User $user): bool
    {
        return PhpMailer::fromEnv()->canReach($user->email);
    }

    /** CR-002: sign-ups that wait for this manager, because no email can reach them (the Super Admin: all; an Admin: Users). */
    public function pendingCount(User $viewer): int
    {
        return count(array_filter($this->listUsers($viewer), static fn (array $u): bool => $u['status'] === User::PENDING && !$u['by_email']));
    }

    /**
     * CR-002, the Super Admin only: "Add admin" makes the ACTIVE User with exactly this email an Admin. The person
     * signs up first; nobody makes an account or a password for someone else.
     */
    public function promoteByEmail(mixed $email, User $actor): User
    {
        if (!$actor->isSuperAdmin()) {
            throw new ForbiddenException('Only the Super Admin can add an Admin');
        }
        $email = is_string($email) ? strtolower(trim($email)) : '';
        if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw new ValidationException('Enter the email address of an existing account');
        }
        $user = $this->users->findByEmail($email) ?? throw new NotFoundException('No account has this email. Ask the person to sign up first');
        return $this->changeStatus($user->id, 'make_admin', $actor);
    }

    /** The account this manager wants to act on, or a refusal: the Super Admin manages all others, an Admin the Users. */
    public function manageable(int $userId, User $actor): User
    {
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
        return $user;
    }

    /**
     * Approves, rejects, deactivates or reactivates an account (FR-03), or (the Super Admin only) makes a User an
     * Admin or an Admin a User again (CR-002). An Admin manages User accounts only; nobody changes their own account
     * here, and the Super Admin account cannot be changed. Asking for what the account already is changes nothing
     * and records nothing, so a double click is harmless. Every change is written to the audit trail.
     */
    public function changeStatus(int $userId, mixed $action, User $actor): User
    {
        $actions = array_merge(array_keys(self::STATUS_ACTIONS), array_keys(self::ROLE_ACTIONS));
        if (!is_string($action) || !in_array($action, $actions, true)) {
            throw new ValidationException('Action must be ' . implode(', ', $actions));
        }
        $user = $this->manageable($userId, $actor);
        if (isset(self::ROLE_ACTIONS[$action])) {
            return $this->changeRole($user, $action, $actor);
        }
        [$from, $to] = self::STATUS_ACTIONS[$action];
        if ($action === 'deactivate' && $this->users->defaultSiteOwner() === $user->id) {
            throw new ConflictException('This account runs the UIU building and its clock, so it cannot be deactivated');
        }
        if ($user->status === $to) {
            return $user; // already done, for example by a double click
        }
        if ($action === 'reactivate' && $user->isAccountManager()) {
            $this->refuseTakenName($user);
        }
        if (!$this->users->changeStatus($userId, $from, $to)) {
            throw new ConflictException("Cannot $action this account now. Refresh the list");
        }
        $this->events?->record($actor->id, $userId, self::EVENTS[$action]);
        return $this->users->findById($userId);
    }

    /**
     * Deletes an account and its places for good. The Super Admin only; an Admin can deactivate instead. $confirm is
     * the account's email, typed by the Super Admin, so a wrong row or a double click deletes nothing.
     */
    public function deleteAccount(int $userId, mixed $confirm, User $actor): void
    {
        if (!$actor->isSuperAdmin()) {
            throw new ForbiddenException('Only the Super Admin can delete an account');
        }
        $user = $this->manageable($userId, $actor);
        if (!is_string($confirm) || strtolower(trim($confirm)) !== strtolower($user->email)) {
            throw new ValidationException('Type the email of the account to delete it');
        }
        if ($this->users->defaultSiteOwner() === $user->id) {
            throw new ConflictException('This account runs the UIU building and the simulation, so it cannot be deleted');
        }
        if (!$this->users->deleteWithPlaces($user->id, $actor->id)) {
            throw new NotFoundException('User not found');
        }
    }

    /** AUS-01: the trail names managers, so no two active ones share a name. */
    private function refuseTakenName(User $user): void
    {
        if ($this->users->managerHasName($user->fullName, $user->id)) {
            throw new ConflictException('Another manager is already called ' . $user->fullName . '. Ask one of them to change their name first');
        }
    }

    private function changeRole(User $user, string $action, User $actor): User
    {
        if (!$actor->isSuperAdmin()) {
            throw new ForbiddenException('Only the Super Admin can make or unmake an Admin');
        }
        [$from, $to] = self::ROLE_ACTIONS[$action];
        if ($user->role === $to) {
            return $user; // already done
        }
        if ($to === User::ADMIN) {
            if (!$user->isActive()) {
                throw new UnprocessableException('Only an active User can become an Admin. Approve or reactivate the account first');
            }
            if (DemoAccountService::isDemo($user)) {
                throw new ConflictException('The demo account opens without a password, so it cannot be an Admin');
            }
            // An Admin never opens a Space, so an account that owns one would leave it with nobody to run it.
            $spaces = $this->users->spaceCounts()[$user->id]['spaces'] ?? 0;
            if ($spaces > 0) {
                throw new ConflictException("This account owns $spaces Space(s). An Admin cannot own a Space: use a separate account");
            }
            $this->refuseTakenName($user);
        }
        if (!$this->users->changeRole($user->id, $from, $to)) {
            throw new ConflictException('Cannot change this account now. Refresh the list');
        }
        $this->events?->record($actor->id, $user->id, self::EVENTS[$action]);
        return $this->users->findById($user->id) ?? throw new NotFoundException('User not found');
    }

    /** @param array<string, mixed> $input */
    private static function text(array $input, string $key): string
    {
        return is_string($input[$key] ?? null) ? trim($input[$key]) : '';
    }
}
