<?php

namespace App\Helpers;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

final class MessHelper
{
    public const CUTOVER_DATE = '2026-12-31';
    public const CUTOVER_MONTH = '2026-12';

    /** The historical 1–30 December totals are not regular January transactions. */
    public static function cutoverBaselines(): \Illuminate\Support\Collection
    {
        if (! Schema::hasTable('meal_cutover_baselines')) {
            return collect();
        }

        return DB::table('meal_cutover_baselines')->orderBy('member_id')->get()
            ->keyBy('member_id');
    }

    /** January's row is the serialization lock for both cutover writes and closing. */
    public static function cutoverWritable(bool $lock = false): bool
    {
        $query = DB::table('monthly_periods')->where('period_month', '2027-01-01');
        $january = $lock ? $query->lockForUpdate()->first() : $query->first();
        if (! $january || $january->status !== 'open'
            || DB::table('monthly_periods')->where('period_month', '>', '2027-01-01')
                ->where('status', 'closed')->exists()) {
            return false;
        }

        $baseline = self::cutoverBaselines();
        return $baseline->isNotEmpty()
            && DB::table('opening_member_balances')->where('period_id', $january->id)
                ->whereIn('member_id', $baseline->keys()->all())->count() === $baseline->count();
    }

    public static function assertCutoverWritable(bool $lock = true): void
    {
        if (! self::cutoverWritable($lock)) {
            throw ValidationException::withMessages([
                'date' => 'December 31 requires the historical baseline and an open January. Ask Admin to complete the opening setup or reopen closed months.',
            ]);
        }
    }

    public static function assertCutoverMember(int $memberId): void
    {
        if (! self::cutoverBaselines()->has($memberId)) {
            throw ValidationException::withMessages([
                'member_id' => 'This member is not in the December cutover baseline.',
            ]);
        }
    }

    /** Admin retains all privileges; the appointed manager only shares meal operations. */
    public static function canManageMealOperations(?object $actor): bool
    {
        return $actor !== null && $actor->status === 'active'
            && ($actor->role === 'admin' || ($actor->is_manager ?? false));
    }

    /**
     * Recheck the current assignment under row locks inside a write transaction.
     * Lock the user before the manager slot, matching the transfer lock order.
     */
    public static function lockMealActor(int $actorId, bool $operatorOnly = false): object
    {
        $actor = DB::table('users')->where('id', $actorId)->lockForUpdate()
            ->first(['id', 'role', 'status']);
        abort_unless($actor && $actor->status === 'active', 403);

        $actor->is_manager = false;
        if ($actor->role !== 'admin') {
            $manager = DB::table('mess_manager')->where('id', 1)->lockForUpdate()->first(['manager_user_id']);
            $actor->is_manager = $manager && (int) $manager->manager_user_id === $actorId;
        }

        abort_unless(! $operatorOnly || self::canManageMealOperations($actor), 403);

        return $actor;
    }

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

    /** Parse signed DECIMAL(16,2), including negative carry-forward balances. */
    public static function signedMoneyToCents(string $amount): int
    {
        $negative = str_starts_with($amount, '-');
        $cents = self::moneyToCents($negative ? substr($amount, 1) : $amount);

        return $negative ? -$cents : $cents;
    }

    /** Parse DECIMAL(20,6) exactly, with an overflow guard for PHP integers. */
    public static function unitsToMicros(string $units): int
    {
        if (! preg_match('/\A\d{1,14}(?:\.\d{1,6})?\z/D', $units)) {
            throw new InvalidArgumentException('Invalid weighted meal units.');
        }

        [$whole, $fraction] = array_pad(explode('.', $units, 2), 2, '');
        $wholeInt = (int) $whole;
        if ($wholeInt > intdiv(PHP_INT_MAX - 999999, 1000000)) {
            throw new InvalidArgumentException('Meal unit total exceeds supported range.');
        }

        return ($wholeInt * 1000000) + (int) str_pad($fraction, 6, '0');
    }

    public static function microsToUnits(int $micros): string
    {
        if ($micros < 0) {
            throw new InvalidArgumentException('Meal units cannot be negative.');
        }

        return intdiv($micros, 1000000).'.'.str_pad(
            (string) ($micros % 1000000), 6, '0', STR_PAD_LEFT
        );
    }

    /**
     * Exact floor(a*b/divisor) and its remainder without overflowing a*b.
     * Preconditions: a >= 0 and 0 <= b <= divisor, divisor > 0.
     */
    private static function multiplyDivide(int $a, int $b, int $divisor): array
    {
        if ($a < 0 || $b < 0 || $divisor < 1 || $b > $divisor) {
            throw new InvalidArgumentException('Invalid allocation operands.');
        }

        $bits = [];
        for ($remaining = $a; $remaining > 0; $remaining = intdiv($remaining, 2)) {
            $bits[] = $remaining % 2;
        }

        $quotient = 0;
        $remainder = 0;

        for ($i = count($bits) - 1; $i >= 0; $i--) {
            $quotient *= 2;

            if ($remainder >= $divisor - $remainder) {
                $remainder -= $divisor - $remainder;
                $quotient++;
            } else {
                $remainder += $remainder;
            }

            if ($bits[$i] === 1) {
                if ($remainder >= $divisor - $b) {
                    $remainder -= $divisor - $b;
                    $quotient++;
                } else {
                    $remainder += $b;
                }
            }
        }

        return [$quotient, $remainder];
    }

    /**
     * Largest-remainder allocation: sum(costs) === expense to the last paisa.
     * Ties are resolved by ascending member ID for reproducible results.
     *
     * @param array<int, int> $unitsByMember Exact six-decimal units in millionths
     * @return array<int, int> Allocated cost in cents
     */
    public static function allocateMealCents(int $expenseCents, array $unitsByMember): array
    {
        if ($expenseCents < 0) {
            throw new InvalidArgumentException('Bazar expense cannot be negative.');
        }

        $totalUnits = 0;
        foreach ($unitsByMember as $units) {
            if ($units < 0 || $units > PHP_INT_MAX - $totalUnits) {
                throw new InvalidArgumentException('Invalid total meal units.');
            }
            $totalUnits += $units;
        }

        if ($expenseCents > 0 && $totalUnits === 0) {
            throw new InvalidArgumentException('Meal costs cannot be allocated without attendance.');
        }

        $costs = array_fill_keys(array_keys($unitsByMember), 0);
        if ($expenseCents === 0) {
            return $costs;
        }

        $ranks = [];
        $assigned = 0;

        foreach ($unitsByMember as $memberId => $units) {
            [$base, $remainder] = self::multiplyDivide($expenseCents, $units, $totalUnits);
            $costs[$memberId] = $base;
            $assigned += $base;
            $ranks[] = ['member_id' => (int) $memberId, 'remainder' => $remainder];
        }

        usort($ranks, fn (array $a, array $b): int =>
            ($b['remainder'] <=> $a['remainder']) ?: ($a['member_id'] <=> $b['member_id'])
        );

        $unassigned = $expenseCents - $assigned;
        for ($i = 0; $i < $unassigned; $i++) {
            $costs[$ranks[$i]['member_id']]++;
        }

        return $costs;
    }

}
