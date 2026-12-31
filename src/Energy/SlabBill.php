<?php
declare(strict_types=1);

namespace App\Energy;

use InvalidArgumentException;

/**
 * A home's monthly bill by price steps (BERC class LT-A), and a fair way to share it. Pure arithmetic, no database.
 *
 * The steps are telescopic: each kWh costs the price of the step it falls in, so kWh 401 costs more but the first 400
 * stay as they were. A month within the lifeline limit pays the lifeline price for all of it instead.
 *
 * shares() is serial cost sharing (Moulin and Shenker, 1992). Everybody first pays an equal part of what the bill would be
 * if all used as little as the smallest user; the others then share the next part among themselves, and so on. The
 * shares add up to the bill, equal users pay the same, and what a user pays does not change when somebody who already
 * uses more uses even more: whoever pushes the meter into a dearer step pays for it.
 */
final class SlabBill
{
    /**
     * @param non-empty-list<array{upto: float, rate: float}> $slabs in rising order; the last one has no real end
     * @param array{upto: float, rate: float}|null $lifeline
     */
    public function __construct(private readonly array $slabs, private readonly ?array $lifeline = null)
    {
    }

    /** BDT for the energy of a month. */
    public function energy(float $kwh): float
    {
        return array_sum(array_column($this->parts($kwh), 'bdt'));
    }

    /** @return list<array{from: float, to: float, kwh: float, rate: float, bdt: float}> the steps the month reached */
    public function parts(float $kwh): array
    {
        if ($this->lifeline !== null && $kwh <= $this->lifeline['upto']) {
            return $kwh <= 0 ? [] : [['from' => 0.0, 'to' => $this->lifeline['upto'], 'kwh' => $kwh, 'rate' => $this->lifeline['rate'], 'bdt' => $kwh * $this->lifeline['rate']]];
        }
        return $this->telescope($kwh);
    }

    /**
     * The next price step above $kwh, or null on the last one. whole = true at the lifeline limit: past it the new price
     * counts for every kWh of the month, not only for the ones above it.
     *
     * @return array{at: float, rate: float, whole: bool}|null
     */
    public function next(float $kwh): ?array
    {
        if ($this->lifeline !== null && $kwh <= $this->lifeline['upto']) {
            return ['at' => $this->lifeline['upto'], 'rate' => $this->slabs[0]['rate'], 'whole' => true];
        }
        foreach ($this->slabs as $i => $slab) {
            if ($kwh <= $slab['upto']) {
                return isset($this->slabs[$i + 1]) ? ['at' => $slab['upto'], 'rate' => $this->slabs[$i + 1]['rate'], 'whole' => false] : null;
            }
        }
        return null;
    }

    /**
     * Each user's part of the energy charge.
     *
     * @param array<int, float> $kwh user => kWh
     * @return array<int, float> user => BDT, not rounded; adds up to energy(array_sum($kwh))
     */
    public function shares(array $kwh): array
    {
        if ($kwh !== [] && min($kwh) < 0) {
            throw new InvalidArgumentException('kWh cannot be negative');
        }
        // One price list for the whole month: a building over the lifeline limit has no lifeline part.
        $total = array_sum($kwh);
        $cost = $this->lifeline !== null && $total <= $this->lifeline['upto']
            ? fn (float $x): float => $x * $this->lifeline['rate']
            : fn (float $x): float => array_sum(array_column($this->telescope($x), 'bdt'));
        asort($kwh);
        $shares = [];
        $share = 0.0;
        $paid = 0.0; // the cost up to the level everybody still left has reached
        $below = 0.0; // kWh of the users who are done
        $left = count($kwh);
        foreach ($kwh as $user => $used) {
            $reached = $cost($below + $left * $used);
            $share += ($reached - $paid) / $left;
            $shares[$user] = $share;
            $paid = $reached;
            $below += $used;
            $left--;
        }
        ksort($shares);
        return $shares;
    }

    /**
     * Rounds to whole paisa so that the parts add up to $total: the largest remainders get the paisa left. The caller
     * gives the total it shows, already rounded: half a paisa rounded twice could end one paisa apart.
     *
     * @param array<int, float> $amounts
     * @param float $total the sum of $amounts, rounded to 2 decimals
     * @return array<int, float>
     */
    public static function toPaisa(array $amounts, float $total): array
    {
        $paisa = array_map(static fn (float $a): int => (int) floor($a * 100 + 1e-6), $amounts);
        $rest = array_map(static fn (float $a, int $p): float => $a * 100 - $p, $amounts, $paisa);
        $keys = array_keys($amounts);
        arsort($rest);
        foreach (array_slice(array_keys($rest), 0, max(0, (int) round($total * 100) - array_sum($paisa))) as $i) {
            $paisa[$keys[$i]]++;
        }
        return array_map(static fn (int $p): float => $p / 100, $paisa);
    }

    /** @return list<array{from: float, to: float, kwh: float, rate: float, bdt: float}> */
    private function telescope(float $kwh): array
    {
        $parts = [];
        $from = 0.0;
        foreach ($this->slabs as $slab) {
            if ($kwh <= $from) {
                break;
            }
            $in = min($kwh, $slab['upto']) - $from;
            $parts[] = ['from' => $from, 'to' => $slab['upto'], 'kwh' => $in, 'rate' => $slab['rate'], 'bdt' => $in * $slab['rate']];
            $from = $slab['upto'];
        }
        return $parts;
    }
}
