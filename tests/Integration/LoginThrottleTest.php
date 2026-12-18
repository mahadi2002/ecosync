<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Exceptions\TooManyRequestsException;
use App\Repositories\LoginAttemptRepository;
use App\Services\LoginThrottle;

/**
 * NFR-01: lockout after too many failed logins, the wait it reports, and the reset after a
 * successful login. Real database rows, real NOW(): old rows are inserted with an age.
 */
final class LoginThrottleTest extends DatabaseTestCase
{
    private const IP = '203.0.113.10';

    protected function setUp(): void
    {
        $this->pdo()->exec('DELETE FROM login_attempts');
    }

    private function throttle(): LoginThrottle
    {
        return new LoginThrottle(new LoginAttemptRepository($this->pdo()));
    }

    private function attemptsStored(): int
    {
        return (int) $this->pdo()->query('SELECT COUNT(*) FROM login_attempts')->fetchColumn();
    }

    private static function hash(string $email): string
    {
        return hash('sha256', strtolower(trim($email)));
    }

    /** Puts a failed attempt into the table as if it had happened $secondsAgo seconds ago. */
    private function insertOldAttempt(string $email, string $ip, int $secondsAgo): void
    {
        $this->pdo()->prepare('INSERT INTO login_attempts (email_hash, ip, attempted_at) VALUES (?, ?, NOW() - INTERVAL ? SECOND)')
            ->execute([self::hash($email), $ip, $secondsAgo]);
    }

    private function failWithin(LoginThrottle $throttle, string $email, int $times, string $ip = self::IP): void
    {
        for ($i = 0; $i < $times; $i++) {
            $throttle->attempt($email, $ip);
        }
    }

    public function testFiveFailedLoginsAreAllowed(): void
    {
        $this->failWithin($this->throttle(), 'ada@example.com', 5);

        self::assertSame(5, $this->attemptsStored());
    }

    public function testTheSixthLoginAttemptForOneEmailIsRefused(): void
    {
        $throttle = $this->throttle();
        $this->failWithin($throttle, 'ada@example.com', 5);

        $this->expectException(TooManyRequestsException::class);
        $throttle->attempt('ada@example.com', self::IP);
    }

    public function testARefusedAttemptIsNotStoredSoItDoesNotExtendTheWait(): void
    {
        $throttle = $this->throttle();
        $this->failWithin($throttle, 'ada@example.com', 5);

        for ($i = 0; $i < 2; $i++) {
            try {
                $throttle->attempt('ada@example.com', self::IP);
                self::fail('Expected TooManyRequestsException');
            } catch (TooManyRequestsException) {
                // still locked
            }
        }

        self::assertSame(5, $this->attemptsStored());
    }

    public function testTheRefusalSaysHowManyMinutesToWait(): void
    {
        $throttle = $this->throttle();
        $this->failWithin($throttle, 'ada@example.com', 5);

        try {
            $throttle->attempt('ada@example.com', self::IP);
            self::fail('Expected TooManyRequestsException');
        } catch (TooManyRequestsException $e) {
            self::assertSame('Too many login attempts. Try again in 15 minutes', $e->getMessage());
            self::assertGreaterThan(840, $e->retryAfter);
            self::assertLessThanOrEqual(900, $e->retryAfter);
        }
    }

    public function testTheRefusalUsesTheSingularWhenOneMinuteIsLeft(): void
    {
        // Five attempts made 14.5 minutes ago: the lock ends in about 30 seconds.
        for ($i = 0; $i < 5; $i++) {
            $this->insertOldAttempt('ada@example.com', self::IP, 870);
        }

        try {
            $this->throttle()->attempt('ada@example.com', self::IP);
            self::fail('Expected TooManyRequestsException');
        } catch (TooManyRequestsException $e) {
            self::assertSame('Too many login attempts. Try again in 1 minute', $e->getMessage());
            self::assertLessThanOrEqual(60, $e->retryAfter);
        }
    }

    public function testAttemptsOlderThanFifteenMinutesNoLongerCount(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->insertOldAttempt('ada@example.com', self::IP, 16 * 60);
        }

        $this->throttle()->attempt('ada@example.com', self::IP);

