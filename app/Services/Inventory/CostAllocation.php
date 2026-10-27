<?php

namespace App\Services\Inventory;

use InvalidArgumentException;
use OverflowException;

/** Exact nonnegative proportional allocation in integer monetary minor units. */
final class CostAllocation
{
    public static function proportion(int $amount, int $quantity, int $basis): int
    {
        if ($amount < 0 || $quantity < 0 || $basis <= 0) {
            throw new InvalidArgumentException('Invalid proportional cost basis.');
        }
        [$quotient, $remainder] = self::multiplyDivide($amount, $quantity, $basis);

        return $quotient + ($remainder >= $basis - $remainder ? 1 : 0);
    }

    /**
     * @param  list<int>  $weights
     * @return list<int>
     */
    public static function split(int $amount, array $weights): array
    {
        if ($amount < 0 || count(array_filter($weights, fn (int $weight): bool => $weight < 0)) > 0) {
            throw new InvalidArgumentException('Allocation amounts and weights must be nonnegative.');
        }
        $sum = array_sum($weights);
        if ($sum <= 0) {
            if ($amount !== 0) {
                throw new InvalidArgumentException('A positive cost requires a positive allocation basis.');
            }

            return array_fill(0, count($weights), 0);
        }
        $result = $remainders = [];
        foreach ($weights as $index => $weight) {
            [$result[$index], $remainders[$index]] = self::multiplyDivide($amount, $weight, $sum);
        }
        $order = array_keys($weights);
        usort($order, fn (int $a, int $b): int => ($remainders[$b] <=> $remainders[$a]) ?: ($a <=> $b));
        $residual = $amount - array_sum($result);
        for ($i = 0; $i < $residual; $i++) {
            $result[$order[$i]]++;
        }

        return array_values($result);
    }

    /**
     * Exact a*b/divisor without overflowing the intermediate product.
     *
     * @return array{int, int}
     */
    private static function multiplyDivide(int $a, int $b, int $divisor): array
    {
        $partQuotient = intdiv($a, $divisor);
        $partRemainder = $a % $divisor;
        $quotient = $remainder = 0;
        while ($b > 0) {
            if ($b % 2 === 1) {
                if ($quotient > PHP_INT_MAX - $partQuotient) {
                    throw new OverflowException('Cost exceeds integer precision.');
                }
                $quotient += $partQuotient;
                if ($remainder >= $divisor - $partRemainder) {
                    $remainder -= $divisor - $partRemainder;
                    $quotient++;
                } else {
                    $remainder += $partRemainder;
                }
            }
            $b = intdiv($b, 2);
            if ($b === 0) {
                break;
            }
            if ($partQuotient > intdiv(PHP_INT_MAX, 2)) {
                throw new OverflowException('Cost exceeds integer precision.');
            }
            $partQuotient *= 2;
            if ($partRemainder >= $divisor - $partRemainder) {
                $partRemainder -= $divisor - $partRemainder;
                $partQuotient++;
            } else {
                $partRemainder *= 2;
            }
        }

        return [$quotient, $remainder];
    }
}
