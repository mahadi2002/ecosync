<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Exceptions\ConflictException;
use App\Exceptions\ForbiddenException;
use App\Exceptions\HttpException;
use App\Exceptions\NotFoundException;
use App\Exceptions\TooManyRequestsException;
use App\Exceptions\ValidationException;
use App\Models\User;
use App\Repositories\AccountEventRepository;
use App\Repositories\ProblemReportRepository;
use App\Repositories\UserRepository;
use App\Services\ProblemReportService;
use DateTimeImmutable;

/** "Report a problem" (CR-002): who sends, who reads, who resolves, and the audit trail. */
final class ProblemReportServiceTest extends DatabaseTestCase
{
    protected function setUp(): void
    {
        $pdo = $this->pdo();
        $pdo->exec('DELETE FROM account_events');
        $pdo->exec('DELETE FROM problem_reports');
    }

    private function service(): ProblemReportService
    {
        return new ProblemReportService(new ProblemReportRepository($this->pdo()), new AccountEventRepository($this->pdo()));
    }

    private function account(string $email, string $role = User::USER): User
    {
        $pdo = $this->pdo();
        $pdo->prepare('DELETE FROM users WHERE email = ?')->execute([$email]);
        $pdo->prepare("INSERT INTO users (full_name, email, password_hash, role, status) VALUES (?, ?, 'x', ?, 'ACTIVE')")
            ->execute([ucfirst(strtok($email, '@')), $email, $role]);
        return (new UserRepository($pdo))->findByEmail($email) ?? throw new \RuntimeException('no account');
    }

    private function superAdmin(): User
    {
        return (new UserRepository($this->pdo()))->findByEmail('superadmin@ecosync.local') ?? throw new \RuntimeException('no SA');
    }

    /** @param callable(): mixed $call */
    private static function refused(callable $call, string $expected, string $what): void
    {
        try {
            $call();
            self::fail("$what: expected $expected");
        } catch (HttpException $e) {
            self::assertInstanceOf($expected, $e, $what);
        }
    }

    public function testAUserSendsAReportAndSeesOnlyTheirOwn(): void
    {
        $rafi = $this->account('rafi@reports.test');
        $nadia = $this->account('nadia@reports.test');
        $report = $this->service()->create(['subject' => '  Cannot add my fridge ', 'message' => "It says 403.\r\nWhy?"], $rafi);
        self::assertSame(['Cannot add my fridge', "It says 403.\nWhy?", 'OPEN'], [$report['subject'], $report['message'], $report['status']]);
        $this->service()->create(['subject' => 'Other', 'message' => 'Mine'], $nadia);

        self::assertSame(['Cannot add my fridge'], array_column($this->service()->mine($rafi), 'subject'));
        self::assertArrayNotHasKey('user_email', $this->service()->mine($rafi)[0], 'no internal fields for the owner');
        self::refused(fn () => $this->service()->mine($this->superAdmin()), ForbiddenException::class, 'a manager has no "your reports"');
        self::refused(fn () => $this->service()->list($rafi), ForbiddenException::class, 'a User reads no one else\'s reports');
        self::refused(fn () => $this->service()->update((int) $report['id'], ['status' => 'RESOLVED'], $nadia), ForbiddenException::class, 'nor resolves one');
    }

    public function testInputIsCheckedAndManagersCannotSend(): void
    {
        $rafi = $this->account('rafi@reports.test');
        foreach ([[], ['subject' => 'x'], ['subject' => str_repeat('a', 121), 'message' => 'm'],
                  ['subject' => 's', 'message' => str_repeat('m', 2001)], ['subject' => ['x'], 'message' => 'm'], ['subject' => "a\x07b", 'message' => 'm']] as $i => $bad) {
            self::refused(fn () => $this->service()->create($bad, $rafi), ValidationException::class, "bad input $i");
        }
        self::refused(fn () => $this->service()->create(['subject' => 's', 'message' => 'm'], $this->superAdmin()), ForbiddenException::class, 'the Super Admin');
        self::assertSame(0, (int) $this->pdo()->query('SELECT COUNT(*) FROM problem_reports')->fetchColumn());
    }

    public function testAtMostFiveReportsAnHour(): void
    {
        $rafi = $this->account('rafi@reports.test');
        for ($i = 1; $i <= 5; $i++) {
            $this->service()->create(['subject' => "Report $i", 'message' => 'm'], $rafi);
        }
        self::refused(fn () => $this->service()->create(['subject' => 'Sixth', 'message' => 'm'], $rafi), TooManyRequestsException::class, 'the sixth');
        $later = new DateTimeImmutable('+61 minutes');
        self::assertSame('Later', $this->service()->create(['subject' => 'Later', 'message' => 'm'], $rafi, $later)['subject'], 'an hour later');
    }

