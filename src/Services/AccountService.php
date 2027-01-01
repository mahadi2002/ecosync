<?php
declare(strict_types=1);

namespace App\Services;

use App\Database;
use App\Exceptions\ConflictException;
use App\Exceptions\ForbiddenException;
use App\Exceptions\ValidationException;
use App\Mail\Mailer;
use App\Mail\PhpMailer;
use App\Models\User;
use App\Repositories\AccountEventRepository;
use App\Repositories\AccountTokenRepository;
use App\Repositories\UserRepository;
use Closure;
use PDO;
use Throwable;

/**
 * A person's own account, whatever its role (CR-006): user name, email and password, and getting back in
 * with a link sent to the account's email. Links work once and expire. Nothing here tells a stranger whether
 * an account exists, and changing the email or password needs the current password.
 */
final class AccountService
{
    private const RESET_MINUTES = 60;
    private const VERIFY_MINUTES = 24 * 60;
    /** Links of one kind for one account in an hour, so nobody can flood a mailbox. */
    private const MAX_LINKS_PER_HOUR = 3;
    private const USERNAME = '/^[a-z][a-z0-9._-]{2,29}$/D';
    private const BAD_LINK = 'This link has expired or was already used. Ask for a new one.';

    private readonly UserRepository $users;
    private readonly AccountTokenRepository $tokens;

    public function __construct(private readonly PDO $pdo, private readonly Mailer $mailer)
    {
        $this->users = new UserRepository($pdo);
        $this->tokens = new AccountTokenRepository($pdo);
    }

    public static function create(): self
    {
        return new self(Database::connection(), PhpMailer::fromEnv());
    }

    public const BUDGET_MAX = 10_000_000;

    /** "Forgot password or user name": sends a link if the account exists. Returns nothing either way. */
    public function requestReset(string $login): void
    {
        $user = $this->users->findByLogin($login);
        if ($user === null || DemoAccountService::isDemo($user) || $user->status === User::INACTIVE) {
            return;
        }
        $this->mailReset($user, 'Somebody asked to reset the password of your EcoSync account.');
    }

    /** A manager sends the link to somebody who cannot get in. The manager never sees the link. */
    public function sendResetFor(User $user): void
    {
        if (str_ends_with($user->email, '.local')) {
            throw new ConflictException('This account has no real email address, so no link can reach it');
        }
        if (!$user->isActive()) {
            throw new ConflictException('Only an active account can get a reset link');
        }
        if ($this->tokens->recentCount($user->id, AccountTokenRepository::RESET) >= self::MAX_LINKS_PER_HOUR) {
            throw new ConflictException('This account has had ' . self::MAX_LINKS_PER_HOUR . ' links in the last hour. Try again later');
        }
        if (!$this->mailReset($user, 'The EcoSync team sent you this link to reset your password.')) {
            throw new ConflictException('The mail server did not accept the email. Try again, or check the mail settings of the site');
        }
    }

    /** True when the email was handed to the mail server. */
    private function mailReset(User $user, string $why): bool
    {
        $link = $this->link($user, AccountTokenRepository::RESET, $user->email, self::RESET_MINUTES);
        return $link !== null && $this->send($link, $user->email, 'Reset your EcoSync password', self::greeting($user)
            . "$why\n"
            . ($user->username !== null ? "Your user name is: {$user->username}\n" : '')
            . "\nChoose a new password here. The link works once, for 60 minutes:\n$link\n\n"
            . "If this was not you, ignore this email. Your password has not changed.\n\nEcoSync\n");
    }

    /** Sets the new password. Every session opened with the old one ends (the session holds a stamp of the hash). */
    public function resetPassword(string $token, mixed $password): User
    {
        $password = AuthService::validPassword($password);
        $user = $this->inTransaction(function () use ($token, $password): User {
            [$user, $email] = $this->take($token, AccountTokenRepository::RESET);
            if ($user->email !== $email) {
                throw new ValidationException(self::BAD_LINK); // the account's email changed since
            }
            $this->users->updatePassword($user->email, AuthService::hashPassword($password));
            $this->users->markVerified($user->id, $email); // they opened a link from that mailbox
            $this->tokens->revokeAll($user->id);
            return $user;
        });
        if ($this->users->activatePending($user->id)) { // a sign-up: the mailbox is theirs and so is the new password
            $this->tellManagers($user);
            return $user;
        }
        $this->notifyPasswordChanged($user);
        return $user;
    }

