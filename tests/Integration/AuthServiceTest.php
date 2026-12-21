<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Exceptions\ConflictException;
use App\Exceptions\ForbiddenException;
use App\Exceptions\NotFoundException;
use App\Exceptions\UnauthorizedException;
use App\Exceptions\ValidationException;
use App\Models\User;
use App\Repositories\UserRepository;
use App\Services\AuthService;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Accounts (FR-01, FR-02, FR-03, NFR-01): signup rules, login checks, approval and status
 * changes, and the user queries behind them. Every test starts from the same three accounts.
 */
final class AuthServiceTest extends DatabaseTestCase
{
    private const SUPER_PASSWORD = 'SuperSecret-1';
    private const ADMIN_PASSWORD = 'correct horse';

    private int $superAdminId;

    protected function setUp(): void
    {
        $pdo = $this->pdo();
        $pdo->exec('DELETE FROM users');
        $this->superAdminId = $this->addUser('EcoSync Super Admin', 'superadmin@ecosync.local', self::SUPER_PASSWORD, User::SUPER_ADMIN, User::ACTIVE);
        $this->addUser('Operator One', 'operator@ecosync.local', self::ADMIN_PASSWORD, User::ADMIN, User::ACTIVE);
    }

    private function auth(): AuthService
    {
        return new AuthService(new UserRepository($this->pdo()));
    }

    private function repository(): UserRepository
    {
        return new UserRepository($this->pdo());
    }

    private function addUser(string $name, string $email, string $password, string $role, string $status): int
    {
        $this->pdo()->prepare(
            'INSERT INTO users (full_name, email, password_hash, role, super_admin_flag, status) VALUES (?, ?, ?, ?, ?, ?)'
        )->execute([$name, $email, password_hash($password, PASSWORD_DEFAULT), $role, $role === User::SUPER_ADMIN ? 1 : null, $status]);
        return (int) $this->pdo()->lastInsertId();
    }

    private function statusOf(int $id): string
    {
        $stmt = $this->pdo()->prepare('SELECT status FROM users WHERE id = ?');
        $stmt->execute([$id]);
        return (string) $stmt->fetchColumn();
    }

    /** @param array<string, mixed> $overrides */
    private function signupInput(array $overrides = []): array
    {
        return array_merge([
            'full_name' => 'Rahim Uddin',
            'email' => 'Rahim@Example.com ',
            'password' => 'a long enough password',
        ], $overrides);
    }

    public function testSignupCreatesAPendingAdminWithALowercaseEmail(): void
    {
        $user = $this->auth()->signup($this->signupInput());

        self::assertSame(User::ADMIN, $user->role);
        self::assertSame(User::PENDING, $user->status);
        self::assertSame('rahim@example.com', $user->email);
        self::assertSame('Rahim Uddin', $user->fullName);
    }

    public function testSignupStoresAHashNotThePassword(): void
    {
        $user = $this->auth()->signup($this->signupInput());

        self::assertNotSame('a long enough password', $user->passwordHash);
        self::assertTrue(password_verify('a long enough password', $user->passwordHash));
    }

    /** @return array<string, array{string, mixed}> */
    public static function invalidSignup(): array
    {
        return [
            'name one character' => ['full_name', 'R'],
            'name too long' => ['full_name', str_repeat('n', 101)],
            'email without domain' => ['email', 'rahim@'],
            'email too long' => ['email', str_repeat('a', 185) . '@x.com'],
            'password seven characters' => ['password', 'short77'],
            'password over 72 bytes' => ['password', str_repeat('p', 73)],
            'password with a null byte' => ['password', "pass\0word123"],
            'unknown role' => ['role', 'OPERATOR'],
        ];
    }

    #[DataProvider('invalidSignup')]
    public function testSignupRejectsInvalidInputAndCreatesNoAccount(string $field, mixed $value): void
    {
        $before = (int) $this->pdo()->query('SELECT COUNT(*) FROM users')->fetchColumn();

        try {
            $this->auth()->signup($this->signupInput([$field => $value]));
            self::fail('Expected ValidationException');
        } catch (ValidationException) {
            self::assertSame($before, (int) $this->pdo()->query('SELECT COUNT(*) FROM users')->fetchColumn());
        }
    }

    public function testSecondSuperAdminIsAConflict(): void
    {
        $this->expectException(ConflictException::class);
        $this->expectExceptionMessage('A Super Admin already exists');
        $this->auth()->signup($this->signupInput(['role' => User::SUPER_ADMIN]));
    }

    public function testFirstSuperAdminIsActiveAtOnce(): void
    {
        $this->pdo()->exec('DELETE FROM users WHERE role = \'SUPER_ADMIN\'');

        $user = $this->auth()->signup($this->signupInput(['role' => User::SUPER_ADMIN]));

        self::assertSame(User::ACTIVE, $user->status);
        self::assertSame(1, (int) $this->pdo()->query("SELECT super_admin_flag FROM users WHERE id = {$user->id}")->fetchColumn());
    }

