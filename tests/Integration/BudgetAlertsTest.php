<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Mail\Mailer;
use App\Repositories\UserRepository;
use App\Services\BudgetAlerts;
use App\Services\BudgetService;
use App\Services\HomeBillService;
use App\Services\SpaceScope;

/** The monthly budget: what counts, one warning at 80% and one at 100%, and who is told. */
final class BudgetAlertsTest extends HttpApiTestCase
{
    private const PASSWORD = 'Home@Budget2027';

    private Mailer $mailer;

    protected function setUp(): void
    {
        $this->pdo()->exec('DELETE FROM login_attempts');
        $this->pdo()->exec('UPDATE users SET monthly_budget_bdt = NULL, budget_alert_month = NULL, budget_alert_level = 0, budget_alert_seen = 0');
        $this->mailer = new class implements Mailer {
            /** @var list<array{0: string, 1: string, 2: string}> */
            public array $sent = [];

            public function canReach(string $to): bool
            {
                return true;
            }

            public function send(string $to, string $subject, string $text): bool
            {
                $this->sent[] = [$to, $subject, $text];
                return true;
            }
        };
    }

    /** A User with a flat that has used $kwh since the first hour of this month. Returns [user id, site id]. */
    private function home(string $email, float $kwh): array
    {
        $this->addUser($email, self::PASSWORD);
        $pdo = $this->pdo();
        $pdo->prepare('UPDATE users SET email_verified_at = NOW() WHERE email = ?')->execute([$email]);
        $user = (new UserRepository($pdo))->findByEmail($email) ?? self::fail($email);
        $pdo->prepare("INSERT INTO sites (name, type, created_by) VALUES (?, 'FLAT', ?)")->execute(["Flat of $email", $user->id]);
        $site = (int) $pdo->lastInsertId();
        $pdo->prepare("INSERT INTO zones (site_id, name, floor, type, qr_token) VALUES (?, 'Room', '1', 'HOME_ROOM', MD5(?))")->execute([$site, $email]);
        $pdo->prepare("INSERT INTO devices (zone_id, name, category, rated_watt) VALUES (?, 'Fan', 'FAN', 75)")->execute([(int) $pdo->lastInsertId()]);
        $pdo->prepare("INSERT INTO device_energy_hours (hour_start, device_id, watt_minutes) VALUES (DATE_FORMAT(NOW(), '%Y-%m-01 00:00:00'), ?, ?)")->execute([(int) $pdo->lastInsertId(), $kwh * 60000]);
        return [$user->id, $site];
    }

    private function month(int $userId): array
    {
        $user = (new UserRepository($this->pdo()))->findById($userId) ?? self::fail('user');
        return (new BudgetService($this->pdo()))->month(SpaceScope::of($user, $this->pdo()), $user->monthlyBudgetBdt);
    }

    private function run80And100(): int
    {
        return (new BudgetAlerts($this->pdo(), $this->mailer))->run();
    }

    public function testAHomeCountsByThePriceStepsAndASolarHomeByItsNetBill(): void
    {
        [$id, $site] = $this->home('steps@budget.test', 300);
        $month = $this->month($id);
        $user = (new UserRepository($this->pdo()))->findById($id) ?? self::fail('user');
        $bill = HomeBillService::create($this->pdo())->month(SpaceScope::of($user, $this->pdo()), null)[0];
        self::assertSame('steps', $month['places'][0]['basis']);
        self::assertEqualsWithDelta($bill['total_bdt'], $month['used_bdt'], 0.001, 'the same as the home bill on the page');
        self::assertEqualsWithDelta($bill['forecast']['total_bdt'], $month['forecast']['bdt'], 0.001);
        self::assertNull($month['share'], 'no budget, no percentage');

        // With solar the steps alone are not its bill: the report's figure counts.
        $this->pdo()->exec("UPDATE sites SET solar_kw = 1 WHERE id = $site");
        $this->startServer();
        $this->logIn('steps@budget.test', self::PASSWORD);
        $report = $this->call('GET', 'api/reports/monthly.php')[2]['data'];
        $month = $this->call('GET', 'api/budget.php')[2]['data'];
        self::assertSame($report['net'] === null || $report['net']['bdt'] === null ? 'energy' : 'net', $month['places'][0]['basis']);
        self::assertEqualsWithDelta($report['net']['bdt'] ?? $report['totals']['bdt'], $month['used_bdt'], 0.001);
        self::assertGreaterThan($month['used_bdt'] - 0.001, $month['forecast']['bdt']);
    }

    public function testAMonthWithoutDataHasNoForecastAndNoWarning(): void
    {
        $this->addUser('empty@budget.test', self::PASSWORD);
        $this->pdo()->exec("UPDATE users SET monthly_budget_bdt = 1 WHERE email = 'empty@budget.test'");
        $user = (new UserRepository($this->pdo()))->findByEmail('empty@budget.test') ?? self::fail('user');
        $month = $this->month($user->id);
        self::assertSame([false, 0, null], [$month['has_data'], $month['share'], $month['forecast']]);
        self::assertSame(0, $this->run80And100());
    }

