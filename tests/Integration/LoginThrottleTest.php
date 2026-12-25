<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Exceptions\TooManyRequestsException;
use App\Repositories\LoginAddressRepository;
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
        $this->pdo()->exec('DELETE FROM login_addresses');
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

    /** X4: 20 wrong passwords from 20 addresses close the account for new places, and never for its owner's. */
    public function testGuessingFromManyAddressesDoesNotLockTheOwnerOut(): void
    {
        $throttle = $this->throttle();
        for ($i = 1; $i <= 20; $i++) {
            $throttle->attempt('ada@example.com', "198.51.100.$i", true);
        }
        foreach (['ada@example.com', ' ADA@example.com'] as $email) {
            try {
                $throttle->attempt($email, '198.51.100.99', true);
                self::fail('the 21st address was let through');
            } catch (TooManyRequestsException $e) {
                self::assertStringStartsWith('Too many login attempts for this account from other places.', $e->getMessage());
            }
        }
        self::assertSame(20, $this->attemptsStored());

        $throttle->attempt('ada@example.com', self::IP);
        $throttle->attempt('ben@example.com', '198.51.100.99', true);
        self::assertSame(22, $this->attemptsStored());
        $this->failWithin($throttle, 'ada@example.com', 4);
        $this->expectException(TooManyRequestsException::class); // five from one place stay the limit there
        $throttle->attempt('ada@example.com', self::IP);
    }

    /** One computer can use 2^64 addresses of its IPv6 network: they share one count. IPv4 written the IPv6 way stays IPv4. */
    public function testAnIpv6NetworkCountsAsOneAddress(): void
    {
        $throttle = $this->throttle();
        for ($i = 1; $i <= 5; $i++) {
            $throttle->attempt('ada@example.com', "2001:db8:1:2::$i");
        }
        $throttle->attempt('ada@example.com', '2001:db8:1:3::1');
        foreach ([1, 2, 3, 4, 5, 6] as $i) {
            $throttle->attempt('ada@example.com', "::ffff:203.0.113.$i");
        }
        self::assertSame('203.0.113.6', LoginAttemptRepository::network('::ffff:203.0.113.6'));
        $this->expectException(TooManyRequestsException::class);
        $throttle->attempt('ada@example.com', '2001:db8:1:2:ffff::9');
    }

    public function testAnAddressIsKnownForItsAccountOnlyAndFor90Days(): void
    {
        $places = new LoginAddressRepository($this->pdo());
        [$one, $two] = array_map('intval', $this->pdo()->query('SELECT id FROM users ORDER BY id LIMIT 2')->fetchAll(\PDO::FETCH_COLUMN));
        $places->remember($one, self::IP);
        $places->remember($one, self::IP);
        $places->remember($one, '2001:db8:1:2:aaaa::1');
        self::assertTrue($places->knows($one, self::IP));
        self::assertSame([true, false], [$places->knowsAny($one), $places->knowsAny($two)]);
        self::assertTrue($places->knows($one, '2001:db8:1:2:bbbb::9'), 'the same home');
        self::assertFalse($places->knows($one, '2001:db8:1:3::1'));
        self::assertFalse($places->knows($one, '203.0.113.11'));
        self::assertFalse($places->knows($two, self::IP));
        $this->pdo()->exec('UPDATE login_addresses SET seen_at = NOW() - INTERVAL 91 DAY');
        self::assertFalse($places->knows($one, self::IP));
        $places->remember($two, self::IP);
        self::assertSame(1, (int) $this->pdo()->query('SELECT COUNT(*) FROM login_addresses')->fetchColumn(), 'old ones are deleted');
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

    public function testASuccessfulLoginOverIpv6ResetsTheCountToo(): void
    {
        foreach (['2001:db8:1:2:aaaa::1', '::ffff:203.0.113.10'] as $ip) {
            $this->failWithin($this->throttle(), 'a@example.com', 5, $ip);
            (new LoginAttemptRepository($this->pdo()))->clear(self::hash('a@example.com'), $ip, 15);
            self::assertSame(0, $this->attemptsStored(), $ip);
        }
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
