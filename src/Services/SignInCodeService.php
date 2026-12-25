<?php
declare(strict_types=1);

namespace App\Services;

use App\Database;
use App\Exceptions\ConflictException;
use App\Exceptions\ForbiddenException;
use App\Exceptions\ValidationException;
use App\Models\User;
use App\Repositories\AccountEventRepository;
use App\Repositories\SignInCodeRepository;
use PDO;
use Throwable;

/**
 * SEC-12: a code from an authenticator app as a second step after the password, for the Super Admin and Admins. Off until
 * its owner turns it on under My account. Ten recovery codes open the account once each when the phone is gone, and the
 * Super Admin can turn it off for an Admin. An Admin who becomes a User again keeps it until they turn it off.
 */
final class SignInCodeService
{
    private const RECOVERY_CODES = 10;
    private readonly SignInCodeRepository $codes;

    public function __construct(private readonly PDO $pdo, private readonly AppKey $key, private readonly AccountService $accounts)
    {
        $this->codes = new SignInCodeRepository($pdo);
    }

    public static function create(): self
    {
        return new self(Database::connection(), AppKey::create(), AccountService::create());
    }

    /** @return array{key: string, link: string} a new key; nothing is saved until turnOn() sees a code made with it */
    public function start(User $user, mixed $password): array
    {
        if (!$user->isAccountManager()) {
            throw new ForbiddenException('The sign-in code is for the Super Admin and Admins');
        }
        $this->accounts->checkPassword($user, $password);
        if ($user->codeOn) {
            throw new ConflictException('The sign-in code is already on');
        }
        $key = Totp::randomText();
        return ['key' => $key, 'link' => Totp::link($key, $user->email)];
    }

    /** @return list<string> the recovery codes, shown this once: only their hashes are kept */
    public function turnOn(User $user, string $key, mixed $code, ?int $now = null): array
    {
        $step = Totp::step($key, self::digits($code), $now ?? time());
        if ($step === null) {
            throw new ValidationException('That code is not right. Check that the time on your phone is set automatically, and type the newest code');
        }
        $recovery = array_map(static fn (): string => implode('-', str_split(Totp::randomText(16), 4)), range(1, self::RECOVERY_CODES));
        $sealed = $this->key->seal($key, self::purpose($user));
        $this->pdo->beginTransaction();
        try {
            if (!$this->codes->turnOn($user->id, $sealed, $step)) {
                throw new ConflictException('The sign-in code is already on');
            }
            $this->codes->saveRecoveryCodes($user->id, array_map(self::hash(...), $recovery));
            (new AccountEventRepository($this->pdo))->record($user->id, $user->id, 'CODE_ON');
            $this->pdo->commit();
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
        return $recovery;
    }

    /** True once for each code: a code of the app, or one of the recovery codes. */
    public function accept(User $user, mixed $code, ?int $now = null): bool
    {
        $saved = $this->codes->find($user->id);
        $digits = self::digits($code);
        if (strlen($digits) === 6) {
            $key = $saved['secret'] === null ? null : $this->key->open($saved['secret'], self::purpose($user));
            if ($key === null) {
                error_log('EcoSync: the sign-in key of account ' . $user->id . ' cannot be read (var/app.key). Recovery codes still work.');
                return false;
            }
            $step = Totp::step($key, $digits, $now ?? time(), $saved['last_step']);
            return $step !== null && $this->codes->takeStep($user->id, $step);
        }
        return is_string($code) && $this->codes->takeRecoveryCode($user->id, self::hash($code));
    }

    /** Needs the password and a code, so neither a borrowed browser nor a leaked password turns it off. */
    public function turnOff(User $user, mixed $password, mixed $code): void
    {
        $this->accounts->checkPassword($user, $password);
        if (!$user->codeOn) {
            throw new ConflictException('The sign-in code is already off');
        }
        if (!$this->accept($user, $code)) {
            throw new ValidationException('That code is not right, or it was used already. Wait for the next one');
        }
        $this->codes->turnOff($user->id);
        (new AccountEventRepository($this->pdo))->record($user->id, $user->id, 'CODE_OFF');
        $this->accounts->tellCodeOff($user, 'You turned it off under My account.');
    }

    /** The Super Admin only, for an Admin who lost both the phone and the recovery codes. $user comes from manageable(). */
    public function reset(User $user, User $actor): void
    {
        if (!$actor->isSuperAdmin()) {
            throw new ForbiddenException('Only the Super Admin can turn off the sign-in code of somebody else');
        }
        if (!$this->codes->turnOff($user->id)) {
            throw new ConflictException('This account has no sign-in code');
        }
        (new AccountEventRepository($this->pdo))->record($actor->id, $user->id, 'CODE_RESET');
        $this->accounts->tellCodeOff($user, 'The Super Admin turned it off.');
    }

    public function recoveryCodesLeft(User $user): int
    {
        return $this->codes->countRecoveryCodes($user->id);
    }

    /** Six digits as people type them, "123 456" too; anything else gives ''. */
    private static function digits(mixed $code): string
    {
        $code = is_string($code) ? (string) preg_replace('/\s+/', '', $code) : '';
        return preg_match('/^\d{6}$/D', $code) === 1 ? $code : '';
    }

    /** A recovery code is 80 random bits, so a plain hash is enough: nobody can try them all. */
    private static function hash(string $code): string
    {
        return hash('sha256', (string) preg_replace('/[^A-Z2-7]/', '', strtoupper($code)));
    }

    private static function purpose(User $user): string
    {
        return "totp:{$user->id}";
    }
}