        self::assertSame(6, $this->attemptsStored(), 'the expired rows stay until a successful login clears them');
    }

    public function testEmailsAreCountedWithoutCaseOrSpaces(): void
    {
        $throttle = $this->throttle();
        $this->failWithin($throttle, 'Ada@Example.com', 3);
        $this->failWithin($throttle, ' ada@example.com ', 2);

        $this->expectException(TooManyRequestsException::class);
        $throttle->attempt('ADA@example.com', self::IP);
    }

    public function testAnotherEmailFromTheSameAddressHasItsOwnCount(): void
    {
        $throttle = $this->throttle();
        $this->failWithin($throttle, 'ada@example.com', 5);

        $throttle->attempt('ben@example.com', self::IP);

        self::assertSame(6, $this->attemptsStored());
    }

    public function testTheSameEmailFromAnotherAddressHasItsOwnCount(): void
    {
        $throttle = $this->throttle();
        $this->failWithin($throttle, 'ada@example.com', 5, '198.51.100.7');

        $throttle->attempt('ada@example.com', self::IP);

        self::assertSame(6, $this->attemptsStored());
    }

    public function testThirtyAttemptsFromOneAddressAreAllowedForDifferentEmails(): void
    {
        $throttle = $this->throttle();
        for ($i = 1; $i <= 30; $i++) {
            $throttle->attempt("student{$i}@example.com", self::IP);
        }

        self::assertSame(30, $this->attemptsStored());
    }

    public function testThe31stAttemptFromOneAddressIsRefusedWhateverTheEmail(): void
    {
        $throttle = $this->throttle();
        for ($i = 1; $i <= 30; $i++) {
            $throttle->attempt("student{$i}@example.com", self::IP);
        }

        $this->expectException(TooManyRequestsException::class);
        $throttle->attempt('student31@example.com', self::IP);
    }

    public function testASuccessfulLoginResetsTheCountForThatEmail(): void
    {
        $throttle = $this->throttle();
        $this->failWithin($throttle, 'ada@example.com', 5);

        $throttle->clear('ada@example.com', self::IP);
        $this->failWithin($throttle, 'ada@example.com', 5);

        self::assertSame(5, $this->attemptsStored());
    }

    public function testASuccessfulLoginDoesNotResetAnotherEmailOnTheSameAddress(): void
    {
        $throttle = $this->throttle();
        $this->failWithin($throttle, 'ada@example.com', 5);
        $this->failWithin($throttle, 'ben@example.com', 5);

        $throttle->clear('ben@example.com', self::IP);

        $this->expectException(TooManyRequestsException::class);
        $throttle->attempt('ada@example.com', self::IP);
    }

    public function testClearAlsoDeletesExpiredAttemptsOfEveryone(): void
    {
        $this->insertOldAttempt('old@example.com', '198.51.100.9', 16 * 60);

        $this->throttle()->clear('ada@example.com', self::IP);

        self::assertSame(0, $this->attemptsStored());
    }

    public function testRepositoryRecentCountsOnlyTheGivenEmailWhenAsked(): void
    {
        $repo = new LoginAttemptRepository($this->pdo());
        $repo->add(self::hash('ada@example.com'), self::IP);
        $repo->add(self::hash('ada@example.com'), self::IP);
        $repo->add(self::hash('ben@example.com'), self::IP);

        self::assertSame(3, $repo->recent(self::IP, 15)['count']);
        self::assertSame(2, $repo->recent(self::IP, 15, self::hash('ada@example.com'))['count']);
    }

    public function testRepositoryRemoveDeletesOneAttempt(): void
    {
        $repo = new LoginAttemptRepository($this->pdo());
        $id = $repo->add(self::hash('ada@example.com'), self::IP);
        $repo->add(self::hash('ada@example.com'), self::IP);

        $repo->remove($id);

        self::assertSame(1, $this->attemptsStored());
    }

    public function testRepositoryRecentIsEmptyForAnAddressWithNoAttempts(): void
    {
        self::assertSame(['count' => 0, 'wait' => 0], (new LoginAttemptRepository($this->pdo()))->recent('192.0.2.1', 15));
    }
}
