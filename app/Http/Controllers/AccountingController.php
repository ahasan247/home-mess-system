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
            'canRecalculate' => MessHelper::canManageMealOperations($actor),
            'openingRows' => $openingRows,
            'cutoverEnabled' => MessHelper::cutoverBaselines()->isNotEmpty(),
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
            MessHelper::lockMealActor($actorId, true);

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


    /**
     * Preview the exact monthly figures without creating or updating any records.
     * Only internal callers may use this; HTTP access is restricted by routes.
     */
    public function projectionForMonth(string $month): array
    {
        return $this->buildProjection($this->validatedMonth($month))[$month];
    }

    public function closing(Request $request): View
    {
        $actor = $request->attributes->get('mess_user');
        $this->lockAdmin((int) $actor->id);
        $month = $this->monthFromRequest($request);
        $plan = $this->projectionForMonth($month);
        $period = DB::table('monthly_periods')->where('period_month', $month.'-01')->first();
        $assessment = $this->assessClosing($month, $plan);

        $bazarOpening = DB::table('opening_fund_balances as f')
            ->join('monthly_periods as p', 'p.id', '=', 'f.period_id')
            ->where('p.period_month', '2027-01-01')
            ->where('f.fund_type', 'bazar_fund')
            ->first(['f.opening_amount', 'f.evidence_note', 'f.verified_by']);

        return view('accounting.closing', [
            'actor' => $actor,
            'month' => $month,
            'plan' => $plan,
            'period' => $period,
            'issues' => $assessment['issues'],
            'warnings' => $assessment['warnings'],
            'bazarOpening' => $bazarOpening,
            'cutoverEnabled' => MessHelper::cutoverBaselines()->isNotEmpty(),
            'previousMonth' => \Carbon\CarbonImmutable::parse($month.'-01')->subMonth()->format('Y-m'),
            'nextMonth' => \Carbon\CarbonImmutable::parse($month.'-01')->addMonth()->format('Y-m'),
        ]);
    }

    public function saveBazarOpening(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'opening_amount' => ['required', 'regex:/\A-?(?:0|[1-9]\d{0,13})(?:\.\d{1,2})?\z/D'],
            'evidence_note' => ['required', 'string', 'max:500'],
        ]);
        $note = trim($data['evidence_note']);
        if ($note === '') {
            throw ValidationException::withMessages(['evidence_note' => 'Verification evidence is required.']);
        }

        $actorId = (int) $request->attributes->get('mess_user')->id;
        $amount = MessHelper::centsToMoney(MessHelper::signedMoneyToCents($data['opening_amount']));

        DB::transaction(function () use ($request, $actorId, $amount, $note): void {
            $this->lockAdmin($actorId);

            $period = DB::table('monthly_periods')
                ->where('period_month', '2027-01-01')->lockForUpdate()->first();
            abort_unless($period && $period->status === 'open', 403,
                'January must be open to verify opening balances.');

            if (DB::table('monthly_periods')->where('period_month', '>', '2027-01-01')
                ->where('status', 'closed')->exists()) {
                throw ValidationException::withMessages([
                    'opening_amount' => 'Reopen later closed months before changing the January opening.',
                ]);
            }

            $previous = DB::table('opening_fund_balances')
                ->where('period_id', $period->id)
                ->where('fund_type', 'bazar_fund')
                ->lockForUpdate()->first();

            $attributes = [
                'opening_amount' => $amount,
                'evidence_note' => $note,
                'verified_by' => $actorId,
                'verified_at' => now(),
                'updated_at' => now(),
            ];

            if ($previous) {
                DB::table('opening_fund_balances')->where('id', $previous->id)->update($attributes);
                $id = (int) $previous->id;
            } else {
                $id = DB::table('opening_fund_balances')->insertGetId($attributes + [
                    'period_id' => $period->id,
                    'fund_type' => 'bazar_fund',
                    'entered_by' => $actorId,
                    'created_at' => now(),
                ]);
            }

            $this->audit($request, $actorId, (int) $period->id, 'bazar.fund.opening.verified',
                'opening_fund_balances', $id,
                $previous ? ['amount' => $previous->opening_amount] : null,
                ['amount' => $amount, 'evidence' => $note]);
        }, 3);

        return redirect()->route('closing.index', ['month' => '2027-01'])
            ->with('status', 'Verified Common Bazar Fund opening saved. No deposit or cash movement created.');
    }

    public function closeMonth(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'month' => ['required', 'date_format:Y-m'],
            'acknowledge' => ['accepted'],
        ]);
        $month = $this->validatedMonth($data['month']);
        $actorId = (int) $request->attributes->get('mess_user')->id;

        DB::transaction(function () use ($request, $month, $actorId): void {
            $this->lockAdmin($actorId);

            $periods = DB::table('monthly_periods')
                ->where('period_month', '>=', '2027-01-01')
                ->where('period_month', '<=', $month.'-01')
                ->orderBy('period_month')
                ->lockForUpdate()->get(['id', 'period_month', 'status']);

            $period = $periods->firstWhere('period_month', $month.'-01');
            if (! $period || $period->status !== 'open') {
                throw ValidationException::withMessages([
                    'month' => 'An existing open accounting month is required to close.',
                ]);
            }
            if (DB::table('monthly_periods')
                ->where('period_month', '>', $month.'-01')
                ->where('status', 'closed')->exists()) {
                throw ValidationException::withMessages([
                    'month' => 'Close or reopen months in chronological order. A later month is already closed.',
                ]);
            }

            $plan = $this->projectionForMonth($month);
            $assessment = $this->assessClosing($month, $plan);
            if ($assessment['issues']) {
                throw ValidationException::withMessages([
                    'month' => 'Pre-close validation failed: '.implode(' | ', array_slice($assessment['issues'], 0, 5)),
                ]);
            }

            // Recompute the closing snapshot while the period lock is held.
            $this->storeSummary($request, $period, $plan, $actorId);

            $house = app(\App\Http\Controllers\HouseController::class);
            $now = now();
            foreach ($plan['members'] as $row) {
                $balance = $house->balanceForMonth($row['member_id'], $month);
                DB::table('monthly_member_summaries')
                    ->where('period_id', $period->id)
                    ->where('member_id', $row['member_id'])
                    ->update([
                        'house_opening_due' => $balance['opening'],
                        'house_charges' => $balance['charges'],
                        'house_payments' => $balance['payments'],
                        'house_closing_due' => $balance['closing'],
                        'calculated_at' => $now,
                        'updated_at' => $now,
                    ]);
            }

            $fields = [
                'status' => 'closed',
                'closed_by' => $actorId,
                'closed_at' => $now,
                'updated_at' => $now,
            ];
            if ($month === '2027-01') {
                $fields['opening_approved_by'] = $actorId;
                $fields['opening_approved_at'] = $now;
            }

            DB::table('monthly_periods')->where('id', $period->id)->update($fields);
            $this->audit($request, $actorId, (int) $period->id, 'month.closed',
                'monthly_periods', (int) $period->id,
                ['status' => 'open'], [
                    'status' => 'closed',
                    'period_month' => $month,
                    'bazar_expense' => $plan['expense'],
                    'meal_units' => $plan['total_units'],
                    'allocated_meal_cost' => $plan['allocated'],
                    'member_count' => count($plan['members']),
                    'warnings' => $assessment['warnings'],
                ]);
        }, 3);

        return redirect()->route('closing.index', ['month' => $month])
            ->with('status', $month.' successfully closed and its Meal/House snapshots preserved.');
    }

    public function reopenMonth(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'month' => ['required', 'date_format:Y-m'],
            'reason' => ['required', 'string', 'max:500'],
        ]);
        $reason = trim($data['reason']);
        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => 'A reason for reopening is required.']);
        }

        $month = $this->validatedMonth($data['month']);
        $actorId = (int) $request->attributes->get('mess_user')->id;
        $refreshed = DB::transaction(function () use ($request, $month, $reason, $actorId): int {
            $this->lockAdmin($actorId);
            $period = DB::table('monthly_periods')
                ->where('period_month', $month.'-01')
                ->lockForUpdate()->first();

            abort_unless($period && $period->status === 'closed', 403,
                'Only a closed month can be reopened.');

            if (DB::table('monthly_periods')
                ->where('period_month', '>', $period->period_month)
                ->where('status', 'closed')->exists()) {
                throw ValidationException::withMessages([
                    'month' => 'Reopen the latest closed month first. Later closed periods remain protected.',
                ]);
            }

            // A confirmed cash receipt is legally/financially final: changing any
            // preceding month could retroactively invalidate the exit settlement.
            // Do not silently recalculate it without an explicit reversal workflow.
            if (DB::table('member_exit_settlements')
                ->where('status', 'confirmed')
                ->where('settlement_date', '>=', $period->period_month)->exists()) {
                throw ValidationException::withMessages([
                    'month' => 'A confirmed exit receipt depends on this period. Financial reversal workflow is required before reopening.',
                ]);
            }

            DB::table('monthly_periods')->where('id', $period->id)->update([
                'status' => 'open',
                'reopened_by' => $actorId,
                'reopened_at' => now(),
                'reopen_reason' => $reason,
                'reopen_count' => DB::raw('reopen_count + 1'),
                'updated_at' => now(),
            ]);

            $this->audit($request, $actorId, (int) $period->id, 'month.reopened',
                'monthly_periods', (int) $period->id, [
                    'status' => 'closed', 'previously_closed_at' => $period->closed_at,
                ], [
                    'status' => 'open', 'reason' => $reason,
                    'reopen_count' => (int) $period->reopen_count + 1,
                ], $reason);

            $last = DB::table('monthly_periods')
                ->where('period_month', '>=', $month.'-01')
                ->orderByDesc('period_month')->value('period_month');

            $through = substr((string) ($last ?? $period->period_month), 0, 7);
            $projection = $this->buildProjection($through);
            $months = DB::table('monthly_periods')
                ->where('period_month', '>=', $month.'-01')
                ->orderBy('period_month')
                ->lockForUpdate()->get();

            $updated = 0;
            foreach ($months as $openPeriod) {
                if ($openPeriod->status !== 'open') {
                    continue;
                }
                $plan = $projection[substr($openPeriod->period_month, 0, 7)] ?? null;
                if (! $plan || $plan['unallocated_cents'] > 0 || $plan['missing_openings']) {
                    // Unfinished open periods remain available for corrections.
                    // Their stored summaries are withdrawn rather than shown as current.
                    DB::table('monthly_member_summaries')
                        ->where('period_id', $openPeriod->id)->delete();
                    DB::table('monthly_meal_summaries')
                        ->where('period_id', $openPeriod->id)->delete();
                    continue;
                }

                $this->storeSummary($request, $openPeriod, $plan, $actorId);
                $house = app(\App\Http\Controllers\HouseController::class);
                foreach ($plan['members'] as $row) {
                    $houseBalance = $house->balanceForMonth($row['member_id'], $plan['month']);
                    DB::table('monthly_member_summaries')
                        ->where('period_id', $openPeriod->id)
                        ->where('member_id', $row['member_id'])
                        ->update([
                            'house_opening_due' => $houseBalance['opening'],
                            'house_charges' => $houseBalance['charges'],
                            'house_payments' => $houseBalance['payments'],
                            'house_closing_due' => $houseBalance['closing'],
                            'calculated_at' => now(),
                            'updated_at' => now(),
                        ]);
                }
                $updated++;
            }

            return $updated;
        }, 3);

        return redirect()->route('closing.index', ['month' => $month])
            ->with('status', $month.' reopened with audit reason. '.$refreshed
                .' open monthly snapshot(s) refreshed; subsequent corrections require recalculation before reclose.');
    }

    /** @return array{issues:array<int,string>, warnings:array<int,string>} */
    private function assessClosing(string $month, array $plan): array
    {
        $issues = [];
        $warnings = [];
        $first = \Carbon\CarbonImmutable::parse($month.'-01', 'Asia/Dhaka');
        $end = $first->endOfMonth();

        if ($end->greaterThanOrEqualTo(now('Asia/Dhaka')->startOfDay())) {
            $issues[] = 'The full accounting month must finish before closing.';
        }

        $period = DB::table('monthly_periods')->where('period_month', $month.'-01')
            ->first(['id', 'status']);

        if (! $period) {
            $issues[] = 'The accounting period does not exist.';
        }

        // Enforce chronological close, including months not yet created.
        for ($cursor = \Carbon\CarbonImmutable::parse('2027-01-01');
             $cursor < $first; $cursor = $cursor->addMonth()) {
            $previousStatus = DB::table('monthly_periods')
                ->where('period_month', $cursor->toDateString())->value('status');
            if ($previousStatus !== 'closed') {
                $issues[] = $cursor->format('Y-m').' must be closed first.';
                break;
            }
        }

        if ($plan['unallocated_cents'] > 0) {
            $issues[] = 'Bazar expense cannot be allocated without weighted meal units.';
        }
        if ($plan['difference'] !== '0.00') {
            $issues[] = 'Allocated member meal costs do not reconcile to the Bazar expense.';
        }
        if ($plan['missing_openings']) {
            $issues[] = 'Some January 2027 signed meal openings are not verified.';
        }

        $januaryId = DB::table('monthly_periods')
            ->where('period_month', '2027-01-01')->value('id');
        if ($januaryId) {
            $fundOpenings = DB::table('opening_fund_balances')
                ->where('period_id', $januaryId)
                ->whereNotNull('verified_by')
                ->pluck('opening_amount', 'fund_type');

            foreach (['bazar_fund', 'development_fund'] as $fund) {
                if (! $fundOpenings->has($fund)) {
                    $issues[] = 'Missing verified January opening for '.$fund.'.';
                }
            }

            $cutover = $this->historicalMembers();
            foreach ($cutover as $member) {
                $verified = DB::table('audit_logs')
                    ->where('entity_type', 'opening_member_balances')
                    ->where('entity_id', $member->id)
                    ->where('action', 'house.opening.saved')->exists();
                if (! $verified) {
                    $issues[] = 'House opening has not been verified for '.$member->name.'.';
                    if (count($issues) > 20) {
                        break;
                    }
                }
            }
        } else {
            $issues[] = 'January 2027 opening accounting period is missing.';
        }

        if ($month === '2027-01') {
            $baseline = MessHelper::cutoverBaselines();
            if ($baseline->isNotEmpty()) {
                $eligible = DB::table('users')->whereIn('id', $baseline->keys()->all())
                    ->where(fn ($q) => $q->whereNull('joined_on')->orWhere('joined_on', '<=', MessHelper::CUTOVER_DATE))
                    ->where(fn ($q) => $q->whereNull('left_on')->orWhere('left_on', '>=', MessHelper::CUTOVER_DATE))
                    ->pluck('id');
                $slots = DB::table('meal_sessions')->where('meal_date', MessHelper::CUTOVER_DATE)
                    ->get(['id', 'meal_type'])->keyBy('meal_type');
                foreach (['lunch', 'dinner'] as $slot) {
                    $session = $slots->get($slot);
                    if ($eligible->isNotEmpty() && (! $session || DB::table('meal_attendance')
                        ->where('meal_session_id', $session->id)->whereIn('member_id', $eligible)
                        ->count() !== $eligible->count())) {
                        $issues[] = 'Complete December 31 '.ucfirst($slot).' attendance before closing January.';
                    }
                }
            }
        }

        // Each eligible member must explicitly mark Eating or No meal (zero).
        $sessions = DB::table('meal_sessions')
            ->whereBetween('meal_date', [$first->toDateString(), $end->toDateString()])
            ->get(['id', 'meal_date', 'meal_type']);
        $slots = [];
        foreach ($sessions as $session) {
            $slots[$session->meal_date][$session->meal_type] = (int) $session->id;
        }

        $marked = [];
        if ($sessions->isNotEmpty()) {
            $entries = DB::table('meal_attendance')
                ->whereIn('meal_session_id', $sessions->pluck('id'))
                ->get(['meal_session_id', 'member_id']);
            foreach ($entries as $entry) {
                $marked[(int) $entry->meal_session_id][(int) $entry->member_id] = true;
            }
        }

        $roster = DB::table('users')
            ->select('id', 'name', 'role', 'status', 'joined_on', 'left_on', 'created_at')
            ->where(function ($q) use ($end): void {
                $q->whereNull('joined_on')
                    ->orWhere('joined_on', '<=', $end->toDateString());
            })->get();

        $missingMenus = 0;
        $missingAttendance = 0;
        for ($day = $first; $day <= $end; $day = $day->addDay()) {
            $date = $day->toDateString();
            $eligible = [];
            foreach ($roster as $member) {
                $joined = $member->joined_on ?? substr((string) $member->created_at, 0, 10);
                if ($joined <= $date && (! $member->left_on || $member->left_on >= $date)) {
                    $eligible[] = (int) $member->id;
                }
            }
            if (! $eligible) {
                continue;
            }

            foreach (['lunch', 'dinner'] as $slot) {
                $sessionId = $slots[$date][$slot] ?? null;
                if (! $sessionId) {
                    $missingMenus++;
                    continue;
                }
                foreach ($eligible as $id) {
                    if (empty($marked[$sessionId][$id])) {
                        $missingAttendance++;
                    }
                }
            }
        }

        if ($missingMenus) {
            $issues[] = $missingMenus.' Lunch/Dinner menu slots are not selected for eligible days.';
        }
        if ($missingAttendance) {
            $issues[] = $missingAttendance.' member attendance values are not explicitly recorded.';
        }

        if ($period && $period->status === 'closed') {
            // Closed months are shown in review mode; they may only be reopened.
            // Completeness is checked again when Admin attempts to re-close.
        }

        if ($period) {
            foreach (['bazar_entries' => 'bazar', 'manual_deposits' => 'manual_deposit'] as $table => $sourceType) {
                $sourceRows = DB::table($table)->where('period_id', $period->id)
                    ->where('status', 'active')->get(['id']);
                foreach ($sourceRows as $source) {
                    $active = DB::table('account_ledger_entries as l')
                        ->where('l.source_type', $sourceType)
                        ->where('l.source_id', $source->id)
                        ->whereNull('l.reversal_of_id')
                        ->whereNotExists(function ($q): void {
                            $q->selectRaw('1')->from('account_ledger_entries as r')
                                ->whereColumn('r.reversal_of_id', 'l.id');
                        })->count();

                    if ($active < 1 || $active > ($sourceType === 'bazar' ? 1 : 2)) {
                        $issues[] = 'Ledger postings need reconciliation for '.$sourceType.' #'.$source->id.'.';
                    }
                }
            }

            $funds = DB::table('account_ledger_entries as l')
                ->join('monthly_periods as p', 'p.id', '=', 'l.period_id')
                ->where('p.period_month', '<=', $month.'-01')
                ->whereIn('l.account_type', ['bazar_fund', 'development_fund'])
                ->select('l.account_type')->selectRaw('SUM(l.amount) AS balance')
                ->groupBy('l.account_type')->get()->keyBy('account_type');

            foreach (['bazar_fund', 'development_fund'] as $fund) {
                $opening = $januaryId ? DB::table('opening_fund_balances')
                    ->where('period_id', $januaryId)
                    ->where('fund_type', $fund)->value('opening_amount') : '0.00';
                $openingCents = MessHelper::signedMoneyToCents((string) ($opening ?? '0.00'));
                $movement = MessHelper::signedMoneyToCents((string) ($funds->get($fund)?->balance ?? '0.00'));
                if ($openingCents + $movement < 0) {
                    $warnings[] = str_replace('_', ' ', ucfirst($fund)).' has a negative balance (allowed).';
                }
            }
        }

        return ['issues' => $issues, 'warnings' => $warnings];
    }


    public function report(Request $request): View
    {
        $payload = $this->reportPayload($request);
        $actor = $request->attributes->get('mess_user');
        $members = $actor->role === 'admin' && $actor->status === 'active'
            ? DB::table('users')->orderBy('name')->get(['id', 'name'])
            : collect();

        return view('reports.index', $payload + [
            'actor' => $actor,
            'members' => $members,
            'displayRows' => array_slice($payload['rows'], 0, 250),
            'truncated' => count($payload['rows']) > 250,
        ]);
    }

    public function exportReport(Request $request, string $format): \Symfony\Component\HttpFoundation\Response
    {
        abort_unless(in_array($format, ['pdf', 'xlsx'], true), 404);
        $payload = $this->reportPayload($request);

        $bytes = $format === 'pdf'
            ? \App\Helpers\MessReportExport::pdf(
                $payload['title'], $payload['subtitle'],
                $payload['headers'], $payload['rows'])
            : \App\Helpers\MessReportExport::xlsx(
                $payload['title'], $payload['subtitle'],
                $payload['headers'], $payload['rows']);

        $filename = 'home-mess-'.str_replace('_', '-', $payload['type'])
            .'-'.$payload['month'].'.'.$format;
        $contentType = $format === 'pdf' ? 'application/pdf'
            : 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

        return response($bytes, 200, [
            'Content-Type' => $contentType,
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function settlementReceipt(Request $request, int $settlement): \Symfony\Component\HttpFoundation\Response
    {
        $actor = $request->attributes->get('mess_user');
        $record = DB::table('member_exit_settlements as s')
            ->join('users as u', 'u.id', '=', 's.member_id')
            ->where('s.id', $settlement)
            ->select('s.*', 'u.name as member_name')
            ->first();
        abort_unless($record && $record->status === 'confirmed', 404);

        $admin = $actor->role === 'admin' && $actor->status === 'active';
        abort_unless($admin || (int) $actor->id === (int) $record->member_id, 403);

        $rows = [
            ['Member', (string) $record->member_name],
            ['Receipt', (string) $record->receipt_number],
            ['Settlement Date', (string) $record->settlement_date],
            ['Meal Balance Before', (string) $record->meal_balance_before.' BDT'],
            ['House Due Before', (string) $record->house_due_before.' BDT'],
            ['Explicit Ledger Offset', (string) $record->offset_signed.' BDT'],
            ['Actual Cash Direction', str_replace('_', ' ', (string) $record->cash_direction)],
            ['Cash Refunded / Received', (string) $record->cash_amount.' BDT'],
            ['Result', 'Meal 0.00 BDT; House Due 0.00 BDT'],
            ['Confirmed', (string) $record->confirmed_at],
            ['Remarks', (string) ($record->remarks ?? '')],
        ];
        $bytes = \App\Helpers\MessReportExport::pdf(
            'Home Mess — Final Settlement Receipt',
            'Confirmed settlement | '.(string) $record->receipt_number,
            ['Field', 'Value'], $rows
        );

        return response($bytes, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="home-mess-exit-'
                .$record->id.'.pdf"',
            'Cache-Control' => 'private, no-store, max-age=0',
        ]);
    }

    public function mySettlement(Request $request): RedirectResponse
    {
        $actor = $request->attributes->get('mess_user');
        $settlement = DB::table('member_exit_settlements')
            ->where('member_id', $actor->id)
            ->where('status', 'confirmed')
            ->orderByDesc('id')->first(['id']);
        abort_unless($settlement, 404, 'No confirmed exit settlement receipt found.');

        return redirect()->route('settlement.receipt', $settlement->id);
    }

    /**
     * Shared authorization path for HTML/PDF/XLSX; never fetch another
     * member's House details for non-admin users.
     */
    private function reportPayload(Request $request): array
    {
        $month = $this->monthFromRequest($request);
        $type = $request->query('type', 'meal');
        if (! is_string($type) || ! in_array($type, [
            'meal', 'attendance', 'bazar', 'deposits', 'bazar_fund', 'house', 'development', 'audit',
        ], true)) {
            throw ValidationException::withMessages(['type' => 'Choose a valid report type.']);
        }

        $actor = $request->attributes->get('mess_user');
        $admin = $actor->role === 'admin' && $actor->status === 'active';
        $active = $actor->status === 'active';

        if ($type === 'audit' && ! $admin) {
            abort(403);
        }
        if (in_array($type, ['development', 'bazar_fund'], true) && ! $active) {
            abort(403);
        }

        $period = DB::table('monthly_periods')->where('period_month', $month.'-01')->first();
        $status = $period?->status ?? 'not_started';
        if ($period && $period->reopen_count > 0) {
            $status .= ' (reopened '.$period->reopen_count.' time(s))';
        }

        $start = $month.'-01';
        $end = \Carbon\CarbonImmutable::parse($start)->addMonth()->toDateString();
        $headers = [];
        $rows = [];
        $title = 'Home Mess Report';

        if ($type === 'meal') {
            $title = 'Monthly Meal Settlement';
            $plan = $this->projectionForMonth($month);
            $headers = ['Member', 'Own Meals', 'Guests', 'Weighted Units',
                'Opening BDT', 'Credits BDT', 'Meal Cost BDT', 'Closing BDT'];
            foreach ($plan['members'] as $item) {
                if (! $active && $item['member_id'] !== (int) $actor->id) {
                    continue;
                }
                $rows[] = [
                    $item['name'], (string) $item['own_meals'], (string) $item['guest_meals'],
                    $item['units'], $item['opening'], $item['credits'],
                    $item['cost'], $item['closing'],
                ];
            }
        } elseif ($type === 'attendance') {
            $title = 'Daily Meal Attendance';
            $headers = ['Date', 'Session', 'Menu', 'Member', 'Own Meal',
                'Guests', 'Weighted Units'];
            $query = DB::table('meal_attendance as a')
                ->join('meal_sessions as s', 's.id', '=', 'a.meal_session_id')
                ->join('menu_items as m', 'm.id', '=', 's.menu_item_id')
                ->join('users as u', 'u.id', '=', 'a.member_id')
                ->where('s.meal_date', '>=', $start)->where('s.meal_date', '<', $end)
                ->select('s.meal_date', 's.meal_type', 'm.name as menu',
                    'u.name as member', 'a.own_meal', 'a.guest_count', 'a.weighted_units')
                ->orderBy('s.meal_date')->orderBy('s.meal_type')->orderBy('a.member_id');
            if (! $active) {
                $query->where('a.member_id', $actor->id);
            }
            foreach ($query->limit(5000)->get() as $entry) {
                $rows[] = [
                    $entry->meal_date, ucfirst($entry->meal_type),
                    $entry->menu, $entry->member, (string) $entry->own_meal,
                    (string) $entry->guest_count, (string) $entry->weighted_units,
                ];
            }
        } elseif ($type === 'bazar') {
            $title = 'Monthly Bazar Register';
            $headers = ['Date', 'Shopper', 'Funding', 'Paid By', 'Amount BDT', 'Status', 'Remarks'];
            $query = DB::table('bazar_entries as b')
                ->join('users as s', 's.id', '=', 'b.shopper_id')
                ->leftJoin('users as p', 'p.id', '=', 'b.payer_member_id')
                ->where('b.bazar_date', '>=', $start)->where('b.bazar_date', '<', $end)
                ->select('b.*', 's.name as shopper', 'p.name as payer')
                ->orderBy('b.bazar_date')->orderBy('b.id');
            if (! $active) $query->where('b.shopper_id', $actor->id);
            foreach ($query->limit(5000)->get() as $entry) {
                $rows[] = [
                    $entry->bazar_date, $entry->shopper, $entry->funding_source,
                    $entry->payer ?? 'Common Fund', (string) $entry->amount,
                    $entry->status, (string) ($entry->remarks ?? ''),
                ];
            }
        } elseif ($type === 'deposits') {
            $title = 'Monthly Member Deposits';
            $headers = ['Date', 'Credited Member', 'Type', 'Amount BDT', 'Status', 'Remarks'];
            $query = DB::table('manual_deposits as d')
                ->join('users as u', 'u.id', '=', 'd.member_id')
                ->where('d.deposit_date', '>=', $start)->where('d.deposit_date', '<', $end)
                ->select('d.*', 'u.name')
                ->orderBy('d.deposit_date')->orderBy('d.id');
            if (! $active) $query->where('d.member_id', $actor->id);
            foreach ($query->limit(5000)->get() as $entry) {
                $rows[] = [
                    $entry->deposit_date, $entry->name, $entry->deposit_type,
                    (string) $entry->amount, $entry->status, (string) ($entry->remarks ?? ''),
                ];
            }
        } elseif ($type === 'bazar_fund') {
            $title = 'Common Bazar Fund Movement';
            $headers = ['Date', 'Movement', 'Source', 'Signed BDT'];
            $january = DB::table('monthly_periods')
                ->where('period_month', '2027-01-01')->first(['id']);
            $opening = $january
                ? DB::table('opening_fund_balances')->where('period_id', $january->id)
                    ->where('fund_type', 'bazar_fund')->first(['opening_amount', 'verified_by'])
                : null;

            if ($month === '2027-01' && $opening) {
                $rows[] = [
                    '2027-01-01',
                    'Verified Opening',
                    MessHelper::cutoverBaselines()->isNotEmpty()
                        ? 'Fund cash through December 30 (not Member Deposit)'
                        : 'January historical fund cash (not Member Deposit)',
                    (string) $opening->opening_amount,
                ];
            }

            $entries = DB::table('account_ledger_entries')
                ->where('account_type', 'bazar_fund')
                ->where('entry_date', '>=', $month === '2027-01' && MessHelper::cutoverBaselines()->isNotEmpty()
                    ? MessHelper::CUTOVER_DATE : $start)
                ->where('entry_date', '<', $end)
                ->orderBy('entry_date')->orderBy('id')
                ->get(['entry_date', 'entry_kind', 'source_type', 'source_id', 'amount']);
            foreach ($entries as $entry) {
                $rows[] = [
                    $entry->entry_date, str_replace('_', ' ', $entry->entry_kind),
                    $entry->source_type.' #'.$entry->source_id,
                    (string) $entry->amount,
                ];
            }
        } elseif ($type === 'house') {
            $provided = $request->query('member');
            if ($provided !== null && (! is_string($provided) || ! ctype_digit($provided))) {
                throw ValidationException::withMessages(['member' => 'Invalid member ID.']);
            }
            $memberId = $provided !== null ? (int) $provided : (int) $actor->id;
            if (! $admin && $memberId !== (int) $actor->id) {
                abort(403, 'House bills are private.');
            }

            $member = DB::table('users')->where('id', $memberId)->first(['id', 'name']);
            abort_unless($member, 404);
            $balance = app(\App\Http\Controllers\HouseController::class)
                ->balanceForMonth($memberId, $month);
            $title = 'Private House Statement — '.$member->name;
            $headers = ['Date', 'Description', 'Charges BDT', 'Payments BDT', 'Status'];
            $rows[] = [
                $start, 'Opening signed due: '.$balance['opening'].' BDT',
                '0.00', '0.00', 'Opening',
            ];
            $items = DB::table('house_bill_items as i')
                ->join('house_bills as b', 'b.id', '=', 'i.house_bill_id')
                ->where('b.member_id', $memberId)->where('b.status', 'posted')
                ->where('i.charge_month', $start)
                ->where('i.is_opening_component', 0)
                ->orderBy('i.id')->get(['i.charge_month', 'i.charge_type', 'i.amount']);

            foreach ($items as $item) {
                $rows[] = [
                    $item->charge_month, str_replace('_', ' ', $item->charge_type),
                    (string) $item->amount, '0.00', 'Posted',
                ];
            }
            $payments = DB::table('house_payments')
                ->where('member_id', $memberId)
                ->where('payment_date', '>=', $start)->where('payment_date', '<', $end)
                ->orderBy('payment_date')->orderBy('id')
                ->get(['payment_date', 'receipt_number', 'amount', 'status']);

            foreach ($payments as $payment) {
                $rows[] = [
                    $payment->payment_date, 'Receipt '.$payment->receipt_number,
                    '0.00', $payment->status === 'posted' ? (string) $payment->amount : '0.00',
                    ucfirst($payment->status),
                ];
            }
            $rows[] = [
                \Carbon\CarbonImmutable::parse($start)->endOfMonth()->toDateString(),
                'Closing signed due: '.$balance['closing'].' BDT',
                '0.00', '0.00', 'Closing',
            ];
        } elseif ($type === 'development') {
            $title = 'Development Fund Ledger';
            $headers = ['Date', 'Movement', 'Description', 'Amount BDT', 'Status'];
            $fundMovements = DB::table('account_ledger_entries')
                ->where('account_type', 'development_fund')
                ->where('entry_date', '>=', $start)->where('entry_date', '<', $end)
                ->orderBy('entry_date')->orderBy('id')
                ->get(['entry_date', 'entry_kind', 'amount', 'source_type', 'source_id']);

            foreach ($fundMovements as $entry) {
                $rows[] = [
                    $entry->entry_date, str_replace('_', ' ', $entry->entry_kind),
                    $entry->source_type.' #'.$entry->source_id,
                    (string) $entry->amount, 'Posted',
                ];
            }
        } elseif ($type === 'audit') {
            $title = 'Admin Audit & Closure Log';
            $headers = ['Date/Time', 'Actor', 'Action', 'Entity', 'Entity ID', 'Reason'];
            $logs = DB::table('audit_logs as l')
                ->leftJoin('users as u', 'u.id', '=', 'l.actor_id')
                ->where('l.created_at', '>=', $start)
                ->where('l.created_at', '<', $end)
                ->orderBy('l.created_at')->orderBy('l.id')
                ->limit(5000)->get(['l.created_at', 'u.name as actor', 'l.action',
                    'l.entity_type', 'l.entity_id', 'l.reason']);
            foreach ($logs as $log) {
                $rows[] = [
                    (string) $log->created_at, $log->actor ?? 'System',
                    $log->action, $log->entity_type,
                    (string) ($log->entity_id ?? ''), (string) ($log->reason ?? ''),
                ];
            }
        }

        $subtitle = 'Accounting Month: '.$month.' | Status: '.strtoupper($status);
        if ($type === 'meal') {
            $subtitle .= ' | Expense: '.$plan['expense'].' BDT'
                .' | Units: '.$plan['total_units']
                .' | Rate: '.($plan['meal_rate'] ?? 'N/A').' BDT/unit';
        }

        return compact('month', 'type', 'status', 'title', 'subtitle', 'headers', 'rows');
    }

    /**
     * January opening rows contain signed balances through December 30.
     * Reprice all December meal units after adding December 31, then apply only
     * the difference and the day's net member credits to January's opening.
     */
    private function cutoverMealAdjustments(): array
    {
        $baseline = MessHelper::cutoverBaselines();
        if ($baseline->isEmpty()) {
            return [];
        }

        $baseUnits = [];
        $baseExpense = 0;
        foreach ($baseline as $row) {
            $baseUnits[(int) $row->member_id] = MessHelper::unitsToMicros((string) $row->weighted_units);
            $baseExpense += MessHelper::moneyToCents((string) $row->bazar_expense);
        }

        $baseCosts = MessHelper::allocateMealCents($baseExpense, $baseUnits);
        $newUnits = $baseUnits;
        $periodId = DB::table('monthly_periods')->where('period_month', MessHelper::CUTOVER_MONTH.'-01')
            ->value('id');
        if (! $periodId) {
            return array_fill_keys(array_keys($baseUnits), 0);
        }

        $attendance = DB::table('meal_attendance as a')
            ->join('meal_sessions as s', 's.id', '=', 'a.meal_session_id')
            ->where('s.period_id', $periodId)->where('s.meal_date', MessHelper::CUTOVER_DATE)
            ->groupBy('a.member_id')->select('a.member_id')
            ->selectRaw('SUM(a.weighted_units) AS units')->get();
        foreach ($attendance as $row) {
            $id = (int) $row->member_id;
            if (! array_key_exists($id, $newUnits)) {
                throw new \LogicException('December attendance exists for a member missing from the cutover baseline.');
            }
            $newUnits[$id] += MessHelper::unitsToMicros((string) $row->units);
        }

        $extraExpense = DB::table('bazar_entries')->where('period_id', $periodId)
            ->where('bazar_date', MessHelper::CUTOVER_DATE)->where('status', 'active')->sum('amount');
        $newCosts = MessHelper::allocateMealCents(
            $baseExpense + MessHelper::moneyToCents((string) $extraExpense), $newUnits
        );

        $credits = DB::table('account_ledger_entries')->where('period_id', $periodId)
            ->where('entry_date', MessHelper::CUTOVER_DATE)->where('account_type', 'meal')
            ->whereNotNull('member_id')->whereIn('source_type', ['bazar', 'manual_deposit'])
            ->whereIn('entry_kind', ['bazar_credit', 'deposit_credit', 'reversal'])
            ->groupBy('member_id')->select('member_id')->selectRaw('SUM(amount) AS credits')
            ->pluck('credits', 'member_id');

        $adjustments = [];
        foreach ($baseCosts as $id => $cost) {
            $adjustments[$id] = MessHelper::signedMoneyToCents((string) ($credits->get($id) ?? '0.00'))
                + $cost - $newCosts[$id];
        }

        return $adjustments;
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

        $cutover = $this->cutoverMealAdjustments();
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
                if ($month === '2027-01') {
                    $openingCents += $cutover[$memberId] ?? 0;
                }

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
                    'cutover_adjustment' => $month === '2027-01' && array_key_exists($memberId, $cutover)
                        ? MessHelper::centsToMoney($cutover[$memberId]) : null,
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
        string $entityType, int $entityId, ?array $old, array $new,
        ?string $reason = null
    ): void {
        DB::table('audit_logs')->insert([
            'actor_id' => $actorId,
            'period_id' => $periodId,
            'action' => $action,
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'old_data' => $old === null ? null : json_encode($old, JSON_THROW_ON_ERROR),
            'new_data' => json_encode($new, JSON_THROW_ON_ERROR),
            'reason' => $reason,
            'ip_address' => $request->ip(),
            'created_at' => now(),
        ]);
    }
}