    public function testSignupWithAnEmailAlreadyRegisteredIsAConflict(): void
    {
        $this->expectException(ConflictException::class);
        $this->expectExceptionMessage('This email is already registered');
        $this->auth()->signup($this->signupInput(['email' => 'operator@ecosync.local']));
    }

    public function testSignupHashesAtCost12(): void
    {
        $user = $this->auth()->signup($this->signupInput());

        self::assertSame(12, password_get_info($user->passwordHash)['options']['cost'] ?? null);
    }

    public function testLoginUpgradesAnOlderHashAndTheSamePasswordStillWorks(): void
    {
        $this->repository()->updatePassword('operator@ecosync.local', password_hash(self::ADMIN_PASSWORD, PASSWORD_DEFAULT, ['cost' => 10]));

        $loggedIn = $this->auth()->login('operator@ecosync.local', self::ADMIN_PASSWORD);

        $hash = $this->repository()->findByEmail('operator@ecosync.local')?->passwordHash ?? '';
        self::assertSame(12, password_get_info($hash)['options']['cost'] ?? null);
        // The session is stamped with the returned hash: it must be the stored one, or the next request is a 401.
        self::assertSame($hash, $loggedIn->passwordHash);
        self::assertSame('operator@ecosync.local', $this->auth()->login('operator@ecosync.local', self::ADMIN_PASSWORD)->email);
    }

    public function testAWrongPasswordLeavesAnOlderHashAsItWas(): void
    {
        $old = password_hash(self::ADMIN_PASSWORD, PASSWORD_DEFAULT, ['cost' => 10]);
        $this->repository()->updatePassword('operator@ecosync.local', $old);

        try {
            $this->auth()->login('operator@ecosync.local', 'not the password');
            self::fail('a wrong password must be refused');
        } catch (UnauthorizedException) {
        }

        self::assertSame($old, $this->repository()->findByEmail('operator@ecosync.local')?->passwordHash);
    }

    public function testTheDummyHashCostsTheSameAsARealOne(): void
    {
        $dummy = (new \ReflectionClassConstant(AuthService::class, 'DUMMY_HASH'))->getValue();

        self::assertIsString($dummy);
        self::assertSame(AuthService::HASH_OPTIONS['cost'], password_get_info($dummy)['options']['cost'] ?? null);
    }

    public function testLoginReturnsAnActiveUserWhateverTheEmailCase(): void
    {
        $user = $this->auth()->login(' Operator@EcoSync.local ', self::ADMIN_PASSWORD);

        self::assertSame('operator@ecosync.local', $user->email);
        self::assertTrue($user->isActive());
    }

    public function testLoginWithAWrongPasswordIsUnauthorized(): void
    {
        try {
            $this->auth()->login('operator@ecosync.local', 'wrong password');
            self::fail('Expected UnauthorizedException');
        } catch (UnauthorizedException $e) {
            self::assertSame('Invalid email or password', $e->getMessage());
        }
    }

    public function testLoginWithAnUnknownEmailGivesTheSameAnswerAsAWrongPassword(): void
    {
        $this->expectException(UnauthorizedException::class);
        $this->expectExceptionMessage('Invalid email or password');
        $this->auth()->login('nobody@example.com', 'whatever it is');
    }

    public function testLoginWithAMalformedEmailIsUnauthorized(): void
    {
        $this->expectException(UnauthorizedException::class);
        $this->auth()->login('not-an-email', self::ADMIN_PASSWORD);
    }

    public function testLoginRefusesAPasswordWithANullByteEvenIfItsPrefixIsRight(): void
    {
        $this->expectException(UnauthorizedException::class);
        $this->auth()->login('operator@ecosync.local', self::ADMIN_PASSWORD . "\0anything");
    }

    public function testPendingAccountIsForbiddenEvenWithTheRightPassword(): void
    {
        $this->addUser('New Signup', 'new@ecosync.local', 'pending password', User::ADMIN, User::PENDING);

        try {
            $this->auth()->login('new@ecosync.local', 'pending password');
            self::fail('Expected ForbiddenException');
        } catch (ForbiddenException $e) {
            self::assertSame('Account not active', $e->getMessage());
        }
    }

    public function testInactiveAccountIsForbiddenEvenWithTheRightPassword(): void
    {
        $this->addUser('Old Staff', 'old@ecosync.local', 'old password', User::ADMIN, User::INACTIVE);

        $this->expectException(ForbiddenException::class);
        $this->auth()->login('old@ecosync.local', 'old password');
    }