    public function testAnAdminSeesUsersReportsOnlyAndEveryActionIsAudited(): void
    {
        $rafi = $this->account('rafi@reports.test');
        $admin = $this->account('helper@reports.test', User::ADMIN);
        $fromUser = (int) $this->service()->create(['subject' => 'From a User', 'message' => 'm'], $rafi)['id'];
        $this->pdo()->prepare("INSERT INTO problem_reports (user_id, subject, message) VALUES (?, 'From an Admin', 'm')")->execute([$admin->id]);
        $fromAdmin = (int) $this->pdo()->lastInsertId();

        self::assertSame(['From an Admin', 'From a User'], array_column($this->service()->list($this->superAdmin()), 'subject'), 'the Super Admin sees all, newest first');
        self::assertSame(['From a User'], array_column($this->service()->list($admin), 'subject'), 'an Admin sees User accounts\' reports');
        self::assertSame(2, $this->service()->countOpen($this->superAdmin()));
        self::assertSame(1, $this->service()->countOpen($admin));
        self::refused(fn () => $this->service()->update($fromAdmin, ['status' => 'RESOLVED'], $admin), NotFoundException::class, 'an Admin cannot touch an Admin\'s report');

        $done = $this->service()->update($fromUser, ['status' => 'RESOLVED', 'reply' => 'Fixed: you can add it now'], $admin);
        self::assertSame(['RESOLVED', 'Fixed: you can add it now', 'Helper'], [$done['status'], $done['reply'], $done['replied_by']]);
        $this->service()->update($fromUser, ['status' => 'RESOLVED'], $admin); // a double click
        self::assertSame([], array_column($this->service()->list($admin, 'OPEN'), 'subject'));
        self::assertSame(['From a User'], array_column($this->service()->list($admin, 'RESOLVED'), 'subject'));
        $this->service()->update($fromUser, ['status' => 'OPEN'], $this->superAdmin());
        self::assertSame('Fixed: you can add it now', $this->service()->mine($rafi)[0]['reply'], 'the User reads the reply');
        self::refused(fn () => $this->service()->list($admin, 'MAYBE'), ValidationException::class, 'bad filter');

        $events = array_reverse(array_map(static fn (array $e): array => [$e['action'], $e['actor'], $e['target'], $e['report_id']],
            (new AccountEventRepository($this->pdo()))->recent(20)));
        self::assertSame([
            ['REPORT_REPLY', 'Helper', 'Rafi', $fromUser],
            ['REPORT_RESOLVE', 'Helper', 'Rafi', $fromUser],
            ['REPORT_REOPEN', 'EcoSync Super Admin', 'Rafi', $fromUser],
        ], $events);
        self::assertCount(2, (new AccountEventRepository($this->pdo()))->recent(20, $admin->id), 'an Admin\'s own actions');
    }

    public function testAnAnswerIsNewUntilTheUserLooks(): void
    {
        $rafi = $this->account('rafi@reports.test');
        $other = $this->account('mitu@reports.test');
        $service = $this->service();
        $new = static fn (User $u): int => count(array_filter($service->mine($u), static fn (array $r): bool => $r['unread']));
        $id = $service->create(['subject' => 'Light switch', 'message' => 'It does not work'], $rafi)['id'];
        self::assertSame(0, $new($rafi), 'a new report is no news to its own sender');

        $service->update($id, ['reply' => 'The problem is solved', 'status' => 'RESOLVED'], $this->superAdmin());
        self::assertSame(1, $new($rafi), 'one report, answered');
        self::assertTrue($service->mine($rafi)[0]['unread']);
        self::assertSame(0, $new($other), 'nobody else is told');

        $service->markRead($other);
        self::assertSame(1, $new($rafi), "another User cannot clear it");
        $service->markRead($rafi);
        self::assertSame(0, $new($rafi));
        self::assertFalse($service->mine($rafi)[0]['unread']);

        $service->update($id, ['status' => 'RESOLVED'], $this->superAdmin());
        self::assertSame(0, $new($rafi), 'the same status again is no news');
        $service->update($id, ['status' => 'OPEN'], $this->superAdmin());
        self::assertSame(1, $new($rafi), 'opened again is');

        self::refused(fn () => $service->markRead($this->superAdmin()), ForbiddenException::class, 'managers have no reports of their own');
    }

    /** AU2-4: the second answer never replaces the first one unread. */
    public function testASecondManagersAnswerIsRefusedUntilTheySeeTheFirst(): void
    {
        $service = $this->service();
        $rafi = $this->account('rafi@reports.test');
        $id = $service->create(['subject' => 'Two answers', 'message' => 'x'], $rafi)['id'];
        $first = $this->superAdmin();
        $second = $this->account('helper@reports.test', User::ADMIN);
        $service->update($id, ['reply' => 'From the first', 'seen_reply' => null], $first);
        foreach ([['reply' => 'From the second', 'seen_reply' => null], ['reply' => 'From the second', 'status' => 'RESOLVED'], ['reply' => 'From the second', 'seen_reply' => 'from the FIRST']] as $input) {
            try {
                $service->update($id, $input, $second);
                self::fail('the first answer was replaced');
            } catch (ConflictException $e) {
                self::assertStringContainsString($first->fullName, $e->getMessage(), 'who answered');
            }
        }
        [$report] = $service->mine($rafi);
        self::assertSame(['From the first', 'OPEN'], [$report['reply'], $report['status']], 'and nothing else changed');
        self::assertSame('From the second', $service->update($id, ['reply' => 'From the second', 'seen_reply' => 'From the first'], $second)['reply'], 'after reading it');
    }
}
