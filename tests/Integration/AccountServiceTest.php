<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Exceptions\ConflictException;
use App\Exceptions\ForbiddenException;
use App\Exceptions\UnauthorizedException;
use App\Exceptions\ValidationException;
use App\Mail\Mailer;
use App\Models\User;
use App\Repositories\UserRepository;
use App\Services\AccountService;
use App\Services\AuthService;

/** CR-006: signing in with a user name, and getting back into an account by email. */
final class AccountServiceTest extends DatabaseTestCase
{
    private const PASSWORD = 'first-password';
    /** @var list<array{to: string, subject: string, text: string}> */
    public array $sent = [];
    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->pdo()->exec("DELETE FROM users WHERE email LIKE '%@recover.example.com'");
        $this->user = $this->auth()->signup(['full_name' => 'Rahim Khan', 'email' => 'Rahim.Khan@recover.example.com', 'password' => self::PASSWORD]);
        $this->pdo()->exec("UPDATE users SET status = 'ACTIVE' WHERE id = {$this->user->id}");
    }

    protected function tearDown(): void
    {
        $this->pdo()->exec("DELETE FROM users WHERE email LIKE '%@recover.example.com'");
        parent::tearDown();
    }

    private function auth(): AuthService
    {
        return new AuthService(new UserRepository($this->pdo()));
    }

    private function accounts(): AccountService
    {
        $mailer = new class ($this) implements Mailer {
            public function __construct(private readonly AccountServiceTest $test)
            {
            }

            public function send(string $to, string $subject, string $text): bool
            {
                $this->test->sent[] = ['to' => $to, 'subject' => $subject, 'text' => $text];
                return true;
            }
        };
        return new AccountService($this->pdo(), $mailer);
    }

    private function fresh(): User
    {
        return (new UserRepository($this->pdo()))->findById($this->user->id) ?? self::fail('the account is gone');
    }

    private function token(string $kind): string
    {
        $mail = end($this->sent);
        self::assertIsArray($mail);
        self::assertSame(1, preg_match("~/recover\\.html#$kind=([0-9a-f]{64})~", $mail['text'], $m), $mail['text']);
        return $m[1];
    }

    public function testSignsInWithTheEmailOrTheUserName(): void
    {
        self::assertSame('rahim.khan', $this->user->username, 'made from the email');
        foreach (['rahim.khan', ' Rahim.Khan ', 'rahim.khan@recover.example.com'] as $login) {
            self::assertSame($this->user->id, $this->auth()->login($login, self::PASSWORD)->id, $login);
        }
        foreach (['rahím.khan', 'rahim.khan2', '', "rahim.khan' OR 1=1"] as $login) {
            try {
                $this->auth()->login($login, self::PASSWORD);
                self::fail("$login signed in");
            } catch (UnauthorizedException $e) {
                self::assertSame('Invalid email or password', $e->getMessage());
            }
        }
    }

    public function testTheSecondPersonWithTheSameNameGetsANumber(): void
    {
        $second = $this->auth()->signup(['full_name' => 'Rahim Two', 'email' => 'rahim.khan@b.recover.example.com', 'password' => self::PASSWORD]);
        self::assertSame('rahim.khan2', $second->username);
        $this->pdo()->exec("DELETE FROM users WHERE id = {$second->id}");
    }

    public function testAResetLinkWorksOnceAndEndsTheOldPassword(): void
    {
        $this->accounts()->requestReset('rahim.khan');
        self::assertSame('rahim.khan@recover.example.com', $this->sent[0]['to']);
        self::assertStringContainsString('user name is: rahim.khan', $this->sent[0]['text'], 'the user name is recoverable too');
        $token = $this->token('reset');
        self::assertSame(0, (int) $this->pdo()->query("SELECT COUNT(*) FROM account_tokens WHERE token_hash = '$token'")->fetchColumn(), 'the link itself is not stored');

        $this->accounts()->resetPassword($token, 'second-password');
        self::assertTrue($this->fresh()->emailVerified, 'the link proved the address');
        self::assertSame($this->user->id, $this->auth()->login('rahim.khan', 'second-password')->id);
        self::assertSame('Your EcoSync password was changed', $this->sent[1]['subject']);

        try {
            $this->accounts()->resetPassword($token, 'third-password');
            self::fail('the link worked twice');
        } catch (ValidationException) {
        }
        $this->expectException(UnauthorizedException::class);
        $this->auth()->login('rahim.khan', self::PASSWORD);
    }

    public function testAnUnknownAccountGetsNoEmailAndNoError(): void
    {
        foreach (['nobody@recover.example.com', 'nobody', '', "x\0"] as $login) {
            $this->accounts()->requestReset($login);
        }
        $this->pdo()->exec("UPDATE users SET status = 'INACTIVE' WHERE id = {$this->user->id}");
        $this->accounts()->requestReset('rahim.khan');
        self::assertSame([], $this->sent);
    }

    public function testAnExpiredLinkAndAWeakPasswordAreRefused(): void
    {
        $this->accounts()->requestReset('rahim.khan');
        $token = $this->token('reset');
        try {
            $this->accounts()->resetPassword($token, 'short');
            self::fail('a weak password');
        } catch (ValidationException $e) {
            self::assertStringContainsString('8 to 72', $e->getMessage());
        }
        $this->pdo()->exec("UPDATE account_tokens SET expires_at = NOW() - INTERVAL 1 SECOND WHERE user_id = {$this->user->id}");
        $this->expectException(ValidationException::class);
        $this->accounts()->resetPassword($token, 'second-password');
    }

    public function testAVerifyLinkCannotResetAPassword(): void
    {
        $this->accounts()->sendVerification($this->fresh());
        $this->expectException(ValidationException::class);
        $this->accounts()->resetPassword($this->token('verify'), 'second-password');
    }

    public function testAtMostThreeLinksAnHour(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->accounts()->requestReset('rahim.khan');
        }
        self::assertCount(3, $this->sent);
    }

    public function testANewEmailCountsOnlyAfterItsLinkIsOpened(): void
    {
        $this->accounts()->requestReset('rahim.khan');
        $oldReset = $this->token('reset');
        self::assertTrue($this->accounts()->requestEmailChange($this->fresh(), 'New@recover.example.com', self::PASSWORD));
        self::assertSame('rahim.khan@recover.example.com', $this->fresh()->email, 'not changed yet');

        $this->accounts()->verifyEmail($this->token('verify'));
        self::assertSame('new@recover.example.com', $this->fresh()->email);
        self::assertTrue($this->fresh()->emailVerified);
        self::assertSame(['rahim.khan@recover.example.com', 'Your EcoSync email was changed'], [end($this->sent)['to'], end($this->sent)['subject']]);

        $this->expectException(ValidationException::class); // a link in the old mailbox no longer opens the account
        $this->accounts()->resetPassword($oldReset, 'second-password');
    }

    public function testAConfirmationLinkOpenedTwiceIsNoErrorAndChangesNothing(): void
    {
        self::assertTrue($this->accounts()->requestEmailChange($this->fresh(), 'new@recover.example.com', self::PASSWORD));
        $first = $this->token('verify');
        $this->accounts()->verifyEmail($first);
        $sent = count($this->sent);
        self::assertSame('new@recover.example.com', $this->accounts()->verifyEmail($first)->email);
        self::assertCount($sent, $this->sent, 'no second email');

        self::assertTrue($this->accounts()->requestEmailChange($this->fresh(), 'third@recover.example.com', self::PASSWORD));
        $this->accounts()->verifyEmail($this->token('verify'));
        try {
            $this->accounts()->verifyEmail($first);
            self::fail('an old link must not bring the old address back');
        } catch (ValidationException) {
            self::assertSame('third@recover.example.com', $this->fresh()->email);
        }
    }

    public function testChangingEmailOrPasswordNeedsTheCurrentPassword(): void
    {
        $refused = 0;
        foreach ([fn () => $this->accounts()->requestEmailChange($this->fresh(), 'new@recover.example.com', 'wrong'), fn () => $this->accounts()->changePassword($this->fresh(), null, 'second-password')] as $try) {
            try {
                $try();
            } catch (ForbiddenException) {
                $refused++;
            }
        }
        self::assertSame(2, $refused);
        self::assertSame([], $this->sent);
        $this->accounts()->changePassword($this->fresh(), self::PASSWORD, 'second-password');
        self::assertSame($this->user->id, $this->auth()->login('rahim.khan', 'second-password')->id);
    }

    public function testUserNamesAreUniqueAndWellFormed(): void
    {
        self::assertSame('rahim_k', $this->accounts()->changeUsername($this->fresh(), 'Rahim_K')->username);
        foreach (['ab', '1abc', 'a@b.co', 'has space', str_repeat('a', 31), null] as $bad) {
            try {
                $this->accounts()->changeUsername($this->fresh(), $bad);
                self::fail(var_export($bad, true) . ' was accepted');
            } catch (ValidationException) {
            }
        }
        $other = $this->auth()->signup(['full_name' => 'Other', 'email' => 'other@recover.example.com', 'password' => self::PASSWORD]);
        $this->expectException(ConflictException::class);
        $this->accounts()->changeUsername($other, 'rahim_k');
    }

    public function testAManagersResetLinkGoesToTheOwnerOnly(): void
    {
        $this->accounts()->sendResetFor($this->fresh());
        self::assertSame($this->user->email, end($this->sent)['to']);
        self::assertStringContainsString('The EcoSync team sent you this link', end($this->sent)['text']);
        self::assertSame($this->user->id, $this->accounts()->resetPassword($this->token('reset'), 'A-new-password-9')->id);

        $sent = count($this->sent);
        $this->pdo()->exec("UPDATE users SET status = 'INACTIVE' WHERE id = {$this->user->id}");
        try {
            $this->accounts()->sendResetFor($this->fresh());
            self::fail('sent to an inactive account');
        } catch (\App\Exceptions\ConflictException) {
            self::assertCount($sent, $this->sent);
        }
    }

    public function testALinkTheMailServerRefusedDoesNotCount(): void
    {
        $down = new class implements Mailer {
            public function send(string $to, string $subject, string $text): bool
            {
                return false;
            }
        };
        for ($i = 0; $i < 4; $i++) {
            try {
                (new AccountService($this->pdo(), $down))->sendResetFor($this->fresh());
                self::fail('the refusal is reported');
            } catch (ConflictException $e) {
                self::assertStringContainsString('did not accept', $e->getMessage());
            }
        }
        $this->accounts()->sendResetFor($this->fresh());
        self::assertCount(1, $this->sent, 'the next real one still goes out');
    }

    public function testAPasswordOfOnlySpacesIsRefused(): void
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('only spaces');
        AuthService::validPassword('          ');
    }
}
