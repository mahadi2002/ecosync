<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Exceptions\TooManyRequestsException;
use App\Repositories\LoginAttemptRepository;
use App\Services\LoginThrottle;
use App\Services\SignupThrottle;

/**
 * Audit M4: sign-up had no limit, and every request costs a bcrypt hash. A network address may
 * send 20 sign-ups in 15 minutes (a show booth on shared Wi-Fi stays well under it); sign-ups
 * do not use up the login allowance of the same address.
 */
final class SignupThrottleTest extends DatabaseTestCase
{
    private const IP = '203.0.113.20';

    protected function setUp(): void
    {
        $this->pdo()->exec('DELETE FROM login_attempts');
    }

    private function throttle(): SignupThrottle
    {
        return new SignupThrottle(new LoginAttemptRepository($this->pdo()));
    }

    public function testTwentySignUpsFromOneAddressAreAllowedAndTheNextIsRefused(): void
    {
        $throttle = $this->throttle();
        for ($i = 0; $i < 20; $i++) {
            $throttle->attempt(self::IP);
        }
        try {
            $throttle->attempt(self::IP);
            self::fail('the 21st sign-up in 15 minutes');
        } catch (TooManyRequestsException $e) {
            self::assertStringContainsString('Too many sign-ups', $e->getMessage());
        }
        $this->throttle()->attempt('203.0.113.21'); // another address is not affected
    }

    public function testSignUpsDoNotUseUpTheLoginAllowanceOfTheAddress(): void
    {
        for ($i = 0; $i < 20; $i++) {
            $this->throttle()->attempt(self::IP);
        }
        $login = new LoginThrottle(new LoginAttemptRepository($this->pdo()));
        for ($i = 0; $i < 11; $i++) {
            $login->attempt("person$i@example.test", self::IP); // 11 people, one failed login each: 31 rows with the sign-ups
        }
        $this->addToAssertionCount(1); // no lockout: the login limit per address (30) counts logins only
    }
}
