<?php

namespace App\Http\Controllers;

use App\Helpers\MessHelper;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class BazarController extends Controller
{
    private const FIRST_MONTH = MessHelper::CUTOVER_MONTH;

    public function index(Request $request): View
    {
        $month = $this->selectedMonth($request);
        $actor = $request->attributes->get('mess_user');
        $active = $actor->status === 'active';
        $period = DB::table('monthly_periods')->where('period_month', $month.'-01')->first();

        $query = DB::table('bazar_entries as b')
            ->join('users as shopper', 'shopper.id', '=', 'b.shopper_id')
            ->leftJoin('users as payer', 'payer.id', '=', 'b.payer_member_id')
            ->select('b.*', 'shopper.name as shopper_name', 'payer.name as payer_name')
            ->where('b.bazar_date', '>=', $month.'-01')
            ->where('b.bazar_date', '<', \Carbon\CarbonImmutable::parse($month.'-01')->addMonth()->toDateString());

        if (! $active) {
            $query->where('b.shopper_id', $actor->id);
        }

        $bazar = $query->orderByDesc('b.bazar_date')->orderByDesc('b.id')
            ->paginate(15)->withQueryString();

        $monthlyExpense = DB::table('bazar_entries')
            ->where('status', 'active')
            ->where('bazar_date', '>=', $month.'-01')
            ->where('bazar_date', '<', \Carbon\CarbonImmutable::parse($month.'-01')->addMonth()->toDateString());

        if (! $active) {
            $monthlyExpense->where('shopper_id', $actor->id);
        }

        $fundBalance = null;
        if ($active) {
            $opening = DB::table('opening_fund_balances as f')
                ->join('monthly_periods as p', 'p.id', '=', 'f.period_id')
                ->where('p.period_month', '2027-01-01')
                ->where('f.fund_type', 'bazar_fund')
                ->value('f.opening_amount');

            $movement = (string) DB::table('account_ledger_entries')
                ->where('account_type', 'bazar_fund')->sum('amount');

            $fundBalance = MessHelper::centsToMoney(
                MessHelper::signedMoneyToCents((string) ($opening ?? '0.00'))
                + MessHelper::signedMoneyToCents($movement)
            );
        }

        $creditTotals = collect();
        if ($active) {
            $creditTotals = DB::table('account_ledger_entries as l')
                ->join('users as u', 'u.id', '=', 'l.member_id')
                ->where('l.account_type', 'meal')
                ->whereIn('l.source_type', ['bazar', 'manual_deposit'])
                ->select('u.id', 'u.name')
                ->selectRaw('SUM(l.amount) as credit_amount')
                ->groupBy('u.id', 'u.name')
                ->orderBy('u.name')
                ->get();
        }

        return view('bazar.index', [
            'month' => $month,
            'actor' => $actor,
            'canManageMealOperations' => MessHelper::canManageMealOperations($actor),
            'active' => $active,
            'period' => $period,
            'cutoverEditable' => $month !== MessHelper::CUTOVER_MONTH || MessHelper::cutoverWritable(),
            'bazar' => $bazar,
            'monthlyExpense' => $monthlyExpense->sum('amount'),
            'fundBalance' => $fundBalance,
            'creditTotals' => $creditTotals,
        ]);
    }

    public function create(Request $request): View
    {
        $month = $this->selectedMonth($request);
        $date = $this->defaultDate($month);
        $period = DB::table('monthly_periods')->where('period_month', $month.'-01')->first();

        abort_if($period && $period->status === 'closed', 403, 'Month closed.');
        if ($month === MessHelper::CUTOVER_MONTH) {
            MessHelper::assertCutoverWritable(false);
        }

        return view('bazar.form', [
            'entry' => null,
            'period' => $period,
            'date' => $date,
            'members' => $this->activePayers(),
            'requestKey' => (string) Str::uuid(),
            'canUseFund' => MessHelper::canManageMealOperations($request->attributes->get('mess_user')),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validatedBazar($request, false);
        $actorId = (int) $request->attributes->get('mess_user')->id;
        $amount = $this->positiveMoney($data['amount']);
        $month = substr($data['bazar_date'], 0, 7).'-01';

        try {
            $id = DB::transaction(function () use ($request, $data, $actorId, $amount, $month): int {
                $actor = $this->lockedActor($actorId);
                $existing = DB::table('bazar_entries')
                    ->where('request_key', $data['request_key'])->first(['id', 'shopper_id']);

                if ($existing) {
                    abort_unless((int) $existing->shopper_id === $actorId, 403);
                    return (int) $existing->id;
                }

                abort_unless($data['funding_source'] !== 'fund' || MessHelper::canManageMealOperations($actor), 403);
                $period = $this->openPeriod($month);
                $payerId = $this->payerFor($data['funding_source'], $data['payer_member_id'] ?? null);
                if ($month === MessHelper::CUTOVER_MONTH.'-01' && $payerId !== null) {
                    MessHelper::assertCutoverMember($payerId);
                }
                $record = [
                    'period_id' => $period->id,
                    'bazar_date' => $data['bazar_date'],
                    'shopper_id' => $actorId,
                    'funding_source' => $data['funding_source'],
                    'payer_member_id' => $payerId,
                    'amount' => $amount,
                    'remarks' => $data['remarks'] ?? null,
                    'status' => 'active',
                    'revision' => 1,
                    'request_key' => $data['request_key'],
                    'created_at' => now(),
                    'updated_at' => now(),
                ];

                $id = DB::table('bazar_entries')->insertGetId($record);
                $this->postBazar($period->id, $record, $id, $actorId);
                $this->audit($request, $actorId, $period->id, 'bazar.created', 'bazar_entries',
                    $id, null, $this->bazarSnapshot($record, $id));

                return $id;
            }, 3);
        } catch (QueryException $e) {
            $previous = DB::table('bazar_entries')->where('request_key', $data['request_key'])
                ->where('shopper_id', $actorId)->first(['id']);
            if (! $previous || (int) ($e->errorInfo[1] ?? 0) !== 1062) {
                throw $e;
            }
            $id = (int) $previous->id;
        }

        return redirect()->route('bazar.index', ['month' => substr($data['bazar_date'], 0, 7)])
            ->with('status', 'Bazar entry #'.$id.' saved. The linked ledger was posted once.');
    }

    public function edit(Request $request, int $bazar): View
    {
        $entry = DB::table('bazar_entries as b')
            ->join('users as shopper', 'shopper.id', '=', 'b.shopper_id')
            ->select('b.*', 'shopper.name as shopper_name')
            ->where('b.id', $bazar)->first();
        abort_unless($entry, 404);
        $actor = $request->attributes->get('mess_user');
        $this->assertEditor($actor, $entry);
        abort_unless($entry->status === 'active', 403, 'Cancelled entries are read-only.');

        $period = $this->existingOpenPeriod((int) $entry->period_id, false);

        return view('bazar.form', [
            'entry' => $entry,
            'period' => $period,
            'date' => $entry->bazar_date,
            'members' => DB::table('users')
                ->where('status', 'active')
                ->when($entry->payer_member_id, function ($q) use ($entry): void {
                    $q->orWhere('id', $entry->payer_member_id);
                })
                ->orderBy('name')->get(['id', 'name', 'role', 'status']),
            'requestKey' => null,
            'canUseFund' => MessHelper::canManageMealOperations($actor),
        ]);
    }

    public function update(Request $request, int $bazar): RedirectResponse
    {
        $data = $this->validatedBazar($request, true);
        $actorId = (int) $request->attributes->get('mess_user')->id;
        $amount = $this->positiveMoney($data['amount']);

        DB::transaction(function () use ($request, $bazar, $data, $amount, $actorId): void {
            $actor = $this->lockedActor($actorId);
            $previous = DB::table('bazar_entries')->where('id', $bazar)->first();
            abort_unless($previous, 404);

            $period = $this->existingOpenPeriod((int) $previous->period_id);
            $entry = DB::table('bazar_entries')->where('id', $bazar)->lockForUpdate()->first();
            $this->assertEditor($actor, $entry);
            abort_unless($data['funding_source'] !== 'fund' || MessHelper::canManageMealOperations($actor), 403);
            $this->assertActiveRevision($entry, (int) $data['revision']);

            if (substr($data['bazar_date'], 0, 7) !== substr($period->period_month, 0, 7)) {
                throw ValidationException::withMessages([
                    'bazar_date' => 'Bazar date must remain within its original month.',
                ]);
            }

            $payerId = $this->payerFor($data['funding_source'], $data['payer_member_id'] ?? null,
                $entry->payer_member_id);
            if ($period->period_month === MessHelper::CUTOVER_MONTH.'-01' && $payerId !== null) {
                MessHelper::assertCutoverMember($payerId);
            }
            $before = $this->bazarSnapshot((array) $entry, $bazar);

            $this->reverseSource('bazar', $bazar, $actorId);
            $revision = (int) $entry->revision + 1;
            $changes = [
                'bazar_date' => $data['bazar_date'],
                'funding_source' => $data['funding_source'],
                'payer_member_id' => $payerId,
                'amount' => $amount,
                'remarks' => $data['remarks'] ?? null,
                'revision' => $revision,
                'updated_by' => $actorId,
                'updated_at' => now(),
            ];

            DB::table('bazar_entries')->where('id', $bazar)->update($changes);
            $record = array_merge((array) $entry, $changes);
            $this->postBazar($period->id, $record, $bazar, $actorId);
            $this->audit($request, $actorId, $period->id, 'bazar.updated',
                'bazar_entries', $bazar, $before, $this->bazarSnapshot($record, $bazar));
        }, 3);

        return redirect()->route('bazar.index', ['month' => substr($data['bazar_date'], 0, 7)])
            ->with('status', 'Bazar updated. Previous posting reversed and corrected posting added.');
    }

    public function cancel(Request $request, int $bazar): RedirectResponse
    {
        $data = $request->validate([
            'revision' => ['required', 'integer', 'min:1'],
            'cancel_reason' => ['required', 'string', 'max:500'],
        ]);
        $reason = trim($data['cancel_reason']);
        if ($reason === '') {
            throw ValidationException::withMessages(['cancel_reason' => 'Cancellation reason is required.']);
        }
        $actorId = (int) $request->attributes->get('mess_user')->id;
        $month = DB::transaction(function () use ($request, $bazar, $data, $reason, $actorId): string {
            $this->lockedActor($actorId, true);
            $before = DB::table('bazar_entries')->where('id', $bazar)->first();
            abort_unless($before, 404);
            $period = $this->existingOpenPeriod((int) $before->period_id);
            $entry = DB::table('bazar_entries')->where('id', $bazar)->lockForUpdate()->first();
            $this->assertActiveRevision($entry, (int) $data['revision']);

            $this->reverseSource('bazar', $bazar, $actorId);
            DB::table('bazar_entries')->where('id', $bazar)->update([
                'status' => 'cancelled',
                'cancelled_by' => $actorId,
                'cancelled_at' => now(),
                'cancel_reason' => $reason,
                'updated_by' => $actorId,
                'revision' => (int) $entry->revision + 1,
                'updated_at' => now(),
            ]);
            $this->audit($request, $actorId, $period->id, 'bazar.cancelled',
                'bazar_entries', $bazar, $this->bazarSnapshot((array) $entry, $bazar),
                ['status' => 'cancelled', 'reason' => $reason]);

            return substr($entry->bazar_date, 0, 7);
        }, 3);

        return redirect()->route('bazar.index', ['month' => $month])
            ->with('status', 'Bazar cancelled. Linked ledger entries were reversed.');
    }

    public function deposits(Request $request): View
    {
        $month = $this->selectedMonth($request);
        $actor = $request->attributes->get('mess_user');
        $active = $actor->status === 'active';
        $period = DB::table('monthly_periods')->where('period_month', $month.'-01')->first();
        $query = DB::table('manual_deposits as d')
            ->join('users as u', 'u.id', '=', 'd.member_id')
            ->select('d.*', 'u.name as member_name')
            ->where('d.deposit_date', '>=', $month.'-01')
            ->where('d.deposit_date', '<', \Carbon\CarbonImmutable::parse($month.'-01')->addMonth()->toDateString());

        if (! $active) {
            $query->where('d.member_id', $actor->id);
        }

        return view('deposits.index', [
            'month' => $month,
            'actor' => $actor,
            'canManageMealOperations' => MessHelper::canManageMealOperations($actor),
            'period' => $period,
            'cutoverEditable' => $month !== MessHelper::CUTOVER_MONTH || MessHelper::cutoverWritable(),
            'deposits' => $query->orderByDesc('d.deposit_date')->orderByDesc('d.id')
                ->paginate(15)->withQueryString(),
        ]);
    }

    public function createDeposit(Request $request): View
    {
        $month = $this->selectedMonth($request);
        $period = DB::table('monthly_periods')->where('period_month', $month.'-01')->first();
        abort_if($period && $period->status === 'closed', 403, 'Month closed.');
        if ($month === MessHelper::CUTOVER_MONTH) {
            MessHelper::assertCutoverWritable(false);
        }

        return view('deposits.form', [
            'deposit' => null,
            'members' => $this->activePayers(),
            'date' => $this->defaultDate($month),
            'requestKey' => (string) Str::uuid(),
        ]);
    }

    public function storeDeposit(Request $request): RedirectResponse
    {
        $data = $this->validatedDeposit($request, false);
        $actorId = (int) $request->attributes->get('mess_user')->id;
        $amount = $this->positiveMoney($data['amount']);
        $month = substr($data['deposit_date'], 0, 7).'-01';

        try {
            $id = DB::transaction(function () use ($request, $data, $amount, $actorId, $month): int {
                $this->lockedActor($actorId, true);
                $previous = DB::table('manual_deposits')
                    ->where('request_key', $data['request_key'])->first(['id']);
                if ($previous) {
                    return (int) $previous->id;
                }
                $period = $this->openPeriod($month);
                $memberId = $this->activePayer((int) $data['member_id']);
                if ($month === MessHelper::CUTOVER_MONTH.'-01') {
                    MessHelper::assertCutoverMember($memberId);
                }
                $record = [
                    'period_id' => $period->id,
                    'deposit_date' => $data['deposit_date'],
                    'member_id' => $memberId,
                    'deposit_type' => $data['deposit_type'],
                    'amount' => $amount,
                    'remarks' => $data['remarks'] ?? null,
                    'status' => 'active',
                    'revision' => 1,
                    'request_key' => $data['request_key'],
                    'created_by' => $actorId,
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
                $id = DB::table('manual_deposits')->insertGetId($record);
                $this->postDeposit($period->id, $record, $id, $actorId);
                $this->audit($request, $actorId, $period->id, 'deposit.created',
                    'manual_deposits', $id, null, $this->depositSnapshot($record, $id));

                return $id;
            }, 3);
        } catch (QueryException $e) {
            $previous = DB::table('manual_deposits')->where('request_key', $data['request_key'])->first(['id']);
            if (! $previous || (int) ($e->errorInfo[1] ?? 0) !== 1062) {
                throw $e;
            }
            $id = (int) $previous->id;
        }

        return redirect()->route('deposits.index', ['month' => substr($data['deposit_date'], 0, 7)])
            ->with('status', 'Deposit #'.$id.' saved and credited exactly once.');
    }

    public function editDeposit(int $deposit): View
    {
        $record = DB::table('manual_deposits')->where('id', $deposit)->first();
        abort_unless($record && $record->status === 'active', 404);
        $this->existingOpenPeriod((int) $record->period_id, false);

        // Include the original member even if they have since become inactive.
        $members = DB::table('users')->where('status', 'active')
            ->orWhere('id', $record->member_id)
            ->orderBy('name')->get(['id', 'name', 'role', 'status']);

        return view('deposits.form', [
            'deposit' => $record,
            'members' => $members,
            'date' => $record->deposit_date,
            'requestKey' => null,
        ]);
    }

    public function updateDeposit(Request $request, int $deposit): RedirectResponse
    {
        $data = $this->validatedDeposit($request, true);
        $actorId = (int) $request->attributes->get('mess_user')->id;
        $amount = $this->positiveMoney($data['amount']);

        DB::transaction(function () use ($request, $deposit, $data, $actorId, $amount): void {
            $this->lockedActor($actorId, true);
            $previous = DB::table('manual_deposits')->where('id', $deposit)->first();
            abort_unless($previous, 404);
            $period = $this->existingOpenPeriod((int) $previous->period_id);
            $entry = DB::table('manual_deposits')->where('id', $deposit)->lockForUpdate()->first();
            $this->assertActiveRevision($entry, (int) $data['revision']);

            if (substr($data['deposit_date'], 0, 7) !== substr($period->period_month, 0, 7)) {
                throw ValidationException::withMessages([
                    'deposit_date' => 'Deposit date must remain in its original month.',
                ]);
            }

            if ((int) $data['member_id'] !== (int) $entry->member_id) {
                $this->activePayer((int) $data['member_id']);
            }

            if ($period->period_month === MessHelper::CUTOVER_MONTH.'-01') {
                MessHelper::assertCutoverMember((int) $data['member_id']);
            }

            $before = $this->depositSnapshot((array) $entry, $deposit);
            $this->reverseSource('manual_deposit', $deposit, $actorId, $entry->deposit_type);
            $changes = [
                'deposit_date' => $data['deposit_date'],
                'member_id' => (int) $data['member_id'],
                'deposit_type' => $data['deposit_type'],
                'amount' => $amount,
                'remarks' => $data['remarks'] ?? null,
                'revision' => (int) $entry->revision + 1,
                'updated_by' => $actorId,
                'updated_at' => now(),
            ];
            DB::table('manual_deposits')->where('id', $deposit)->update($changes);
            $record = array_merge((array) $entry, $changes);
            $this->postDeposit($period->id, $record, $deposit, $actorId);
            $this->audit($request, $actorId, $period->id, 'deposit.updated', 'manual_deposits',
                $deposit, $before, $this->depositSnapshot($record, $deposit));
        }, 3);

        return redirect()->route('deposits.index', ['month' => substr($data['deposit_date'], 0, 7)])
            ->with('status', 'Deposit corrected. Old posting reversed and new posting created.');
    }

    public function cancelDeposit(Request $request, int $deposit): RedirectResponse
    {
        $data = $request->validate([
            'revision' => ['required', 'integer', 'min:1'],
            'cancel_reason' => ['required', 'string', 'max:500'],
        ]);
        $reason = trim($data['cancel_reason']);
        if ($reason === '') {
            throw ValidationException::withMessages(['cancel_reason' => 'Cancellation reason is required.']);
        }
        $actorId = (int) $request->attributes->get('mess_user')->id;

        $month = DB::transaction(function () use ($request, $deposit, $data, $reason, $actorId): string {
            $this->lockedActor($actorId, true);
            $previous = DB::table('manual_deposits')->where('id', $deposit)->first();
            abort_unless($previous, 404);
            $period = $this->existingOpenPeriod((int) $previous->period_id);
            $entry = DB::table('manual_deposits')->where('id', $deposit)->lockForUpdate()->first();
            $this->assertActiveRevision($entry, (int) $data['revision']);

            $this->reverseSource('manual_deposit', $deposit, $actorId, $entry->deposit_type);
            DB::table('manual_deposits')->where('id', $deposit)->update([
                'status' => 'cancelled',
                'cancelled_by' => $actorId,
                'cancelled_at' => now(),
                'cancel_reason' => $reason,
                'revision' => (int) $entry->revision + 1,
                'updated_by' => $actorId,
                'updated_at' => now(),
            ]);
            $this->audit($request, $actorId, $period->id, 'deposit.cancelled',
                'manual_deposits', $deposit, $this->depositSnapshot((array) $entry, $deposit),
                ['status' => 'cancelled', 'reason' => $reason]);

            return substr($entry->deposit_date, 0, 7);
        }, 3);

        return redirect()->route('deposits.index', ['month' => $month])
            ->with('status', 'Deposit cancelled. Linked credits and fund postings reversed.');
    }

    private function selectedMonth(Request $request): string
    {
        $value = $request->query('month', now('Asia/Dhaka')->format('Y-m'));
        if (! is_string($value) || ! preg_match('/\A[2-9]\d{3}-(?:0[1-9]|1[0-2])\z/D', $value)) {
            throw ValidationException::withMessages(['month' => 'Choose a valid accounting month.']);
        }

        return $value < self::FIRST_MONTH ? self::FIRST_MONTH : $value;
    }

    private function defaultDate(string $month): string
    {
        $today = now('Asia/Dhaka')->toDateString();
        if ($month === MessHelper::CUTOVER_MONTH) {
            return MessHelper::CUTOVER_DATE;
        }

        return substr($today, 0, 7) === $month ? $today : $month.'-01';
    }

    private function validatedBazar(Request $request, bool $editing): array
    {
        $rules = [
            'bazar_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:2026-12-31'],
            'amount' => ['required', 'regex:/\A(?:0|[1-9]\d{0,13})(?:\.\d{1,2})?\z/D'],
            'funding_source' => ['required', Rule::in(['member', 'fund'])],
            'payer_member_id' => ['nullable', 'integer', 'min:1'],
            'remarks' => ['nullable', 'string', 'max:500'],
        ];
        $rules[$editing ? 'revision' : 'request_key'] = $editing
            ? ['required', 'integer', 'min:1'] : ['required', 'uuid'];

        $data = $request->validate($rules);
        if ($data['funding_source'] === 'member' && empty($data['payer_member_id'])) {
            throw ValidationException::withMessages([
                'payer_member_id' => 'Select the member whose own money paid for this bazar.',
            ]);
        }

        return $data;
    }

    private function validatedDeposit(Request $request, bool $editing): array
    {
        $rules = [
            'deposit_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:2026-12-31'],
            'member_id' => ['required', 'integer', 'min:1'],
            'deposit_type' => ['required', Rule::in(['member_advance', 'common_fund'])],
            'amount' => ['required', 'regex:/\A(?:0|[1-9]\d{0,13})(?:\.\d{1,2})?\z/D'],
            'remarks' => ['nullable', 'string', 'max:500'],
        ];
        $rules[$editing ? 'revision' : 'request_key'] = $editing
            ? ['required', 'integer', 'min:1'] : ['required', 'uuid'];

        return $request->validate($rules);
    }

    private function positiveMoney(string $amount): string
    {
        $cents = MessHelper::moneyToCents($amount);
        if ($cents < 1) {
            throw ValidationException::withMessages(['amount' => 'Amount must be greater than zero.']);
        }

        return MessHelper::centsToMoney($cents);
    }

    private function activePayers(): \Illuminate\Support\Collection
    {
        return DB::table('users')->where('status', 'active')
            ->orderBy('name')->get(['id', 'name', 'role', 'status']);
    }

    private function activePayer(int $id): int
    {
        $payer = DB::table('users')->where('id', $id)->lockForUpdate()
            ->first(['id', 'status']);
        if (! $payer || $payer->status !== 'active') {
            throw ValidationException::withMessages([
                'member_id' => 'Select an active member.',
                'payer_member_id' => 'Select an active payer.',
            ]);
        }

        return $id;
    }

    private function payerFor(string $funding, mixed $id, mixed $currentId = null): ?int
    {
        if ($funding === 'fund') {
            return null;
        }

        $payerId = (int) $id;
        if ($payerId < 1) {
            throw ValidationException::withMessages(['payer_member_id' => 'Choose a payer.']);
        }

        // Historical corrections may keep the original payer after deactivation.
        if ($currentId !== null && $payerId === (int) $currentId) {
            return $payerId;
        }

        return $this->activePayer($payerId);
    }

    private function lockedActor(int $actorId, bool $operatorOnly = false): object
    {
        return MessHelper::lockMealActor($actorId, $operatorOnly);
    }

    private function assertEditor(object $actor, object $entry): void
    {
        abort_unless($actor->status === 'active' && (
            MessHelper::canManageMealOperations($actor)
            || ((int) $entry->shopper_id === (int) $actor->id && $entry->funding_source !== 'fund')
        ), 403);
    }

    private function assertActiveRevision(object $record, int $revision): void
    {
        if ($record->status !== 'active' || (int) $record->revision !== $revision) {
            throw ValidationException::withMessages([
                'revision' => 'This entry was already changed or cancelled. Refresh before editing.',
            ]);
        }
    }

    private function openPeriod(string $month): object
    {
        if ($month === MessHelper::CUTOVER_MONTH.'-01') {
            MessHelper::assertCutoverWritable();
        }

        DB::table('monthly_periods')->insertOrIgnore([
            'period_month' => $month,
            'status' => 'open',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $this->existingOpenPeriod((int) DB::table('monthly_periods')
            ->where('period_month', $month)->value('id'));
    }

    private function existingOpenPeriod(int $id, bool $lock = true): object
    {
        $query = DB::table('monthly_periods')->where('id', $id);
        $month = $query->value('period_month');
        if ($month === MessHelper::CUTOVER_MONTH.'-01') {
            MessHelper::assertCutoverWritable($lock);
        }
        $period = $lock ? $query->lockForUpdate()->first() : $query->first();
        abort_unless($period, 404);

        if ($period->status !== 'open') {
            throw ValidationException::withMessages([
                'date' => 'The selected month is closed. Only Admin can reopen it.',
            ]);
        }

        return $period;
    }

    private function postBazar(int $periodId, array $record, int $id, int $actorId): void
    {
        $revision = (int) $record['revision'];
        $memberPaid = $record['funding_source'] === 'member';
        $this->postLedger([
            'period_id' => $periodId,
            'entry_date' => $record['bazar_date'],
            'account_type' => $memberPaid ? 'meal' : 'bazar_fund',
            'member_id' => $memberPaid ? (int) $record['payer_member_id'] : null,
            'entry_kind' => $memberPaid ? 'bazar_credit' : 'fund_spend',
            'amount' => $memberPaid ? $record['amount'] : MessHelper::negateMoney($record['amount']),
            'source_type' => 'bazar',
            'source_id' => $id,
            'posting_key' => "bazar:{$id}:revision:{$revision}:".($memberPaid ? 'credit' : 'fund'),
            'remarks' => $record['remarks'] ?? null,
            'created_by' => $actorId,
        ]);
    }

    private function postDeposit(int $periodId, array $record, int $id, int $actorId): void
    {
        $revision = (int) $record['revision'];

        $base = [
            'period_id' => $periodId,
            'entry_date' => $record['deposit_date'],
            'source_type' => 'manual_deposit',
            'source_id' => $id,
            'remarks' => $record['remarks'] ?? null,
            'created_by' => $actorId,
        ];

        // Every manual deposit credits its owner exactly once.
        $this->postLedger($base + [
            'account_type' => 'meal',
            'member_id' => (int) $record['member_id'],
            'entry_kind' => 'deposit_credit',
            'amount' => $record['amount'],
            'posting_key' => "deposit:{$id}:revision:{$revision}:member_credit",
        ]);

        // Common-fund deposits additionally increase shared cash, not member credit.
        if ($record['deposit_type'] === 'common_fund') {
            $this->postLedger($base + [
                'account_type' => 'bazar_fund',
                'member_id' => null,
                'entry_kind' => 'fund_deposit',
                'amount' => $record['amount'],
                'posting_key' => "deposit:{$id}:revision:{$revision}:fund_inflow",
            ]);
        }
    }

    private function postLedger(array $data): void
    {
        DB::table('account_ledger_entries')->insert($data + ['created_at' => now()]);
    }

    private function reverseSource(string $type, int $id, int $actorId, ?string $depositType = null): void
    {
        $active = DB::table('account_ledger_entries as l')
            ->where('l.source_type', $type)
            ->where('l.source_id', $id)
            ->whereNull('l.reversal_of_id')
            ->whereNotExists(function ($query): void {
                $query->selectRaw('1')
                    ->from('account_ledger_entries as r')
                    ->whereColumn('r.reversal_of_id', 'l.id');
            })
            ->orderBy('l.id')
            ->lockForUpdate()
            ->get();

        $expected = $type === 'bazar' ? 1 : ($depositType === 'common_fund' ? 2 : 1);
        if ($active->count() !== $expected) {
            throw ValidationException::withMessages([
                'revision' => 'Ledger postings do not match this transaction. No changes were saved.',
            ]);
        }

        if ($type === 'manual_deposit') {
            $credit = $active->where('account_type', 'meal')
                ->where('entry_kind', 'deposit_credit');
            $fund = $active->where('account_type', 'bazar_fund')
                ->where('entry_kind', 'fund_deposit');

            if ($credit->count() !== 1 || $fund->count() !== ($depositType === 'common_fund' ? 1 : 0)) {
                throw ValidationException::withMessages([
                    'revision' => 'Deposit ledger configuration is inconsistent. No changes were saved.',
                ]);
            }
        } elseif (! in_array($active->first()->entry_kind, ['bazar_credit', 'fund_spend'], true)) {
            throw ValidationException::withMessages([
                'revision' => 'Unexpected Bazar posting type. No changes were saved.',
            ]);
        }

        foreach ($active as $entry) {
            $this->postLedger([
                'period_id' => $entry->period_id,
                'entry_date' => $entry->entry_date,
                'account_type' => $entry->account_type,
                'member_id' => $entry->member_id,
                'entry_kind' => 'reversal',
                'amount' => MessHelper::negateMoney((string) $entry->amount),
                'source_type' => $type,
                'source_id' => $id,
                'posting_key' => 'reverse:'.$entry->posting_key,
                'reversal_of_id' => $entry->id,
                'remarks' => 'Correction or cancellation of original posting #'.$entry->id,
                'created_by' => $actorId,
            ]);
        }
    }

    private function bazarSnapshot(array $data, int $id): array
    {
        return [
            'id' => $id,
            'date' => $data['bazar_date'],
            'shopper_id' => $data['shopper_id'],
            'funding_source' => $data['funding_source'],
            'payer_member_id' => $data['payer_member_id'],
            'amount' => $data['amount'],
            'remarks' => $data['remarks'],
            'status' => $data['status'],
            'revision' => $data['revision'],
        ];
    }

    private function depositSnapshot(array $data, int $id): array
    {
        return [
            'id' => $id,
            'date' => $data['deposit_date'],
            'member_id' => $data['member_id'],
            'deposit_type' => $data['deposit_type'],
            'amount' => $data['amount'],
            'remarks' => $data['remarks'],
            'status' => $data['status'],
            'revision' => $data['revision'],
        ];
    }

    private function audit(
        Request $request,
        int $actorId,
        int $periodId,
        string $action,
        string $type,
        int $id,
        ?array $before,
        array $after
    ): void {
        DB::table('audit_logs')->insert([
            'actor_id' => $actorId,
            'period_id' => $periodId,
            'action' => $action,
            'entity_type' => $type,
            'entity_id' => $id,
            'old_data' => $before === null ? null : json_encode($before, JSON_THROW_ON_ERROR),
            'new_data' => json_encode($after, JSON_THROW_ON_ERROR),
            'ip_address' => $request->ip(),
            'created_at' => now(),
        ]);
    }
}
