<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Exceptions\ConflictException;
use App\Exceptions\EmailTakenException;
use App\Exceptions\ForbiddenException;
use App\Exceptions\NotFoundException;
use App\Exceptions\UnauthorizedException;
use App\Exceptions\ValidationException;
use App\Models\User;
use App\Exceptions\UnprocessableException;
use App\Repositories\AccountEventRepository;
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
        $this->addUser('Operator One', 'operator@ecosync.local', self::ADMIN_PASSWORD, User::USER, User::ACTIVE);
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

    private function superAdmin(): User
    {
        return $this->repository()->findById($this->superAdminId) ?? throw new \RuntimeException('no Super Admin');
    }

    private function account(int $id): User
    {
        return $this->repository()->findById($id) ?? throw new \RuntimeException("no account $id");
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

    public function testSignupCreatesAPendingUserWithALowercaseEmail(): void
    {
        $user = $this->auth()->signup($this->signupInput());

        self::assertSame(User::USER, $user->role);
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
        $this->expectException(EmailTakenException::class);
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
        $this->addUser('New Signup', 'new@ecosync.local', 'pending password', User::USER, User::PENDING);

        try {
            $this->auth()->login('new@ecosync.local', 'pending password');
            self::fail('Expected ForbiddenException');
        } catch (ForbiddenException $e) {
            self::assertMatchesRegularExpression('/waiting for approval|not active/', $e->getMessage());
        }
    }

    public function testInactiveAccountIsForbiddenEvenWithTheRightPassword(): void
    {
        $this->addUser('Old Staff', 'old@ecosync.local', 'old password', User::USER, User::INACTIVE);

        $this->expectException(ForbiddenException::class);
        $this->auth()->login('old@ecosync.local', 'old password');
    }

    public function testListUsersShowsPendingAccountsFirstThenByName(): void
    {
        $this->addUser('Zed Staff', 'zed@ecosync.local', 'x-password', User::USER, User::ACTIVE);
        $this->addUser('Amy Staff', 'amy@ecosync.local', 'x-password', User::USER, User::ACTIVE);
        $this->addUser('Bob Waiting', 'bob@ecosync.local', 'x-password', User::USER, User::PENDING);

        $names = array_column($this->auth()->listUsers($this->superAdmin()), 'full_name');

        self::assertSame(['Bob Waiting', 'Amy Staff', 'EcoSync Super Admin', 'Operator One', 'Zed Staff'], $names);
    }

    public function testApproveMovesAPendingAccountToActive(): void
    {
        $id = $this->addUser('New Signup', 'new@ecosync.local', 'pending password', User::USER, User::PENDING);

        $user = $this->auth()->changeStatus($id, 'approve', $this->superAdmin());

        self::assertSame(User::ACTIVE, $user->status);
        self::assertSame(User::ACTIVE, $this->statusOf($id));
    }

    public function testDeactivateMovesAnActiveAccountToInactive(): void
    {
        $id = $this->addUser('Old Staff', 'old@ecosync.local', 'old password', User::USER, User::ACTIVE);

        self::assertSame(User::INACTIVE, $this->auth()->changeStatus($id, 'deactivate', $this->superAdmin())->status);
    }

    public function testReactivateMovesAnInactiveAccountBackToActive(): void
    {
        $id = $this->addUser('Old Staff', 'old@ecosync.local', 'old password', User::USER, User::INACTIVE);

        self::assertSame(User::ACTIVE, $this->auth()->changeStatus($id, 'reactivate', $this->superAdmin())->status);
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
        $this->expectExceptionMessage('Action must be approve, deactivate, reactivate, reject, make_admin, make_user');
        $this->auth()->changeStatus($this->superAdminId + 1, $action, $this->superAdmin());
    }

    public function testChangeStatusOnAnUnknownUserIsNotFound(): void
    {
        $this->expectException(NotFoundException::class);
        $this->auth()->changeStatus(999, 'approve', $this->superAdmin());
    }

    public function testTheSuperAdminAccountCannotBeChanged(): void
    {
        $this->expectException(ConflictException::class);
        $this->expectExceptionMessage('The Super Admin account cannot be changed');
        $this->auth()->changeStatus($this->superAdminId, 'deactivate', $this->superAdmin());
    }

    public function testChangingAnAccountFromTheWrongStatusIsAConflictAndChangesNothing(): void
    {
        $id = $this->addUser('Staff', 'staff@ecosync.local', 'x-password', User::USER, User::INACTIVE);

        try {
            $this->auth()->changeStatus($id, 'approve', $this->superAdmin());
            self::fail('Expected ConflictException');
        } catch (ConflictException $e) {
            self::assertSame('Cannot approve this account now. Refresh the list', $e->getMessage());
        }
        self::assertSame(User::INACTIVE, $this->statusOf($id));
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
        $id = $this->repository()->create('Staff Member', 'staff@ecosync.local', 'hash', User::USER, User::PENDING);

        self::assertSame(User::PENDING, $this->repository()->findById($id)->status);
    }

    private function auditedAuth(): AuthService
    {
        return new AuthService($this->repository(), new AccountEventRepository($this->pdo()));
    }

    /** @return list<array{string, ?string, ?string}> action, actor name, target name, oldest first */
    private function events(): array
    {
        return array_reverse(array_map(
            static fn (array $e): array => [$e['action'], $e['actor'], $e['target']],
            (new AccountEventRepository($this->pdo()))->recent(50)
        ));
    }

    public function testEveryAccountActionIsAuditedOnceAndADoubleClickChangesNothing(): void
    {
        $this->pdo()->exec('DELETE FROM account_events');
        $auth = $this->auditedAuth();
        $pending = $this->addUser('Pat Pending', 'pat@ecosync.local', 'x-password', User::USER, User::PENDING);
        $spam = $this->addUser('Spam Signup', 'spam@ecosync.local', 'x-password', User::USER, User::PENDING);

        self::assertSame(User::ACTIVE, $auth->changeStatus($pending, 'approve', $this->superAdmin())->status);
        self::assertSame(User::ACTIVE, $auth->changeStatus($pending, 'approve', $this->superAdmin())->status, 'a second click is harmless');
        self::assertSame(User::INACTIVE, $auth->changeStatus($spam, 'reject', $this->superAdmin())->status, 'a sign-up that is not approved');
        self::assertSame(User::ADMIN, $auth->promoteByEmail(' PAT@ecosync.local ', $this->superAdmin())->role, 'Add admin by email');
        self::assertSame(User::ADMIN, $auth->promoteByEmail('pat@ecosync.local', $this->superAdmin())->role);
        self::assertSame(User::USER, $auth->changeStatus($pending, 'make_user', $this->superAdmin())->role, 'Remove admin');

        self::assertSame([
            ['APPROVE', 'EcoSync Super Admin', 'Pat Pending'],
            ['REJECT', 'EcoSync Super Admin', 'Spam Signup'],
            ['PROMOTE_ADMIN', 'EcoSync Super Admin', 'Pat Pending'],
            ['DEMOTE_ADMIN', 'EcoSync Super Admin', 'Pat Pending'],
        ], $this->events());
    }

    public function testOnlyTheSuperAdminAddsAnAdminAndOnlyAnActiveUser(): void
    {
        $auth = $this->auditedAuth();
        $admin = $this->account($this->addUser('An Admin', 'admin2@ecosync.local', 'x-password', User::ADMIN, User::ACTIVE));
        $this->addUser('Off User', 'off@ecosync.local', 'x-password', User::USER, User::INACTIVE);
        foreach ([
            [fn () => $auth->promoteByEmail('operator@ecosync.local', $admin), ForbiddenException::class],
            [fn () => $auth->promoteByEmail('off@ecosync.local', $this->superAdmin()), UnprocessableException::class],
            [fn () => $auth->promoteByEmail('nobody@ecosync.local', $this->superAdmin()), NotFoundException::class],
            [fn () => $auth->promoteByEmail('not an email', $this->superAdmin()), ValidationException::class],
            [fn () => $auth->promoteByEmail('superadmin@ecosync.local', $this->superAdmin()), ConflictException::class],
            [fn () => $auth->changeStatus($this->superAdminId, 'make_user', $this->superAdmin()), ConflictException::class],
        ] as $i => [$call, $expected]) {
            try {
                $call();
                self::fail("case $i: expected $expected");
            } catch (\App\Exceptions\HttpException $e) {
                self::assertInstanceOf($expected, $e, "case $i");
            }
        }
        self::assertSame(User::USER, $this->repository()->findByEmail('operator@ecosync.local')?->role);
        $this->addUser('New One', 'new1@ecosync.local', 'x-password', User::USER, User::PENDING);
        self::assertSame(1, $auth->pendingCount($this->superAdmin()), 'the header count for the Super Admin');
        self::assertSame(1, $auth->pendingCount($admin), 'and for an Admin (pending Users)');
    }

    public function testSignupWithTheOldUserChoiceAdminStillCreatesAUser(): void
    {
        // Older sign-up pages send role ADMIN for their "User" choice; nobody signs up as an Admin (CR-002).
        self::assertSame(User::USER, $this->auth()->signup($this->signupInput(['role' => User::ADMIN]))->role);
    }

    public function testLoginRecordsTheLastSignIn(): void
    {
        self::assertNull($this->repository()->findByEmail('operator@ecosync.local')?->lastLoginAt);
        $user = $this->auth()->login('operator@ecosync.local', self::ADMIN_PASSWORD);
        self::assertNotNull($user->lastLoginAt);
    }

    public function testAnAdminSeesAndManagesUserAccountsOnly(): void
    {
        $admin = $this->account($this->addUser('An Admin', 'admin@ecosync.local', 'x-password', User::ADMIN, User::ACTIVE));
        $other = $this->addUser('Other Admin', 'other-admin@ecosync.local', 'x-password', User::ADMIN, User::ACTIVE);
        $waiting = $this->addUser('Waiting User', 'waiting@ecosync.local', 'x-password', User::USER, User::PENDING);

        self::assertSame(['Waiting User', 'Operator One'], array_column($this->auth()->listUsers($admin), 'full_name'));
        self::assertSame(User::ACTIVE, $this->auth()->changeStatus($waiting, 'approve', $admin)->status);

        foreach ([[$other, 'deactivate'], [$waiting, 'make_admin'], [$admin->id, 'deactivate']] as [$id, $action]) {
            try {
                $this->auth()->changeStatus($id, $action, $admin);
                self::fail("an Admin must not $action account $id");
            } catch (ForbiddenException) {
                $this->addToAssertionCount(1);
            }
        }
        self::assertSame(User::ACTIVE, $this->statusOf($other), 'the other Admin is untouched');
    }

    public function testTheSuperAdminMakesAUserAnAdminAndBack(): void
    {
        $id = $this->addUser('Helper', 'helper@ecosync.local', 'x-password', User::USER, User::ACTIVE);
        self::assertSame(User::ADMIN, $this->auth()->changeStatus($id, 'make_admin', $this->superAdmin())->role);
        self::assertSame(User::USER, $this->auth()->changeStatus($id, 'make_user', $this->superAdmin())->role);
        $rows = array_column($this->auth()->listUsers($this->superAdmin()), null, 'email');
        self::assertSame(0, $rows['helper@ecosync.local']['spaces']);
    }

    public function testAnAccountThatOwnsASpaceOrIsNotActiveCannotBecomeAnAdmin(): void
    {
        $owner = $this->addUser('Space Owner', 'owner@ecosync.local', 'x-password', User::USER, User::ACTIVE);
        $this->pdo()->exec("INSERT INTO sites (name, type, created_by) VALUES ('Owner flat', 'FLAT', $owner)");
        $waiting = $this->addUser('Waiting', 'waiting2@ecosync.local', 'x-password', User::USER, User::PENDING);
        foreach ([[$owner, ConflictException::class], [$waiting, UnprocessableException::class]] as [$id, $expected]) {
            try {
                $this->auth()->changeStatus($id, 'make_admin', $this->superAdmin());
                self::fail('expected a refusal');
            } catch (ConflictException | UnprocessableException $e) {
                self::assertInstanceOf($expected, $e);
            }
            self::assertSame(User::USER, $this->account($id)->role);
        }
        $rows = array_column($this->auth()->listUsers($this->superAdmin()), null, 'email');
        self::assertSame(1, $rows['owner@ecosync.local']['spaces'], 'the Users page counts the Spaces, never shows them');
        $this->pdo()->exec("DELETE FROM sites WHERE name = 'Owner flat'");
    }

    public function testSignupRefusesPasswordsAndNamesThatHelpAnAttacker(): void
    {
        $bad = [
            'a very common password' => ['password' => 'Password'],
            'the email as the password' => ['email' => 'same@example.test', 'password' => 'same@example.test'],
            'a link in the name' => ['full_name' => 'Locked, open http://evil.example'],
            'a line break in the name' => ['full_name' => "A B\r\nYour account is locked"],
        ];
        foreach ($bad as $what => $input) {
            try {
                $this->auth()->signup($this->signupInput($input));
                self::fail("$what was accepted");
            } catch (\App\Exceptions\ValidationException) {
                self::assertTrue(true);
            }
        }
        self::assertSame('Md. O\'Neil-Rahman', $this->auth()->signup($this->signupInput(['full_name' => 'Md. O\'Neil-Rahman', 'email' => 'oneil@example.test']))->fullName);
    }
}
