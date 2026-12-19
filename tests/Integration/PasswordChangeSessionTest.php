<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Repositories\UserRepository;

/** SCRUM-108: a session opened with the old password is refused once the password changes. */
final class PasswordChangeSessionTest extends HttpApiTestCase
{
    private const EMAIL = 'pw-change@test.local';

    protected function setUp(): void
    {
        $this->pdo()->exec('DELETE FROM login_attempts');
        $this->addAdmin(self::EMAIL, 'Old#Pass123');
        $this->startServer();
    }

    public function testOldSessionIsRefusedAfterPasswordChange(): void
    {
        $this->logIn(self::EMAIL, 'Old#Pass123');
        [$status] = $this->call('GET', 'api/zones.php');
        self::assertSame(200, $status, 'session works before the change');
        $oldCookie = $this->cookie;

        // What php database/set_password.php does.
        self::assertTrue((new UserRepository($this->pdo()))
            ->updatePassword(self::EMAIL, password_hash('New#Pass456', PASSWORD_DEFAULT)));

        $this->cookie = $oldCookie;
        [$status] = $this->call('GET', 'api/zones.php');
        self::assertSame(401, $status, 'old session must be refused');

        // The same cookie stays refused, and a new login with the new password works.
        $this->cookie = $oldCookie;
        [, , $me] = $this->call('GET', 'api/auth/me.php');
        self::assertNull($me['data']['user'], 'me.php shows nobody logged in');
        $this->cookie = '';
        $this->logIn(self::EMAIL, 'New#Pass456');
        [$status] = $this->call('GET', 'api/zones.php');
        self::assertSame(200, $status, 'new session works');
    }

    public function testUnchangedPasswordKeepsTheSession(): void
    {
        $this->logIn(self::EMAIL, 'Old#Pass123');
        for ($i = 0; $i < 2; $i++) {
            [$status] = $this->call('GET', 'api/zones.php');
            self::assertSame(200, $status);
        }
    }
}
