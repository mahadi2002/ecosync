<?php
declare(strict_types=1);

namespace App\Services;

use App\Exceptions\ValidationException;
use App\Models\User;
use App\Repositories\ClockRepository;
use DateTimeImmutable;
use DateTimeZone;
use PDO;

/**
 * What a User's month costs so far, how it ends if the days go on as they were, and when it reaches their budget.
 * The monthly page, the bell and the warning emails all use month(), so they cannot disagree.
 * A home or flat without solar and battery counts by the official price steps with VAT, as its paper bill does; any other
 * place by its net bill (MonthlyReportService), or the cost of its energy when it has no flow data.
 */
final class BudgetService
{
    public const LEVELS = [100, 80]; // percent of the budget, the highest first

    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * @param string|null $month "YYYY-MM"; null: the month it is on the clock the viewer's pages show
     * @return array{month: string, budget_bdt: ?int, used_bdt: float, share: ?int, has_data: bool,
     *     places: list<array{name: string, used_bdt: float, basis: string}>,
     *     forecast: array{bdt: float, days: int, budget_on: ?string, per_day_bdt: float, stay_under_per_day_bdt: ?float}|null}
     */
    public function month(SpaceScope $scope, ?int $budget, ?string $month = null): array
    {
        $now = $this->now($scope);
        $month ??= substr($now, 0, 7);
        $range = MonthlyReportService::parseMonth($month);
        [$first, $end] = [$range['start']->format('Y-m-d H:i:s'), $range['end']->format('Y-m-d H:i:s')];
        $running = $now >= $first && $now <= $end;
        $homes = array_column(HomeBillService::create($this->pdo)->month($scope, $month), null, 'site_id');

        $places = [];
        $used = $total = 0.0;
        $days = 0;
        foreach ($this->places($scope) as $place) {
            $home = $place['own_power'] ? null : ($homes[$place['id']] ?? null);
            if ($home !== null) {
                [$bdt, $basis, $ends, $since] = [(float) $home['total_bdt'], 'steps', $home['forecast']['total_bdt'] ?? null, $home['forecast']['since'] ?? null];
            } else {
                $report = MonthlyReportService::create(SpaceScope::sites([$place['id']]))->report($month);
                $net = $report['net']['bdt'] ?? null;
                [$bdt, $basis] = $net === null ? [(float) $report['totals']['bdt'], 'energy'] : [(float) $net, 'net'];
                $busy = array_values(array_filter($report['days'], static fn (array $d): bool => $d['kwh'] > 0));
                $since = $running && $busy !== [] ? $busy[0]['date'] . ' 00:00:00' : null;
                $ends = $since === null ? null : self::straightOn($bdt, $since, $now, $end);
            }
            if ($bdt === 0.0 && $since === null) {
                continue; // nothing recorded there this month
            }
            $places[] = ['name' => $place['name'], 'used_bdt' => round($bdt, 2), 'basis' => $basis];
            $used += $bdt;
            $total += $ends ?? $bdt;
            $days = max($days, $since === null ? 0 : (int) ceil(max(1.0, self::days($since, $now))));
        }
        // Selling more solar than buying: a month that costs nothing, never a budget below zero.
        [$used, $total] = [max(0.0, $used), max(0.0, $total)];
        return [
            'month' => $month,
            'budget_bdt' => $budget,
            'used_bdt' => round($used, 2),
            'share' => $budget === null ? null : (int) floor(round($used / $budget * 100, 6)), // 79.9% is not 80% yet
            'has_data' => $places !== [],
            'places' => $places,
            'forecast' => $running && $days > 0 ? self::forecast($used, $total, $budget, $days, $now, $end) : null,
        ];
    }

    /** The warning a share of the budget calls for: 100, 80 or 0. */
    public static function level(?int $share): int
    {
        foreach (self::LEVELS as $level) {
            if ($share !== null && $share >= $level) {
                return $level;
            }
        }
        return 0;
    }

    /**
     * @return array{bdt: float, days: int, budget_on: ?string, per_day_bdt: float, stay_under_per_day_bdt: ?float}
     */
    public static function forecast(float $used, float $total, ?int $budget, int $days, string $now, string $end): array
    {
        $left = max(0.0, self::days($now, $end));
        $perDay = $left > 0 ? ($total - $used) / $left : 0.0;
        $in = $budget !== null && $used < $budget && $perDay > 0 ? ($budget - $used) / $perDay : null;
        return [
            'bdt' => round($total, 2),
            'days' => $days,
            'budget_on' => $in !== null && $in <= $left ? date('Y-m-d', (int) (strtotime($now) + $in * 86400)) : null,
            'per_day_bdt' => round($perDay, 2),
            // Less than BDT 1 a day is no advice.
            'stay_under_per_day_bdt' => $budget !== null && $left >= 1 && ($budget - $used) / $left >= 1 ? round(($budget - $used) / $left, 2) : null,
        ];
    }

    /**
     * The warning the bell shows: the one of the running month, until the month ends or the budget changes.
     *
     * @return array{month: string, level: int, budget_bdt: int, unread: bool}|null
     */
    public function notice(User $user): ?array
    {
        if ($user->monthlyBudgetBdt === null) {
            return null;
        }
        $stmt = $this->pdo->prepare('SELECT budget_alert_month AS month, budget_alert_level AS level, budget_alert_seen AS seen FROM users WHERE id = ?');
        $stmt->execute([$user->id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row === false || (int) $row['level'] === 0 || $row['month'] !== substr($this->now(SpaceScope::owned($user, $this->pdo)), 0, 7)) {
            return null;
        }
        return ['month' => (string) $row['month'], 'level' => (int) $row['level'], 'budget_bdt' => $user->monthlyBudgetBdt, 'unread' => (int) $row['level'] > (int) $row['seen']];
    }

    /** $level: the warning that was on screen, so one that came after it stays new. */
    public function markSeen(User $user, mixed $level): void
    {
        if (!in_array($level, self::LEVELS, true)) {
            throw new ValidationException('budget_seen must be 80 or 100');
        }
        $this->pdo->prepare('UPDATE users SET budget_alert_seen = GREATEST(budget_alert_seen, LEAST(budget_alert_level, ?)) WHERE id = ?')->execute([$level, $user->id]);
    }

    /** @return list<array{id: int, name: string, own_power: bool}> own_power: solar or a battery, so the price steps alone do not give its bill */
    private function places(SpaceScope $scope): array
    {
        return array_map(static fn (array $r): array => ['id' => (int) $r['id'], 'name' => (string) $r['name'], 'own_power' => (int) $r['own_power'] === 1], $this->pdo->query(
            'SELECT id, name, (COALESCE(solar_kw, 0) > 0 OR COALESCE(battery_kwh, 0) > 0) AS own_power
             FROM sites WHERE parked_for IS NULL AND ' . $scope->sql('id') . ' ORDER BY id'
        )->fetchAll(PDO::FETCH_ASSOC));
    }

    private function now(SpaceScope $scope): string
    {
        $clocks = new ClockRepository($this->pdo);
        return $clocks->time($clocks->forScope($scope)) ?? (new DateTimeImmutable('now', new DateTimeZone('Asia/Dhaka')))->format('Y-m-d H:i:s');
    }

    /** The cost at the end if every day costs the same as the days since $since; less than one day counts as one. */
    private static function straightOn(float $used, string $since, string $now, string $end): float
    {
        return $used + $used / max(1.0, self::days($since, $now)) * max(0.0, self::days($now, $end));
    }

    private static function days(string $from, string $to): float
    {
        return (strtotime($to) - strtotime($from)) / 86400;
    }
}