    /** The User's own monthly budget in BDT; null removes it. */
    public function setBudget(User $user, mixed $bdt): ?int
    {
        if ($user->role !== User::USER || DemoAccountService::isDemo($user)) {
            throw new ForbiddenException('Only a User account has a monthly budget');
        }
        if ($bdt !== null && (!is_int($bdt) || $bdt < 1 || $bdt > self::BUDGET_MAX)) {
            throw new ValidationException('The budget must be a whole number of BDT from 1 to ' . number_format(self::BUDGET_MAX));
        }
        $this->users->setMonthlyBudget($user->id, $bdt);
        return $bdt;
    }

    /**
     * The name only for a confirmed address. A stranger can sign up with somebody else's email and any words as the
     * name, and that text must not reach them in a mail from EcoSync.
     */
    private static function greeting(User $user): string
    {
        return $user->emailVerified ? "Hello {$user->fullName},\n\n" : "Hello,\n\n";
    }

    /** Tells a person what the team decided about their sign-up (S-8). Not who decided, and nothing private. */
    public function tellDecision(User $user): void
    {
        if ($user->isActive()) {
            $this->notice($user, 'Your EcoSync account was approved', "The EcoSync team approved your account. You can sign in now:\n" . PhpMailer::appUrl()
                . "/login.html\n\nIf you did not ask for an account, ignore this email.");
        } else {
            $this->notice($user, 'Your EcoSync account was not approved', "The EcoSync team did not approve the account that was asked for with this email address.\n"
                . 'If you think this is a mistake, ask the EcoSync team.');
        }
    }

    public function tellCodeOff(User $user, string $why): void
    {
        $this->mailer->send($user->email, 'Your EcoSync sign-in code was turned off', self::greeting($user)
            . "Signing in to your EcoSync account no longer asks for a code of your authenticator app. $why\n"
            . "If this was not you, tell the EcoSync team at once.\n\nEcoSync\n");
    }

    /** Somebody signed up with an address that has an account (SEC-11). The page does not say so; its owner reads it here. */
    public function tellSignupAgain(string $email): void
    {
        $user = $this->users->findByEmail($email);
        if ($user === null || DemoAccountService::isDemo($user)) {
            return;
        }
        if ($user->status === User::PENDING) {
            // The first sign-up may have been a stranger's. Only a password chosen from this mailbox opens the account.
            $this->mailReset($user, "Somebody signed up at EcoSync with this email address, which already has an account that was never confirmed.\n"
                . 'If it was you, choose a password with the link below. That also confirms your email, and you can sign in.');
            return;
        }
        $this->notice($user, 'You already have an EcoSync account', "Somebody signed up at EcoSync with this email address, which already has an account. Nothing was changed.\n\n"
            . match ($user->status) {
                User::ACTIVE => "If it was you, sign in, or choose a new password here:\n" . PhpMailer::appUrl() . '/recover.html',
                default => 'If it was you, the account is closed. Ask the EcoSync team to open it again.',
            } . "\n\nIf it was not you, ignore this email.", 1);
    }

    /**
     * The link that finishes a sign-up. It opens the sign-in page, and only together with the password does it open the
     * account (confirmSignup): somebody who signed up with another person's address never gets in, even if that person
     * presses the link. True if one was sent.
     */
    public function sendSignupLink(User $user): bool
    {
        $link = $this->link($user, AccountTokenRepository::VERIFY, $user->email, self::VERIFY_MINUTES, 'login.html#confirm');
        return $link !== null && $this->send($link, $user->email, 'Finish your EcoSync account', "Hello,\n\n"
            . "Somebody asked for an EcoSync account with this email address. If it was you, open this link and type the password you chose.\n"
            . "Then you are in. The link works for 24 hours:\n$link\n\n"
            . "If it was not you, ignore this email. Without the link nobody can use the account.\n\nEcoSync\n");
    }

