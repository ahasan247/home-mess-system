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
}
