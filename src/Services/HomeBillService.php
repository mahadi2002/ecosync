<?php
declare(strict_types=1);

namespace App\Services;

use App\Energy\SlabBill;
use App\Exceptions\ValidationException;
use App\Repositories\ClockRepository;
use App\Repositories\SettingsRepository;
use App\Repositories\SlabRepository;
use PDO;

/**
 * The bill of a home by BERC's monthly price steps: split() shares one meter's bill between rooms from numbers somebody
 * types in, month() does it from the energy EcoSync recorded, and says when the month reaches the next, dearer step.
 * An estimate, not the distributor's bill: meter rent, late fee and prepaid rebate are not in it.
 */
final class HomeBillService
{
    public const MAX_ROOMS = 20;
    public const MAX_KWH = 5000;

    public function __construct(
        private readonly SlabRepository $slabs,
        private readonly SettingsRepository $settings,
        private readonly ClockRepository $clocks,
    ) {
    }

    public static function create(PDO $pdo): self
    {
        return new self(new SlabRepository($pdo), new SettingsRepository($pdo), new ClockRepository($pdo));
    }

    /**
     * @param string $kwh each room's kWh of the month, such as "300,50,50"
     * @param string $common kWh nobody used alone (stairs, water pump, a shared fridge): shared equally
     * @param string $loadKw the sanctioned load on the bill, for the demand charge
     * @return array<string, mixed>
     */
    public function split(string $kwh, string $common, string $loadKw): array
    {
        $rooms = array_map(static fn (string $v): float => self::number($v, 'Each room', self::MAX_KWH), explode(',', $kwh));
        if (count($rooms) > self::MAX_ROOMS) {
            throw new ValidationException('At most ' . self::MAX_ROOMS . ' rooms');
        }
        return $this->share($this->slabs->bill(), $rooms, self::number($common, 'The shared use', self::MAX_KWH), self::number($loadKw, 'The load', 80));
    }

    /**
     * @param string|null $month "YYYY-MM"; null: the month it is in each place
     * @return list<array<string, mixed>> one per home or flat of the viewer
     */
    public function month(SpaceScope $scope, ?string $month): array
    {
        $bill = $this->slabs->bill();
        $out = [];
        foreach ($this->slabs->homes($scope) as $home) {
            $now = $this->clocks->ofSite($home['id']) ?? date('Y-m-d H:i:s');
            $range = MonthlyReportService::parseMonth($month ?? substr($now, 0, 7));
            [$from, $to] = [$range['start']->format('Y-m-d H:i:s'), $range['end']->format('Y-m-d H:i:s')];
            $rooms = $this->slabs->rooms($home['id'], $from, $to);
            $own = array_values(array_filter($rooms, static fn (array $r): bool => !$r['common']));
            if ($own === []) {
                $own = $rooms; // only shared rooms: nobody to share them between
            }
            if ($own === []) {
                continue; // no room yet
            }
            $common = $own === $rooms ? 0.0 : array_sum(array_column(array_filter($rooms, static fn (array $r): bool => $r['common']), 'kwh'));
            $result = $this->share($bill, array_column($own, 'kwh'), $common, 0.0);
            foreach ($own as $i => $room) {
                $result['rooms'][$i]['name'] = $room['name'];
            }
            $first = $this->slabs->firstHour($home['id'], $from, $to);
            $out[] = ['site_id' => $home['id'], 'name' => $home['name'], 'month' => $range['month'], ...$result,
                'forecast' => $first === null || $now > $to ? null : $this->withVat(self::forecast($bill, $result['kwh'], $first, $now, $to)) + ['since' => $first]];
        }
        return $out;
    }

    /**
     * How the month ends if the days go on as they were, and when it reaches the next price step.
     *
     * @return array{kwh: float, energy_bdt: float, per_day_kwh: float, next_step: array{at: float, rate: float, on: ?string, stay_under_per_day_kwh: float, whole: bool}|null}
     */
    public static function forecast(SlabBill $bill, float $used, string $first, string $now, string $end): array
    {
        $days = max(1.0, (strtotime($now) - strtotime($first)) / 86400); // less than a day is counted as one
        $left = max(0.0, (strtotime($end) - strtotime($now)) / 86400);
        $perDay = $used / $days;
        $next = $bill->next($used);
        $reachedIn = $next === null || $perDay <= 0 ? null : ($next['at'] - $used) / $perDay;
        return [
            'kwh' => round($used + $perDay * $left, 1),
            'energy_bdt' => round($bill->energy($used + $perDay * $left), 2),
            'per_day_kwh' => round($perDay, 2),
            'next_step' => $next === null ? null : [
                'at' => $next['at'],
                'rate' => $next['rate'],
                'on' => $reachedIn !== null && $reachedIn <= $left ? date('Y-m-d', (int) (strtotime($now) + $reachedIn * 86400)) : null,
                'stay_under_per_day_kwh' => $left > 0 ? round(($next['at'] - $used) / $left, 2) : 0.0,
                'whole' => $next['whole'],
            ],
        ];
    }

    /**
     * @param array<string, mixed> $forecast
     * @return array<string, mixed>
     */
    private function withVat(array $forecast): array
    {
        return $forecast + ['total_bdt' => round($forecast['energy_bdt'] * (1 + $this->setting('vat_percent', 5) / 100), 2)];
    }

    /**
     * @param list<float> $rooms
     * @return array<string, mixed>
     */
    private function share(SlabBill $bill, array $rooms, float $common, float $loadKw): array
    {
        $n = count($rooms);
        $total = array_sum($rooms) + $common;
        $energy = $bill->energy($total);
        $demand = $loadKw * $this->setting('home_demand_bdt_per_kw', 42);
        $vat = 1 + $this->setting('vat_percent', 5) / 100;
        $with = array_map(static fn (float $kwh): float => $kwh + $common / $n, $rooms); // shared use: the same for everybody
        $fair = array_map(static fn (float $bdt): float => ($bdt + $demand / $n) * $vat, $bill->shares($with));
        $plain = array_map(static fn (float $kwh): float => (($total > 0 ? $energy * $kwh / $total : 0.0) + $demand / $n) * $vat, $with);
        $all = round(($energy + $demand) * $vat, 2);
        [$fair, $plain] = [SlabBill::toPaisa($fair, $all), SlabBill::toPaisa($plain, $all)];
        return [
            'kwh' => round($total, 2),
            'common_kwh' => round($common, 2),
            'steps' => array_map(static fn (array $p): array => ['kwh' => round($p['kwh'], 2), 'rate' => $p['rate'], 'bdt' => round($p['bdt'], 2)], $bill->parts($total)),
            'energy_bdt' => round($energy, 2),
            'demand_bdt' => round($demand, 2),
            'vat_bdt' => round(($energy + $demand) * ($vat - 1), 2),
            'total_bdt' => $all,
            'rooms' => array_map(static fn (float $kwh, float $f, float $p): array => ['kwh' => round($kwh, 2), 'fair_bdt' => $f, 'by_kwh_bdt' => $p], $rooms, $fair, $plain),
        ];
    }

    private function setting(string $key, float $default): float
    {
        $value = $this->settings->all()[$key] ?? null;
        return is_numeric($value) && (float) $value >= 0 ? (float) $value : $default;
    }

    private static function number(string $text, string $what, float $max): float
    {
        $text = trim($text);
        if (preg_match('/^\d{1,7}(\.\d{1,3})?\z/', $text) !== 1 || (float) $text > $max) {
            throw new ValidationException("$what must be a number from 0 to " . number_format($max, 0, '.', ''));
        }
        return (float) $text;
    }
}