    public function testListUsersShowsPendingAccountsFirstThenByName(): void
    {
        $this->addUser('Zed Staff', 'zed@ecosync.local', 'x-password', User::ADMIN, User::ACTIVE);
        $this->addUser('Amy Staff', 'amy@ecosync.local', 'x-password', User::ADMIN, User::ACTIVE);
        $this->addUser('Bob Waiting', 'bob@ecosync.local', 'x-password', User::ADMIN, User::PENDING);

        $names = array_map(static fn (User $u): string => $u->fullName, $this->auth()->listUsers());

        self::assertSame(['Bob Waiting', 'Amy Staff', 'EcoSync Super Admin', 'Operator One', 'Zed Staff'], $names);
    }

    public function testApproveMovesAPendingAccountToActive(): void
    {
        $id = $this->addUser('New Signup', 'new@ecosync.local', 'pending password', User::ADMIN, User::PENDING);

        $user = $this->auth()->changeStatus($id, 'approve');

        self::assertSame(User::ACTIVE, $user->status);
        self::assertSame(User::ACTIVE, $this->statusOf($id));
    }

    public function testDeactivateMovesAnActiveAccountToInactive(): void
    {
        $id = $this->addUser('Old Staff', 'old@ecosync.local', 'old password', User::ADMIN, User::ACTIVE);

        self::assertSame(User::INACTIVE, $this->auth()->changeStatus($id, 'deactivate')->status);
    }

    public function testReactivateMovesAnInactiveAccountBackToActive(): void
    {
        $id = $this->addUser('Old Staff', 'old@ecosync.local', 'old password', User::ADMIN, User::INACTIVE);

        self::assertSame(User::ACTIVE, $this->auth()->changeStatus($id, 'reactivate')->status);
    }

    /** @return array<string, array{mixed}> */
    public static function badActions(): array
    {
        return ['unknown word' => ['delete'], 'empty' => [''], 'null' => [null], 'number' => [5], 'list' => [['approve']]];
    }

    #[DataProvider('badActions')]
    public function testChangeStatusRejectsAnUnknownAction(mixed $action): void
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('Action must be approve, deactivate or reactivate');
        $this->auth()->changeStatus($this->superAdminId + 1, $action);
    }

    public function testChangeStatusOnAnUnknownUserIsNotFound(): void
    {
        $this->expectException(NotFoundException::class);
        $this->auth()->changeStatus(999, 'approve');
    }

    public function testTheSuperAdminAccountCannotBeChanged(): void
    {
        $this->expectException(ConflictException::class);
        $this->expectExceptionMessage('The Super Admin account cannot be changed');
        $this->auth()->changeStatus($this->superAdminId, 'deactivate');
    }

    public function testChangingAnAccountFromTheWrongStatusIsAConflictAndChangesNothing(): void
    {
        $id = $this->addUser('Staff', 'staff@ecosync.local', 'x-password', User::ADMIN, User::ACTIVE);

        try {
            $this->auth()->changeStatus($id, 'approve');
            self::fail('Expected ConflictException');
        } catch (ConflictException $e) {
            self::assertSame('Cannot approve this account now. Refresh the list', $e->getMessage());
        }
        self::assertSame(User::ACTIVE, $this->statusOf($id));
    }

    public function testRepositoryFindByEmailReturnsNullForAnUnknownAddress(): void
    {
        self::assertNull($this->repository()->findByEmail('nobody@example.com'));
    }

    public function testRepositoryFindByIdReturnsNullForAnUnknownId(): void
    {
        self::assertNull($this->repository()->findById(999));
    }

    public function testRepositoryUpdatePasswordChangesTheLoginPassword(): void
    {
        $hash = password_hash('brand new password', PASSWORD_DEFAULT);

        self::assertTrue($this->repository()->updatePassword('operator@ecosync.local', $hash));

        $user = $this->auth()->login('operator@ecosync.local', 'brand new password');
        self::assertSame('operator@ecosync.local', $user->email);
    }

    public function testRepositoryUpdatePasswordIsFalseForAnUnknownEmail(): void
    {
        self::assertFalse($this->repository()->updatePassword('nobody@example.com', password_hash('x-password', PASSWORD_DEFAULT)));
    }

    public function testRepositoryCreateWithASecondSuperAdminFlagIsAConflict(): void
    {
        $this->expectException(ConflictException::class);
        $this->expectExceptionMessage('A Super Admin already exists');
        $this->repository()->create('Second Root', 'root2@ecosync.local', 'hash', User::SUPER_ADMIN, User::ACTIVE);
    }

    public function testRepositoryCreateReturnsTheNewId(): void
    {
        $id = $this->repository()->create('Staff Member', 'staff@ecosync.local', 'hash', User::ADMIN, User::PENDING);

        self::assertSame(User::PENDING, $this->repository()->findById($id)->status);
    }
}
