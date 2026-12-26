<?php

namespace App\Helpers;

use InvalidArgumentException;

final class MessHelper
{
    /**
     * Calculate exact own + half-weight guest units without binary floats.
     * Menu weights have four decimals; weighted units have six decimals.
     */
    public static function weightedMealUnits(int $ownMeal, int $guestCount, string $appliedWeight): string
    {
        if (($ownMeal !== 0 && $ownMeal !== 1) || $guestCount < 0 || $guestCount > 99) {
            throw new InvalidArgumentException('Invalid meal attendance.');
        }

        if (! preg_match('/\A\d{1,6}(?:\.\d{1,4})?\z/D', $appliedWeight)) {
            throw new InvalidArgumentException('Invalid applied menu weight.');
        }

        [$whole, $fraction] = array_pad(explode('.', $appliedWeight, 2), 2, '');
        $weightTenThousandths = ((int) $whole * 10000) + (int) str_pad($fraction, 4, '0');

        // 1 own unit = weight * 100 millionths; 1 guest = weight * 50 millionths.
        $millionths = $weightTenThousandths * (100 * $ownMeal + 50 * $guestCount);

        return intdiv($millionths, 1000000).'.'.str_pad(
            (string) ($millionths % 1000000),
            6,
            '0',
            STR_PAD_LEFT
        );
    }
    /** Convert a validated nonnegative DECIMAL(16,2) input into integer cents. */
    public static function moneyToCents(string $amount): int
    {
        if (! preg_match('/\A(?:0|[1-9]\d{0,13})(?:\.\d{1,2})?\z/D', $amount)) {
            throw new InvalidArgumentException('Invalid monetary amount.');
        }

        [$whole, $fraction] = array_pad(explode('.', $amount, 2), 2, '');

        return (int) $whole * 100 + (int) str_pad($fraction, 2, '0');
    }

    /** Convert signed integer cents to an exact MySQL DECIMAL(16,2) string. */
    public static function centsToMoney(int $cents): string
    {
        $negative = $cents < 0;
        $value = abs($cents);

        return ($negative ? '-' : '').intdiv($value, 100).'.'.str_pad((string) ($value % 100), 2, '0', STR_PAD_LEFT);
    }

    public static function negateMoney(string $amount): string
    {
        $negative = str_starts_with($amount, '-');
        $digits = $negative ? substr($amount, 1) : $amount;

        return ($negative ? '' : '-').$digits;
    }

    /** Format a signed DECIMAL string as Bangladeshi Taka without floats. */
    public static function formatMoney(string $amount): string
    {
        $negative = str_starts_with($amount, '-');
        $unsigned = $negative ? substr($amount, 1) : $amount;
        [$whole, $fraction] = array_pad(explode('.', $unsigned, 2), 2, '');
        $whole = ltrim($whole, '0') ?: '0';
        $grouped = preg_replace('/\B(?=(\d{3})+(?!\d))/', ',', $whole);
        $fraction = substr(str_pad($fraction, 2, '0'), 0, 2);

        return ($negative ? '−' : '').'৳'.$grouped.'.'.$fraction;
    }
}