    /** "Send the link again", for an account that is not confirmed yet. Returns nothing either way, like requestReset(). */
    public function resendSignupLink(string $login): void
    {
        $user = $this->users->findByLogin($login);
        if ($user !== null && $user->status === User::PENDING && $user->role === User::USER) {
            $this->sendSignupLink($user);
        }
    }

    /**
     * What the sign-in page shows to whoever opened a sign-up link: the address, and whether the link still does something.
     *
     * @return array{email: string, state: 'open'|'expired'|'done'}
     */
    public function signupLink(string $token): array
    {
        $row = preg_match('/^[0-9a-f]{64}$/D', $token) === 1 ? $this->tokens->owner($token, AccountTokenRepository::VERIFY) : null;
        $user = $row === null ? null : $this->users->findById($row['user_id']);
        if ($row === null || $user === null || $user->email !== $row['email']) {
            throw new ValidationException(self::BAD_LINK);
        }
        return ['email' => $user->email, 'state' => match (true) {
            $user->status !== User::PENDING => 'done',
            $this->tokens->isOpen($token, AccountTokenRepository::VERIFY) => 'open',
            default => 'expired',
        }];
    }

    /** The link and the password together open the account. Anything else changes nothing, and the sign-in then says why. */
    public function confirmSignup(?User $user, string $token, string $password): void
    {
        $row = preg_match('/^[0-9a-f]{64}$/D', $token) === 1 ? $this->tokens->owner($token, AccountTokenRepository::VERIFY) : null;
        if ($user === null || $row === null || $user->status !== User::PENDING || $row['user_id'] !== $user->id || $row['email'] !== $user->email
            || str_contains($password, "\0") || !password_verify($password, $user->passwordHash)) {
            return;
        }
        $opened = $this->inTransaction(function () use ($user, $token): bool {
            if ($this->tokens->take($token, AccountTokenRepository::VERIFY) === null || !$this->users->activatePending($user->id)) {
                return false;
            }
            $this->users->markVerified($user->id, $user->email);
            $this->tokens->revokeAll($user->id);
            return true;
        });
        if ($opened) {
            $this->tellManagers($user);
        }
    }

    private function tellManagers(User $user): void
    {
        (new ManagerMail($this->pdo, $this->mailer))->newAccount($user);
    }

    /** Sends the link that confirms the account's own address. True if one was sent. */
    public function sendVerification(User $user, ?string $newEmail = null): bool
    {
        $email = $newEmail ?? $user->email;
        $link = $this->link($user, AccountTokenRepository::VERIFY, $email, self::VERIFY_MINUTES);
        return $link !== null && $this->send($link, $email, 'Confirm your email for EcoSync', ($newEmail === null ? self::greeting($user) : "Hello,\n\n")
            . "Open this link to confirm this email address for your EcoSync account. It works once, for 24 hours:\n$link\n\n"
            . "If you did not ask for this, ignore this email.\n\nEcoSync\n");
    }

    /** Confirms an address. A changed email takes effect only now, so a typing error locks nobody out. */
    public function verifyEmail(string $token): User
    {
        // Opened a second time, or first by a mail scanner: the address is confirmed already, so nothing changes and it is no error.
        $row = $this->tokens->owner($token, AccountTokenRepository::VERIFY);
        $owner = $row === null ? null : $this->users->findById($row['user_id']);
        if ($row !== null && $owner !== null && $owner->emailVerified && $owner->email === $row['email']) {
            return $owner;
        }
        [$user, $before] = $this->inTransaction(function () use ($token): array {
            [$user, $email] = $this->take($token, AccountTokenRepository::VERIFY);
            $this->users->markVerified($user->id, $email);
            if ($email !== $user->email) {
                $this->tokens->revokeAll($user->id); // a reset link in the old mailbox must not open the account
            }
            return [$this->users->findById($user->id) ?? $user, $user];
        });
        if ($before->email !== $user->email) {
            $this->mailer->send($before->email, 'Your EcoSync email was changed', self::greeting($before)
                . "The email of your EcoSync account was changed to another address.\n"
                . "If this was not you, tell the Super Admin at once.\n\nEcoSync\n");
        }
        return $user;
    }