    public function testOneWarningAt80AndOneAt100AndANewBudgetStartsAgain(): void
    {
        [$id] = $this->home('warn@budget.test', 300);
        [$quiet] = $this->home('quiet@budget.test', 300); // the same use, no budget
        $users = new UserRepository($this->pdo());
        $budgets = new BudgetService($this->pdo());
        $used = $this->month($id)['used_bdt'];

        $users->setMonthlyBudget($id, (int) ceil($used * 2));
        self::assertSame(0, $this->run80And100(), 'half used');
        $users->setMonthlyBudget($id, (int) ceil($used / 0.85));
        self::assertSame(1, $this->run80And100());
        self::assertSame(0, $this->run80And100(), 'told once');
        self::assertCount(1, $this->mailer->sent);
        [$to, $subject, $text] = $this->mailer->sent[0];
        self::assertSame('warn@budget.test', $to);
        self::assertStringContainsString('80%', $subject);
        self::assertStringContainsString('not your distributor\'s bill', $text);
        self::assertStringContainsString('/account.html', $text, 'how to switch it off');

        $user = $users->findById($id) ?? self::fail('user');
        self::assertSame([80, true], [$budgets->notice($user)['level'] ?? null, $budgets->notice($user)['unread'] ?? null]);
        $budgets->markSeen($user, 80);
        self::assertFalse($budgets->notice($user)['unread'] ?? null);

        // More use reaches the whole budget: new again, in the same month.
        $this->pdo()->exec("UPDATE device_energy_hours h JOIN devices d ON d.id = h.device_id JOIN zones z ON z.id = d.zone_id JOIN sites s ON s.id = z.site_id SET h.watt_minutes = h.watt_minutes * 2 WHERE s.created_by = $id");
        self::assertSame(1, $this->run80And100());
        self::assertStringContainsString('used up', $this->mailer->sent[1][1]);
        self::assertSame([100, true], [$budgets->notice($user)['level'] ?? null, $budgets->notice($user)['unread'] ?? null]);
        $budgets->markSeen($user, 80); // the bell was opened before the second warning came
        self::assertTrue($budgets->notice($user)['unread'] ?? null);

        $users->setMonthlyBudget($id, $user->monthlyBudgetBdt);
        self::assertNotNull($budgets->notice($user), 'the same budget saved again changes nothing');
        $users->setMonthlyBudget($id, (int) ceil($used * 50));
        self::assertNull($budgets->notice($users->findById($id) ?? self::fail('user')), 'a budget with room again');
        self::assertSame(0, $this->run80And100());
        self::assertNull($budgets->notice($users->findById($quiet) ?? self::fail('user')));

        // Last month's warning is not this month's.
        $users->setMonthlyBudget($id, 1);
        $this->pdo()->exec("UPDATE users SET budget_alert_month = '2020-01', budget_alert_level = 100, budget_alert_seen = 100 WHERE id = $id");
        self::assertNull($budgets->notice($users->findById($id) ?? self::fail('user')));
        self::assertSame(1, $this->run80And100());
        self::assertTrue($budgets->notice($users->findById($id) ?? self::fail('user'))['unread'] ?? null);
    }

    public function testNoEmailWhenSwitchedOffOrNotConfirmedButTheBellKnows(): void
    {
        [$off] = $this->home('off@budget.test', 300);
        [$new] = $this->home('new@budget.test', 300);
        $users = new UserRepository($this->pdo());
        $users->setMonthlyBudget($off, 1);
        $users->setMonthlyBudget($new, 1);
        $users->setNotifyEmail($off, false);
        $this->pdo()->exec("UPDATE users SET email_verified_at = NULL WHERE id = $new");
        self::assertSame(2, $this->run80And100());
        self::assertSame([], $this->mailer->sent);
        self::assertSame(100, (new BudgetService($this->pdo()))->notice($users->findById($off) ?? self::fail('user'))['level'] ?? null);
    }

    public function testTheApi(): void
    {
        $this->startServer();
        self::assertSame(401, $this->call('GET', 'api/budget.php')[0]);
        [$id] = $this->home('api@budget.test', 300);
        $csrf = $this->logIn('api@budget.test', self::PASSWORD);
        self::assertSame(400, $this->call('GET', 'api/budget.php?month=soon')[0]);
        self::assertSame(400, $this->call('GET', 'api/budget.php?month[]=2026-11')[0]);
        self::assertNull($this->call('GET', 'api/notifications.php')[2]['data']['budget']);
        self::assertSame(200, $this->call('PATCH', 'api/account.php', ['action' => 'budget', 'monthly_budget_bdt' => 100], $csrf)[0]);
        $budget = $this->call('GET', 'api/budget.php')[2]['data'];
        self::assertSame(100, $budget['budget_bdt']);
        self::assertGreaterThan(100, $budget['share']);
        self::assertSame(1, $this->run80And100());
        self::assertTrue($this->call('GET', 'api/notifications.php')[2]['data']['budget']['unread']);
        self::assertSame(400, $this->call('PATCH', 'api/notifications.php', ['budget_seen' => 50], $csrf)[0]);
        self::assertSame(403, $this->call('PATCH', 'api/notifications.php', ['budget_seen' => 100])[0], 'without the form token');
        self::assertFalse($this->call('PATCH', 'api/notifications.php', ['budget_seen' => 100], $csrf)[2]['data']['budget']['unread']);

        self::assertTrue($this->call('GET', 'api/account.php')[2]['data']['notify_email']);
        self::assertSame(['notify_email' => false], $this->call('PATCH', 'api/account.php', ['action' => 'notify', 'on' => false], $csrf)[2]['data']);
        self::assertFalse((new UserRepository($this->pdo()))->findById($id)?->notifyEmail);
    }
}
