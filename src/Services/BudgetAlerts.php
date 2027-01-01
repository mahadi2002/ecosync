<?php
declare(strict_types=1);

namespace App\Services;

use App\Mail\Mailer;
use App\Mail\PhpMailer;
use App\Models\User;
use App\Repositories\UserRepository;
use DateTimeImmutable;
use PDO;
use Throwable;

/**
 * Warns a User when the month has used 80% and 100% of the budget they set: once for each in a month, in the bell and by
 * email to their own confirmed address, unless they switched those emails off. Nobody else is told. The cron job of the
 * clock calls it every minute; it looks every EVERY_MINUTES.
 */
final class BudgetAlerts
{
    public const EVERY_MINUTES = 10;
    /** With fewer days of data an email gives no forecast; the page does, and calls it an early guess. */
    public const FORECAST_DAYS = 3;

    public function __construct(private readonly PDO $pdo, private readonly Mailer $mailer)
    {
    }

    public static function create(PDO $pdo): self
    {
        return new self($pdo, PhpMailer::fromEnv());
    }

    public function afterTick(DateTimeImmutable $now): int
    {
        return (int) $now->format('i') % self::EVERY_MINUTES === 0 ? $this->run() : 0;
    }

    /** @return int the warnings given */
    public function run(): int
    {
        $users = new UserRepository($this->pdo);
        $budgets = new BudgetService($this->pdo);
        $given = 0;
        $ids = $this->pdo->query("SELECT id FROM users WHERE role = 'USER' AND status = 'ACTIVE' AND monthly_budget_bdt IS NOT NULL ORDER BY id")->fetchAll(PDO::FETCH_COLUMN);
        foreach ($ids as $id) {
            try {
                $user = $users->findById((int) $id);
                if ($user === null || $user->monthlyBudgetBdt === null) {
                    continue;
                }
                $month = $budgets->month(SpaceScope::owned($user, $this->pdo), $user->monthlyBudgetBdt);
                $level = BudgetService::level($month['share']);
                if ($level > 0 && $this->claim($user, $month['month'], $level)) {
                    $given++;
                    $this->mail($user, $month, $level);
                }
            } catch (Throwable $e) {
                error_log("EcoSync: the budget of account $id could not be checked: " . $e->getMessage()); // the others still are
            }
        }
        return $given;
    }

    /** One statement, so two jobs at once cannot both warn. The budget must still be the one that was compared. */
    private function claim(User $user, string $month, int $level): bool
    {
        // MariaDB sets the columns from left to right: "seen" needs the month as it was.
        $stmt = $this->pdo->prepare(
            'UPDATE users SET budget_alert_seen = IF(budget_alert_month <=> ?, budget_alert_seen, 0), budget_alert_month = ?, budget_alert_level = ?
             WHERE id = ? AND monthly_budget_bdt = ? AND (NOT budget_alert_month <=> ? OR budget_alert_level < ?)'
        );
        $stmt->execute([$month, $month, $level, $user->id, $user->monthlyBudgetBdt, $month, $level]);
        return $stmt->rowCount() === 1;
    }

    /** @param array<string, mixed> $month BudgetService::month() */
    private function mail(User $user, array $month, int $level): void
    {
        if (!$user->notifyEmail || !$user->emailVerified) {
            return;
        }
        $name = (new DateTimeImmutable($month['month'] . '-01'))->format('F Y');
        $bdt = static fn (float|int $n): string => 'BDT ' . number_format($n);
        $text = "Your places have used {$bdt($month['used_bdt'])} of your {$bdt($month['budget_bdt'])} budget for $name ({$month['share']}%).\n";
        $forecast = $month['forecast'];
        if ($forecast !== null && $forecast['days'] >= self::FORECAST_DAYS) {
            $text .= "If the days go on as they were, the month ends at about {$bdt($forecast['bdt'])}.\n";
            if ($forecast['stay_under_per_day_bdt'] !== null) {
                $text .= "To stay within the budget, use at most {$bdt($forecast['stay_under_per_day_bdt'])} a day from now on.\n";
            }
        }
        $text .= "\nThis is EcoSync's estimate, not your distributor's bill.\n\nSee the month:\n" . PhpMailer::appUrl() . '/monthly.html'
            . "\n\nYou get this email because you set a monthly budget. Switch these emails off under My account:\n" . PhpMailer::appUrl() . "/account.html\n\nEcoSync\n";
        $subject = $level === 100 ? "Your EcoSync budget for $name is used up" : "You have used $level% of your EcoSync budget for $name";
        $this->mailer->send($user->email, $subject, $text);
    }
}