    public function changeName(User $user, mixed $name): User
    {
        self::requireOwnAccount($user);
        $name = AuthService::validName($name);
        if ($name === $user->fullName) {
            return $user;
        }
        if ($user->isAccountManager() && $this->users->managerHasName($name, $user->id)) {
            throw new ConflictException('Another manager already has this name. Choose one that tells you apart');
        }
        $this->inTransaction(function () use ($user, $name): void {
            $this->users->updateName($user->id, $name);
            (new AccountEventRepository($this->pdo))->record($user->id, $user->id, 'RENAME', null, null, "\"{$user->fullName}\" to \"$name\"");
        });
        return $this->fresh($user);
    }

    /** A manager's emails about new sign-ups and reports; a User's about their budget. */
    public function setNotifyEmail(User $user, mixed $on): User
    {
        if (DemoAccountService::isDemo($user)) {
            throw new ForbiddenException('The demo account is shared, so it cannot be changed');
        }
        if (!is_bool($on)) {
            throw new ValidationException('on must be true or false');
        }
        $this->users->setNotifyEmail($user->id, $on);
        return $this->fresh($user);
    }

    public function changeUsername(User $user, mixed $username): User
    {
        self::requireOwnAccount($user);
        $username = is_string($username) ? strtolower(trim($username)) : '';
        if (preg_match(self::USERNAME, $username) !== 1) {
            throw new ValidationException('A user name has 3 to 30 characters, starts with a letter, and uses only letters, numbers, dots, hyphens and underscores.');
        }
        $this->users->updateUsername($user->id, $username);
        return $this->fresh($user);
    }

    public function changePassword(User $user, mixed $current, mixed $new): User
    {
        self::requireOwnAccount($user);
        $this->checkPassword($user, $current);
        $this->users->updatePassword($user->email, AuthService::hashPassword(AuthService::validPassword($new)));
        $this->tokens->revokeAll($user->id);
        $this->notifyPasswordChanged($user);
        return $this->fresh($user);
    }

    /**
     * The person closes ($delete false) or deletes their own account. Closing keeps everything and only stops the
     * sign-in; the team can open it again. Deleting takes the account, its places, devices and history for good, so it
     * also asks for the email.
     */
    public function leave(User $user, bool $delete, mixed $current, mixed $confirm): void
    {
        self::requireOwnAccount($user);
        if ($user->isSuperAdmin()) {
            throw new ForbiddenException('The Super Admin account cannot be closed or deleted: nobody else could manage the accounts');
        }
        if ($this->users->defaultSiteOwner() === $user->id) {
            throw new ConflictException('This account runs the UIU building and the simulation, so it cannot be closed or deleted');
        }
        $this->checkPassword($user, $current);
        if ($delete) {
            if (!is_string($confirm) || strtolower(trim($confirm)) !== strtolower($user->email)) {
                throw new ValidationException('Type your email to delete your account');
            }
            if (!$this->users->deleteWithPlaces($user->id)) {
                throw new ConflictException('This account is already deleted');
            }
        } else {
            if (!$this->users->changeStatus($user->id, User::ACTIVE, User::INACTIVE)) {
                throw new ConflictException('This account is already closed');
            }
            $this->tokens->revokeAll($user->id);
            (new AccountEventRepository($this->pdo))->record($user->id, $user->id, 'SELF_CLOSE');
        }
        $this->mailer->send($user->email, $delete ? 'Your EcoSync account was deleted' : 'Your EcoSync account was closed', self::greeting($user)
            . ($delete ? "Your EcoSync account, your places, devices and history were deleted, as you asked. This cannot be undone.\n"
                : "Your EcoSync account was closed, as you asked. Nothing was deleted. To use it again, ask the EcoSync team.\n")
            . "If this was not you, tell the EcoSync team at once.\n\nEcoSync\n");
    }

    /** Sends a link to the new address; the old one stays until the link is opened. */
    public function requestEmailChange(User $user, mixed $email, mixed $current): bool
    {
        self::requireOwnAccount($user);
        $email = is_string($email) ? strtolower(trim($email)) : '';
        if (strlen($email) > 190 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw new ValidationException('Enter a valid email address');
        }
        AuthService::refuseEmailSlip($email);
        $this->checkPassword($user, $current);
        if ($email !== $user->email && $this->users->findByEmail($email) !== null) {
            throw new ConflictException('This email is already registered');
        }
        return $this->sendVerification($user, $email);
    }

