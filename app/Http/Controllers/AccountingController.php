<?php

namespace App\Http\Controllers;

use App\Helpers\MessHelper;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AccountingController extends Controller
{
    private const START_MONTH = '2027-01';
    private const MAX_MONTHS = 240;

    public function index(Request $request): View
    {
        $month = $this->monthFromRequest($request);
        $actor = $request->attributes->get('mess_user');
        $admin = $actor->role === 'admin' && $actor->status === 'active';

        $months = $this->buildProjection($month);
        $current = $months[$month];
        $rows = array_values($current['members']);

        if ($actor->status !== 'active') {
            $rows = array_values(array_filter($rows,
                fn (array $row): bool => $row['member_id'] === (int) $actor->id
            ));
        }

        $historical = $admin ? $this->historicalMembers() : collect();
        $openingPeriod = DB::table('monthly_periods')
            ->where('period_month', '2027-01-01')
            ->first(['id', 'status']);

        $openingRows = $openingPeriod
            ? DB::table('opening_member_balances')->where('period_id', $openingPeriod->id)
                ->get(['member_id', 'meal_balance', 'evidence_note', 'verified_by'])
                ->keyBy('member_id')
            : collect();

        $stored = $current['period_id']
            ? DB::table('monthly_meal_summaries')
                ->where('period_id', $current['period_id'])->first(['calculated_at', 'calculated_by'])
            : null;

        return view('accounting.index', [
            'month' => $month,
            'current' => $current,
            'rows' => $rows,
            'actor' => $actor,
            'admin' => $admin,
            'openingRows' => $openingRows,
            'historical' => $historical,
            'openingPeriod' => $openingPeriod,
            'stored' => $stored,
            'readOnly' => $actor->status !== 'active',
        ]);
    }

    public function saveOpeningMeals(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'balances' => ['required', 'array', 'max:200'],
            'balances.*' => ['required', 'array:meal_balance,evidence_note'],
            'balances.*.meal_balance' => ['required', 'regex:/\A-?(?:0|[1-9]\d{0,13})(?:\.\d{1,2})?\z/D'],
            'balances.*.evidence_note' => ['nullable', 'string', 'max:500'],
        ]);

        $actorId = (int) $request->attributes->get('mess_user')->id;

        DB::transaction(function () use ($request, $data, $actorId): void {
            $this->lockAdmin($actorId);

            $period = DB::table('monthly_periods')
                ->where('period_month', '2027-01-01')
                ->lockForUpdate()->first();

            abort_unless($period && $period->status === 'open', 403,
                'January 2027 must be open before saving opening balances.');

            // Signed opening changes could invalidate later closed balances.
            if (DB::table('monthly_periods')
                ->where('period_month', '>', '2027-01-01')
                ->where('status', 'closed')->exists()) {
                throw ValidationException::withMessages([
                    'balances' => 'Reopen subsequent closed periods before changing January openings.',
                ]);
            }

            $historical = $this->historicalMembers()->keyBy('id');
            $submittedIds = array_keys($data['balances']);

            foreach ($submittedIds as $memberId) {
                if (! ctype_digit((string) $memberId) || ! $historical->has((int) $memberId)) {
                    throw ValidationException::withMessages([
                        'balances' => 'Opening balances contain an invalid or ineligible member.',
                    ]);
                }
            }

            if (count($submittedIds) !== $historical->count()) {
                throw ValidationException::withMessages([
                    'balances' => 'Provide an opening balance for every member present at the 2026 cutover.',
                ]);
            }

            $existing = DB::table('opening_member_balances')
                ->where('period_id', $period->id)->orderBy('member_id')
                ->lockForUpdate()->get()->keyBy('member_id');

            foreach ($data['balances'] as $memberId => $row) {
                $memberId = (int) $memberId;
                $amount = MessHelper::centsToMoney(
                    MessHelper::signedMoneyToCents($row['meal_balance'])
                );
                $note = trim((string) ($row['evidence_note'] ?? ''));
                if ($amount !== '0.00' && $note === '') {
                    throw ValidationException::withMessages([
                        'balances' => 'Provide an evidence note for every nonzero opening balance.',
                    ]);
                }

                $before = $existing->get($memberId);
                $previous = $before ? [
                    'meal_balance' => $before->meal_balance,
                    'evidence_note' => $before->evidence_note,
                    'verified_by' => $before->verified_by,
                ] : null;

                $fields = [
                    'meal_balance' => $amount,
                    'evidence_note' => $note ?: null,
                    'verified_by' => $actorId,
                    'verified_at' => now(),
                    'updated_at' => now(),
                ];

                if ($before) {
                    DB::table('opening_member_balances')->where('id', $before->id)->update($fields);
                    $id = (int) $before->id;
                } else {
                    $id = DB::table('opening_member_balances')->insertGetId($fields + [
                        'period_id' => $period->id,
                        'member_id' => $memberId,
                        'house_due' => '0.00', // House opening is independently configured later.
                        'entered_by' => $actorId,
                        'created_at' => now(),
                    ]);
                }

                $this->audit($request, $actorId, $period->id, 'meal.opening.verified',
                    'opening_member_balances', $id, $previous,
                    ['member_id' => $memberId, 'meal_balance' => $amount,
                        'evidence_note' => $note ?: null, 'verified_by' => $actorId]);
            }
        }, 3);

        return redirect()->route('accounting.index', ['month' => '2027-01'])
            ->with('status', 'January signed meal openings saved and verified. House and fund openings remain separate.');
    }

    public function recalculate(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'month' => ['required', 'date_format:Y-m'],
        ]);
        $month = $this->validatedMonth($data['month']);
        $actorId = (int) $request->attributes->get('mess_user')->id;

        $updated = DB::transaction(function () use ($request, $month, $actorId): int {
            $this->lockAdmin($actorId);

            // The requested period is created only when explicitly recalculating.
            DB::table('monthly_periods')->insertOrIgnore([
                'period_month' => $month.'-01',
                'status' => 'open',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            // Lock months before reading the underlying meal, Bazar and ledger data.
            // Those writers use the same monthly_periods lock to serialize edits.
            $periods = DB::table('monthly_periods')
                ->where('period_month', '>=', '2027-01-01')
                ->orderBy('period_month')
                ->lockForUpdate()->get(['id', 'period_month', 'status']);

            $latest = $periods->max('period_month');
            $through = $latest && substr($latest, 0, 7) > $month
                ? substr($latest, 0, 7) : $month;

            $plans = $this->buildProjection($through);
            foreach ($plans as $plan) {
                if (! empty($plan['missing_openings'])) {
                    throw ValidationException::withMessages([
                        'month' => 'Verify every January 2027 opening meal balance before saving monthly summaries.',
                    ]);
                }
                if ($plan['unallocated_cents'] > 0) {
                    throw ValidationException::withMessages([
                        'month' => 'Cannot allocate '.$plan['month'].' Bazar expense without weighted attendance.',
                    ]);
                }
            }

            $updated = 0;
            foreach ($periods as $period) {
                $key = substr($period->period_month, 0, 7);
                if (! isset($plans[$key])) {
                    continue;
                }

                $plan = $plans[$key];
                if ($period->status === 'closed') {
                    // Closed periods are immutable. A source change must be corrected
                    // through the month reopening workflow (Phase 7).
                    $stored = DB::table('monthly_meal_summaries')
                        ->where('period_id', $period->id)->first();

                    if (! $stored || (string) $stored->bazar_expense !== $plan['expense']
                        || (string) $stored->total_weighted_units !== $plan['total_units']
                        || (string) $stored->allocated_total_cost !== $plan['allocated']) {
                        throw ValidationException::withMessages([
                            'month' => 'A closed period no longer matches its accounting snapshot. Reopen it first.',
                        ]);
                    }

                    $oldMembers = DB::table('monthly_member_summaries')
                        ->where('period_id', $period->id)
                        ->get(['member_id', 'meal_units', 'meal_opening', 'meal_credits', 'meal_cost', 'meal_closing'])
                        ->keyBy('member_id');

                    if ($oldMembers->count() !== count($plan['members'])) {
                        throw ValidationException::withMessages([
                            'month' => 'A closed period member snapshot differs from current calculations.',
                        ]);
                    }

                    foreach ($plan['members'] as $row) {
                        $saved = $oldMembers->get($row['member_id']);
                        if (! $saved) {
                            throw ValidationException::withMessages([
                                'month' => 'A closed period has an incomplete member snapshot.',
                            ]);
                        }
                        foreach (['meal_units' => 'units', 'meal_opening' => 'opening',
                            'meal_credits' => 'credits', 'meal_cost' => 'cost',
                            'meal_closing' => 'closing'] as $field => $keyName) {
                            if ((string) $saved->$field !== $row[$keyName]) {
                                throw ValidationException::withMessages([
                                    'month' => 'A closed period balance changed. Reopen that month before recalculating.',
                                ]);
                            }
                        }
                    }

                    continue;
                }

                $this->storeSummary($request, $period, $plan, $actorId);
                $updated++;
            }

            return $updated;
        }, 3);

        return redirect()->route('accounting.index', ['month' => $month])
            ->with('status', $updated.' open accounting month(s) recalculated. Later open months received refreshed carry-forward balances.');
    }

    private function buildProjection(string $through): array
    {
        $this->validatedMonth($through);
        $lastDay = CarbonImmutable::parse($through.'-01')->endOfMonth()->toDateString();

        $users = DB::table('users')
            ->select('id', 'name', 'role', 'status', 'joined_on', 'created_at')
            ->where(function ($query) use ($lastDay): void {
                $query->where('joined_on', '<=', $lastDay)
                    ->orWhere(function ($sub) use ($lastDay): void {
                        $sub->whereNull('joined_on')
                            ->whereDate('created_at', '<=', $lastDay);
                    });
            })
            ->orderBy('id')->get();

        $periods = DB::table('monthly_periods')
            ->whereBetween('period_month', ['2027-01-01', $through.'-01'])
            ->get(['id', 'period_month', 'status'])
            ->keyBy(fn ($period) => substr($period->period_month, 0, 7));

        $periodIds = $periods->pluck('id')->all();
        $units = [];
        $credits = [];
        $expenses = [];

        if ($periodIds) {
            $mealRows = DB::table('meal_attendance as a')
                ->join('meal_sessions as s', 's.id', '=', 'a.meal_session_id')
                ->whereIn('s.period_id', $periodIds)
                ->groupBy('s.period_id', 'a.member_id')
                ->select('s.period_id', 'a.member_id')
                ->selectRaw('SUM(a.weighted_units) AS units')
                ->selectRaw('SUM(a.own_meal) AS own_count')
                ->selectRaw('SUM(a.guest_count) AS guest_count')
                ->get();

            foreach ($mealRows as $row) {
                $units[(int) $row->period_id][(int) $row->member_id] = [
                    'units' => (string) $row->units,
                    'own' => (int) $row->own_count,
                    'guests' => (int) $row->guest_count,
                ];
            }

            $creditRows = DB::table('account_ledger_entries')
                ->whereIn('period_id', $periodIds)
                ->where('account_type', 'meal')
                ->whereNotNull('member_id')
                ->where(function ($query): void {
                    $query->where(function ($sub): void {
                        $sub->whereIn('source_type', ['bazar', 'manual_deposit'])
                            ->whereIn('entry_kind', ['bazar_credit', 'deposit_credit', 'reversal']);
                    })->orWhereIn('entry_kind', ['adjustment', 'settlement_offset', 'settlement_cash']);
                })
                ->groupBy('period_id', 'member_id')
                ->select('period_id', 'member_id')
                ->selectRaw('SUM(amount) AS credits')
                ->get();

            foreach ($creditRows as $row) {
                $credits[(int) $row->period_id][(int) $row->member_id] = (string) $row->credits;
            }

            $expenseRows = DB::table('bazar_entries')
                ->whereIn('period_id', $periodIds)
                ->where('status', 'active')
                ->groupBy('period_id')
                ->select('period_id')
                ->selectRaw('SUM(amount) AS expense')
                ->get();

            foreach ($expenseRows as $row) {
                $expenses[(int) $row->period_id] = (string) $row->expense;
            }
        }

        $januaryId = $periods->get('2027-01')?->id;
        $openings = $januaryId
            ? DB::table('opening_member_balances')->where('period_id', $januaryId)
                ->get(['member_id', 'meal_balance', 'verified_by'])->keyBy('member_id')
            : collect();

        $carry = [];
        $plans = [];
        $missingCutoverOpenings = [];
        $start = CarbonImmutable::parse('2027-01-01');
        $end = CarbonImmutable::parse($through.'-01');

        for ($cursor = $start; $cursor <= $end; $cursor = $cursor->addMonth()) {
            $month = $cursor->format('Y-m');
            $period = $periods->get($month);
            $periodId = $period?->id;
            $last = $cursor->endOfMonth()->toDateString();
            $rows = [];
            $memberUnits = [];
            $missing = [];

            foreach ($users as $user) {
                $memberId = (int) $user->id;
                if ($user->joined_on && $user->joined_on > $last) {
                    continue;
                }

                $raw = $periodId ? ($units[$periodId][$memberId] ?? null) : null;
                $unitMicros = MessHelper::unitsToMicros($raw['units'] ?? '0.000000');
                $memberUnits[$memberId] = $unitMicros;

                $openingCents = $month === '2027-01'
                    ? MessHelper::signedMoneyToCents(
                        (string) ($openings->get($memberId)?->meal_balance ?? '0.00')
                    )
                    : ($carry[$memberId] ?? 0);

                if ($month === '2027-01' && $this->isCutoverMember($user)
                    && (! $openings->has($memberId) || $openings->get($memberId)->verified_by === null)) {
                    $missing[] = $memberId;
                }

                $creditCents = $periodId
                    ? MessHelper::signedMoneyToCents($credits[$periodId][$memberId] ?? '0.00')
                    : 0;

                $rows[$memberId] = [
                    'member_id' => $memberId,
                    'name' => $user->name,
                    'status' => $user->status,
                    'own_meals' => $raw['own'] ?? 0,
                    'guest_meals' => $raw['guests'] ?? 0,
                    'units' => MessHelper::microsToUnits($unitMicros),
                    'opening' => MessHelper::centsToMoney($openingCents),
                    'credits' => MessHelper::centsToMoney($creditCents),
                    'cost' => '0.00',
                    'closing' => '0.00',
                    '_opening_cents' => $openingCents,
                    '_credits_cents' => $creditCents,
                ];
            }

            $expense = $periodId ? ($expenses[$periodId] ?? '0.00') : '0.00';
            $expenseCents = MessHelper::moneyToCents((string) $expense);
            $totalMicros = 0;

            foreach ($memberUnits as $value) {
                if ($value > PHP_INT_MAX - $totalMicros) {
                    throw new \OverflowException('Total weighted units exceed supported range.');
                }
                $totalMicros += $value;
            }

            $unallocated = $expenseCents > 0 && $totalMicros === 0 ? $expenseCents : 0;
            $costs = $unallocated ? array_fill_keys(array_keys($memberUnits), 0)
                : MessHelper::allocateMealCents($expenseCents, $memberUnits);

            $allocatedCents = 0;
            $newCarry = [];

            foreach ($rows as $memberId => &$row) {
                $costCents = $costs[$memberId] ?? 0;
                $allocatedCents += $costCents;
                $closing = $row['_opening_cents'] + $row['_credits_cents'] - $costCents;
                $row['cost'] = MessHelper::centsToMoney($costCents);
                $row['closing'] = MessHelper::centsToMoney($closing);
                $newCarry[$memberId] = $closing;
                unset($row['_opening_cents'], $row['_credits_cents']);
            }
            unset($row);

            $carry = $newCarry;
            if ($month === '2027-01') {
                $missingCutoverOpenings = $missing;
            }
            $totalUnits = MessHelper::microsToUnits($totalMicros);
            $rate = $totalMicros > 0
                ? $this->preciseRate(MessHelper::centsToMoney($expenseCents), $totalUnits)
                : null;

            $plans[$month] = [
                'month' => $month,
                'period_id' => $periodId,
                'period_status' => $period?->status ?? 'not_started',
                'expense' => MessHelper::centsToMoney($expenseCents),
                'total_units' => $totalUnits,
                'meal_rate' => $rate,
                'allocated' => MessHelper::centsToMoney($allocatedCents),
                'unallocated_cents' => $expenseCents - $allocatedCents,
                'difference' => MessHelper::centsToMoney($expenseCents - $allocatedCents),
                'missing_openings' => $missingCutoverOpenings,
                'members' => $rows,
            ];
        }

        return $plans;
    }

    private function preciseRate(string $expense, string $units): string
    {
        $result = DB::selectOne(
            'SELECT CAST(ROUND(CAST(? AS DECIMAL(35,20)) / '
            .'NULLIF(CAST(? AS DECIMAL(26,6)), 0), 12) AS DECIMAL(28,12)) AS rate',
            [$expense, $units]
        );

        return (string) $result->rate;
    }

    private function storeSummary(Request $request, object $period, array $plan, int $actorId): void
    {
        $now = now();
        DB::table('monthly_meal_summaries')->upsert([[
            'period_id' => $period->id,
            'bazar_expense' => $plan['expense'],
            'total_weighted_units' => $plan['total_units'],
            'precise_meal_rate' => $plan['meal_rate'],
            'allocated_total_cost' => $plan['allocated'],
            'rounding_difference' => $plan['difference'],
            'calculated_at' => $now,
            'calculated_by' => $actorId,
            'created_at' => $now,
            'updated_at' => $now,
        ]], ['period_id'], [
            'bazar_expense', 'total_weighted_units', 'precise_meal_rate',
            'allocated_total_cost', 'rounding_difference',
            'calculated_at', 'calculated_by', 'updated_at',
        ]);

        $batch = [];
        foreach ($plan['members'] as $row) {
            $batch[] = [
                'period_id' => $period->id,
                'member_id' => $row['member_id'],
                'meal_units' => $row['units'],
                'meal_opening' => $row['opening'],
                'meal_credits' => $row['credits'],
                'meal_cost' => $row['cost'],
                'meal_closing' => $row['closing'],
                'calculated_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        if ($batch) {
            DB::table('monthly_member_summaries')->upsert($batch,
                ['period_id', 'member_id'],
                ['meal_units', 'meal_opening', 'meal_credits', 'meal_cost',
                    'meal_closing', 'calculated_at', 'updated_at']
            );
        }

        $this->audit($request, $actorId, $period->id, 'meal.month.recalculated',
            'monthly_meal_summaries', (int) $period->id, null, [
                'period' => $plan['month'],
                'bazar_expense' => $plan['expense'],
                'total_units' => $plan['total_units'],
                'precise_meal_rate' => $plan['meal_rate'],
                'allocated_cost' => $plan['allocated'],
                'member_count' => count($plan['members']),
            ]);
    }

    private function monthFromRequest(Request $request): string
    {
        $value = $request->query('month', now('Asia/Dhaka')->format('Y-m'));
        if (! is_string($value)) {
            throw ValidationException::withMessages(['month' => 'Invalid month format.']);
        }

        return $this->validatedMonth($value);
    }

    private function validatedMonth(string $value): string
    {
        if (! preg_match('/\A[2-9]\d{3}-(?:0[1-9]|1[0-2])\z/D', $value)) {
            throw ValidationException::withMessages(['month' => 'Select a valid YYYY-MM month.']);
        }

        $month = $value < self::START_MONTH ? self::START_MONTH : $value;
        $start = 2027 * 12;
        $index = ((int) substr($month, 0, 4)) * 12 + ((int) substr($month, 5, 2)) - 1;
        if ($index - $start >= self::MAX_MONTHS) {
            throw ValidationException::withMessages(['month' => 'Month is outside the supported accounting range.']);
        }

        return $month;
    }

    private function isCutoverMember(object $user): bool
    {
        return ($user->joined_on !== null && $user->joined_on < '2027-01-01')
            || ($user->joined_on === null && $user->created_at !== null
                && substr((string) $user->created_at, 0, 10) < '2027-01-01');
    }

    private function historicalMembers(): \Illuminate\Support\Collection
    {
        return DB::table('users')
            ->where(function ($query): void {
                $query->where('joined_on', '<', '2027-01-01')
                    ->orWhere(function ($sub): void {
                        $sub->whereNull('joined_on')->whereDate('created_at', '<', '2027-01-01');
                    });
            })
            ->orderBy('name')->orderBy('id')
            ->get(['id', 'name', 'role', 'joined_on', 'created_at']);
    }

    private function lockAdmin(int $actorId): void
    {
        $user = DB::table('users')->where('id', $actorId)
            ->lockForUpdate()->first(['role', 'status']);
        abort_unless($user && $user->role === 'admin' && $user->status === 'active', 403);
    }

    private function audit(
        Request $request, int $actorId, int $periodId, string $action,
        string $entityType, int $entityId, ?array $old, array $new
    ): void {
        DB::table('audit_logs')->insert([
            'actor_id' => $actorId,
            'period_id' => $periodId,
            'action' => $action,
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'old_data' => $old === null ? null : json_encode($old, JSON_THROW_ON_ERROR),
            'new_data' => json_encode($new, JSON_THROW_ON_ERROR),
            'ip_address' => $request->ip(),
            'created_at' => now(),
        ]);
    }
}