    /**
     * A free user name made from the email: "rahim.khan@..." gives rahim.khan, or rahim.khan2 if taken. A name held by the
     * account $without counts as free: what a sign-up would give if that account were not there (SignupEcho).
     */
    public static function suggestUsername(string $email, UserRepository $users, ?string $without = null): ?string
    {
        $base = (string) preg_replace('/[^a-z0-9._-]+/', '', strtolower((string) strstr($email, '@', true)));
        $base = substr((string) preg_replace('/^[^a-z]+/', '', $base), 0, 26);
        if (strlen($base) < 3) {
            $base = 'user' . $base;
        }
        for ($n = 1; $n < 1000; $n++) {
            $name = $n === 1 ? $base : $base . $n;
            $holder = $users->findByLogin($name);
            if ($holder === null || $holder->email === $without) {
                return $name;
            }
        }
        return null;
    }

    private function link(User $user, string $purpose, string $email, int $minutes, ?string $page = null): ?string
    {
        if ($this->tokens->recentCount($user->id, $purpose) >= self::MAX_LINKS_PER_HOUR) {
            return null;
        }
        $token = bin2hex(random_bytes(32));
        $this->tokens->add($user->id, $purpose, $email, $token, $minutes);
        // After the #, so the token never reaches a server log or a Referer header.
        return PhpMailer::appUrl() . '/' . ($page ?? 'recover.html#' . strtolower($purpose)) . "=$token";
    }

    private function send(string $link, string $to, string $subject, string $text): bool
    {
        $sent = $this->mailer->send($to, $subject, $text);
        if (!$sent) {
            $this->tokens->drop(substr($link, (int) strrpos($link, '=') + 1));
        }
        return $sent;
    }

    /**
     * An email that only tells something, counted like the links, so nobody can flood a mailbox with it. It never throws:
     * whatever it is about has already happened. $most an hour: a notice that a stranger can cause keeps to one, so it never
     * uses up the place of a decision.
     */
    private function notice(User $user, string $subject, string $text, int $most = self::MAX_LINKS_PER_HOUR): void
    {
        try {
            if ($this->tokens->recentCount($user->id, AccountTokenRepository::NOTICE) < $most && $this->link($user, AccountTokenRepository::NOTICE, $user->email, 0) !== null) {
                $this->mailer->send($user->email, $subject, self::greeting($user) . "$text\n\nEcoSync\n");
            }
        } catch (Throwable $e) {
            error_log('EcoSync: an account notice could not be sent: ' . $e->getMessage());
        }
    }

    /** @return array{0: User, 1: string} the account and the address the link was sent to */
    private function take(string $token, string $purpose): array
    {
        $row = preg_match('/^[0-9a-f]{64}$/D', $token) === 1 ? $this->tokens->take($token, $purpose) : null;
        $user = $row === null ? null : $this->users->findById($row['user_id']);
        if ($row === null || $user === null) {
            throw new ValidationException(self::BAD_LINK);
        }
        return [$user, $row['email']];
    }

    public function checkPassword(User $user, mixed $password): void
    {
        if (!is_string($password) || str_contains($password, "\0") || !password_verify($password, $user->passwordHash)) {
            throw new ForbiddenException('Your current password is not right');
        }
    }

    private function notifyPasswordChanged(User $user): void
    {
        $this->mailer->send($user->email, 'Your EcoSync password was changed', self::greeting($user)
            . "The password of your EcoSync account was just changed, and every other device was signed out.\n"
            . 'If this was not you, reset it here: ' . PhpMailer::appUrl() . "/recover.html\n\nEcoSync\n");
    }

    private static function requireOwnAccount(User $user): void
    {
        if (DemoAccountService::isDemo($user)) {
            throw new ForbiddenException('The demo account is shared, so it cannot be changed');
        }
    }

    private function fresh(User $user): User
    {
        return $this->users->findById($user->id) ?? $user;
    }

    /**
     * @template T
     * @param Closure(): T $work
     * @return T
     */
    private function inTransaction(Closure $work): mixed
    {
        $this->pdo->beginTransaction();
        try {
            $result = $work();
            $this->pdo->commit();
            return $result;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }
}
