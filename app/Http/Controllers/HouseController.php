<?php

namespace App\Http\Controllers;

use App\Helpers\MessHelper;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class HouseController extends Controller
{
    private const FIRST_MONTH = '2027-01';
    private const CHARGES = ['rent', 'gas', 'electricity', 'internet', 'bua', 'development_fee', 'other'];

    public function index(Request $request): View
    {
        $month = $this->month($request);
        $actor = $request->attributes->get('mess_user');
        $admin = $actor->role === 'admin' && $actor->status === 'active';

        $members = DB::table('users')
            ->when(! $admin, fn ($q) => $q->where('id', $actor->id))
            ->select('id', 'name', 'role', 'status')
            ->orderBy('name')->get();

        $overview = [];
        foreach ($members as $member) {
            $overview[] = [
                'member' => $member,
                'balance' => $this->balance((int) $member->id, $month),
                'bill' => DB::table('house_bills as b')
                    ->join('monthly_periods as p', 'p.id', '=', 'b.period_id')
                    ->where('b.member_id', $member->id)
                    ->where('p.period_month', $month.'-01')
                    ->first(['b.id', 'b.status']),
            ];
        }

        return view('house.index', compact('month', 'actor', 'admin', 'overview'));
    }

    public function show(Request $request, int $member): View
    {
        $actor = $request->attributes->get('mess_user');
        $admin = $actor->role === 'admin' && $actor->status === 'active';
        abort_unless($admin || (int) $actor->id === $member, 403);

        $month = $this->month($request);
        $user = DB::table('users')->where('id', $member)->first(['id', 'name', 'role', 'status', 'joined_on', 'created_at']);
        abort_unless($user, 404);

        $period = DB::table('monthly_periods')->where('period_month', $month.'-01')->first();
        $bill = $period ? DB::table('house_bills')
            ->where('period_id', $period->id)->where('member_id', $member)->first() : null;
        $items = $bill ? DB::table('house_bill_items')
            ->where('house_bill_id', $bill->id)->orderBy('id')->get() : collect();

        $payments = DB::table('house_payments')
            ->where('member_id', $member)
            ->where('payment_date', '>=', $month.'-01')
            ->where('payment_date', '<', CarbonImmutable::parse($month.'-01')->addMonth()->toDateString())
            ->orderByDesc('payment_date')->orderByDesc('id')->get();

        $allocations = collect();
        if ($payments->isNotEmpty()) {
            $allocations = DB::table('house_payment_allocations as a')
                ->join('house_bill_items as i', 'i.id', '=', 'a.house_bill_item_id')
                ->whereIn('a.house_payment_id', $payments->pluck('id'))
                ->select('a.house_payment_id', 'a.amount', 'a.reversed_at', 'i.charge_type', 'i.charge_month')
                ->orderBy('i.charge_month')->get()->groupBy('house_payment_id');
        }

        // Meal opening may create the same row with a provisional House 0.00.
        // Treat House opening as verified only after a distinct Admin audit event.
        $houseOpeningVerified = DB::table('audit_logs')
            ->where('action', 'house.opening.saved')
            ->where('entity_type', 'opening_member_balances')
            ->where('entity_id', $member)->exists();

        return view('house.show', [
            'month' => $month, 'actor' => $actor, 'admin' => $admin,
            'user' => $user, 'period' => $period, 'bill' => $bill, 'items' => $items,
            'payments' => $payments, 'allocations' => $allocations,
            'balance' => $this->balance($member, $month),
            'openingExists' => $houseOpeningVerified
                || ($user->joined_on !== null && $user->joined_on >= '2027-01-01')
                || ($user->joined_on === null && (string) $user->created_at >= '2027-01-01'),
        ]);
    }

    public function defaults(int $member): View
    {
        $user = $this->findMember($member);
        $defaults = DB::table('house_charge_defaults')
            ->where('member_id', $member)->pluck('default_amount', 'charge_type');

        return view('house.defaults', [
            'user' => $user, 'defaults' => $defaults, 'charges' => self::CHARGES,
        ]);
    }

    public function saveDefaults(Request $request, int $member): RedirectResponse
    {
        $data = $this->validatedCharges($request);
        $actorId = (int) $request->attributes->get('mess_user')->id;

        DB::transaction(function () use ($request, $member, $data, $actorId): void {
            $this->lockAdmin($actorId);
            $this->findMember($member, true);
            $before = DB::table('house_charge_defaults')
                ->where('member_id', $member)->orderBy('charge_type')
                ->lockForUpdate()->get()->pluck('default_amount', 'charge_type')->all();

            foreach ($data as $kind => $amount) {
                DB::table('house_charge_defaults')->updateOrInsert(
                    ['member_id' => $member, 'charge_type' => $kind],
                    ['default_amount' => $amount, 'updated_by' => $actorId,
                        'updated_at' => now()]
                );
            }
            $this->audit($request, $actorId, null, 'house.defaults.saved',
                'users', $member, $before, $data);
        }, 3);

        return redirect()->route('house.show', ['member' => $member])
            ->with('status', 'Monthly default charges saved. Existing bills are unchanged.');
    }

    public function billForm(Request $request, int $member): View
    {
        $month = $this->month($request);
        $user = $this->findMember($member);
        $period = DB::table('monthly_periods')->where('period_month', $month.'-01')->first();
        abort_if($period && $period->status === 'closed', 403);

        $bill = $period ? DB::table('house_bills')
            ->where('period_id', $period->id)->where('member_id', $member)->first() : null;

        $amounts = $bill
            ? DB::table('house_bill_items')->where('house_bill_id', $bill->id)
                ->pluck('amount', 'charge_type')
            : DB::table('house_charge_defaults')->where('member_id', $member)
                ->pluck('default_amount', 'charge_type');

        return view('house.bill', [
            'month' => $month, 'user' => $user, 'bill' => $bill,
            'amounts' => $amounts, 'charges' => self::CHARGES,
        ]);
    }

    public function saveBill(Request $request, int $member): RedirectResponse
    {
        $data = $request->validate(['month' => ['required', 'date_format:Y-m']]);
        $month = $this->validMonth($data['month']);
        $charges = $this->validatedCharges($request);
        $actorId = (int) $request->attributes->get('mess_user')->id;

        DB::transaction(function () use ($request, $member, $month, $charges, $actorId): void {
            $this->lockAdmin($actorId);
            $this->findMember($member, true);
            $period = $this->openPeriod($month.'-01');

            $lifecycle = DB::table('users')->where('id', $member)
                ->first(['joined_on', 'left_on']);
            if (($lifecycle->joined_on && $lifecycle->joined_on > CarbonImmutable::parse($month.'-01')->endOfMonth()->toDateString())
                || ($lifecycle->left_on && $lifecycle->left_on < $month.'-01')) {
                throw ValidationException::withMessages(['month' =>
                    'This member was not part of the House for the selected billing month.']);
            }

            // Prevent retroactive claim edits after cash has been allocated.
            if (DB::table('house_payments')
                ->where('member_id', $member)->where('status', 'posted')
                ->where('payment_date', '>=', $month.'-01')->exists()) {
                throw ValidationException::withMessages(['month' =>
                    'A later House payment already exists. Void the affected recent payments before modifying this bill.']);
            }

            $bill = DB::table('house_bills')
                ->where('period_id', $period->id)->where('member_id', $member)
                ->lockForUpdate()->first();

            if (! $bill) {
                $billId = DB::table('house_bills')->insertGetId([
                    'period_id' => $period->id, 'member_id' => $member,
                    'status' => 'posted', 'generated_by' => $actorId,
                    'posted_by' => $actorId, 'posted_at' => now(),
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            } else {
                $billId = (int) $bill->id;
            }

            $previousItems = DB::table('house_bill_items')
                ->where('period_id', $period->id)->where('member_id', $member)
                ->where('charge_month', $month.'-01')
                ->where('is_opening_component', 0)
                ->orderBy('id')->lockForUpdate()->get()->keyBy('charge_type');

            // Detached historical lines retain their IDs/ledger audit trail.
            // Do not modify current bill amounts after cash was allocated.
            if ($previousItems->isNotEmpty() && DB::table('house_payment_allocations')
                ->whereIn('house_bill_item_id', $previousItems->pluck('id'))
                ->whereNull('reversed_at')->exists()) {
                foreach ($charges as $type => $amount) {
                    $old = $previousItems->get($type);
                    $effective = $old && $old->house_bill_id !== null
                        ? (string) $old->amount : '0.00';
                    if ($effective !== $amount) {
                        throw ValidationException::withMessages(['charges' =>
                            'This bill has linked payment allocations. Correct receipts before changing charges.']);
                    }
                }
            }

            foreach ($charges as $type => $amount) {
                $previous = $previousItems->get($type);
                $newCents = MessHelper::moneyToCents($amount);

                // MySQL chk_house_item_amount requires amount > 0.
                // Zero charge means there is no active posted bill item.
                if ($newCents === 0) {
                    if ($previous && $previous->house_bill_id !== null) {
                        $this->reverseActive('house_bill_item', (int) $previous->id, $actorId, 1);
                        DB::table('house_bill_items')->where('id', $previous->id)
                            ->update([
                                'house_bill_id' => null,
                                'remarks' => 'Removed from posted monthly bill; historical source retained.',
                                'updated_at' => now(),
                            ]);
                    }
                    continue;
                }

                if (! $previous) {
                    $itemId = DB::table('house_bill_items')->insertGetId([
                        'house_bill_id' => $billId, 'period_id' => $period->id,
                        'member_id' => $member, 'charge_month' => $month.'-01',
                        'charge_type' => $type, 'amount' => $amount,
                        'is_opening_component' => 0,
                        'created_by' => $actorId, 'created_at' => now(), 'updated_at' => now(),
                    ]);
                } else {
                    $itemId = (int) $previous->id;
                    $wasActive = $previous->house_bill_id !== null;
                    if ($wasActive && (string) $previous->amount === $amount) {
                        continue;
                    }
                    if ($wasActive) {
                        $this->reverseActive('house_bill_item', $itemId, $actorId, 1);
                    }
                    DB::table('house_bill_items')->where('id', $itemId)->update([
                        'house_bill_id' => $billId,
                        'amount' => $amount,
                        'remarks' => null,
                        'updated_at' => now(),
                    ]);
                }

                $revision = DB::table('account_ledger_entries')
                    ->where('source_type', 'house_bill_item')
                    ->where('source_id', $itemId)
                    ->where('entry_kind', 'house_charge')->count() + 1;

                $this->ledger($period->id, $month.'-01', 'house', $member, 'house_charge',
                    $amount, 'house_bill_item', $itemId, "house:item:{$itemId}:{$revision}", $actorId);
            }

            DB::table('house_bills')->where('id', $billId)
                ->update(['status' => 'posted', 'posted_by' => $actorId, 'posted_at' => now(), 'updated_at' => now()]);

            // Previous unapplied cash can now be assigned to the newly posted bill.
            // Only the Development Fee portion becomes an actual Fund receipt.
            $advanceAllocated = $this->applyPriorAdvances($period, $member, $month.'-01', $actorId);

            $this->audit($request, $actorId, $period->id, 'house.bill.posted',
                'house_bills', $billId, $previousItems->map->amount->all(),
                ['charges' => $charges, 'prior_advance_allocated' => $advanceAllocated]);
        }, 3);

        return redirect()->route('house.show', ['member' => $member, 'month' => $month])
            ->with('status', 'House charges posted. Development Fund has not increased from billing alone.');
    }

    public function paymentForm(Request $request, int $member): View
    {
        $user = $this->findMember($member);
        abort_if(DB::table('users')->where('id', $member)
            ->where('settlement_status', 'settled')->exists(), 403, 'Final settlement already confirmed.');
        $month = $this->month($request);
        $period = DB::table('monthly_periods')->where('period_month', $month.'-01')->first();
        abort_if($period && $period->status === 'closed', 403);

        return view('house.payment', [
            'user' => $user, 'month' => $month, 'date' => $this->defaultDate($month),
            'balance' => $this->balance($member, $month),
            'requestKey' => (string) Str::uuid(),
        ]);
    }

    public function savePayment(Request $request, int $member): RedirectResponse
    {
        $data = $request->validate([
            'payment_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:2027-01-01'],
            'amount' => ['required', 'regex:/\A(?:0|[1-9]\d{0,13})(?:\.\d{1,2})?\z/D'],
            'payment_method' => ['required', Rule::in(['cash', 'bank', 'mobile_banking', 'other'])],
            'remarks' => ['nullable', 'string', 'max:500'],
            'request_key' => ['required', 'uuid'],
        ]);
        $amount = $this->positiveMoney($data['amount']);
        $month = substr($data['payment_date'], 0, 7);
        $actorId = (int) $request->attributes->get('mess_user')->id;

        try {
            DB::transaction(function () use ($request, $member, $data, $month, $amount, $actorId): void {
                $this->lockAdmin($actorId);
                $this->findMember($member, true);
                if (DB::table('users')->where('id', $member)
                    ->where('settlement_status', 'settled')->exists()) {
                    throw ValidationException::withMessages(['amount' =>
                        'Final settlement is confirmed. Additional House cash receipts are not permitted.']);
                }

                $previous = DB::table('house_payments')->where('request_key', $data['request_key'])->first();
                if ($previous) {
                    abort_unless((int) $previous->member_id === $member, 403);
                    return;
                }

                $period = $this->openPeriod($month.'-01');
                $memberInfo = DB::table('users')->where('id', $member)
                    ->first(['joined_on', 'created_at']);

                if ($memberInfo && (
                    ($memberInfo->joined_on && $memberInfo->joined_on < '2027-01-01')
                    || (! $memberInfo->joined_on && substr((string) $memberInfo->created_at, 0, 10) < '2027-01-01')
                ) && ! DB::table('audit_logs')
                    ->where('action', 'house.opening.saved')
                    ->where('entity_type', 'opening_member_balances')
                    ->where('entity_id', $member)->exists()) {
                    throw ValidationException::withMessages(['amount' =>
                        'Verify this existing member’s January 2027 House opening and historical fee claims before accepting payment.']);
                }

                $later = DB::table('house_payments')->where('member_id', $member)
                    ->where('status', 'posted')
                    ->where('payment_date', '>', $data['payment_date'])->exists();

                if ($later) {
                    throw ValidationException::withMessages(['payment_date' =>
                        'Record House payments chronologically so fee-first FIFO allocations remain correct.']);
                }

                $receipt = 'HM-'.strtoupper(Str::random(20));
                $paymentId = DB::table('house_payments')->insertGetId([
                    'period_id' => $period->id, 'member_id' => $member,
                    'payment_date' => $data['payment_date'], 'amount' => $amount,
                    'payment_method' => $data['payment_method'],
                    'receipt_number' => $receipt, 'request_key' => $data['request_key'],
                    'remarks' => $data['remarks'] ?? null,
                    'status' => 'posted', 'received_by' => $actorId,
                    'created_at' => now(), 'updated_at' => now(),
                ]);

                $remaining = MessHelper::moneyToCents($amount);
                $feeCollected = 0;

                $items = DB::table('house_bill_items as i')
                    ->leftJoin('house_bills as b', 'b.id', '=', 'i.house_bill_id')
                    ->where('i.member_id', $member)
                    ->where('i.charge_month', '<=', $data['payment_date'])
                    ->where(function ($q): void {
                        $q->where('i.is_opening_component', 1)
                            ->orWhere('b.status', 'posted');
                    })
                    ->orderByRaw("CASE WHEN i.charge_type = 'development_fee' THEN 0 ELSE 1 END")
                    ->orderBy('i.charge_month')
                    ->orderBy('i.id')
                    ->get(['i.id', 'i.amount', 'i.charge_type']);

                $allocated = collect();
                if ($items->isNotEmpty()) {
                    $allocated = DB::table('house_payment_allocations')
                        ->whereIn('house_bill_item_id', $items->pluck('id'))
                        ->whereNull('reversed_at')
                        ->select('house_bill_item_id')
                        ->selectRaw('SUM(amount) AS used_amount')
                        ->groupBy('house_bill_item_id')
                        ->get()->keyBy('house_bill_item_id');
                }

                foreach ($items as $item) {
                    if ($remaining <= 0) {
                        break;
                    }
                    $used = MessHelper::moneyToCents((string) ($allocated->get($item->id)?->used_amount ?? '0.00'));
                    $outstanding = MessHelper::moneyToCents((string) $item->amount) - $used;
                    if ($outstanding <= 0) {
                        continue;
                    }

                    $take = min($remaining, $outstanding);
                    DB::table('house_payment_allocations')->insert([
                        'house_payment_id' => $paymentId,
                        'house_bill_item_id' => $item->id,
                        'amount' => MessHelper::centsToMoney($take),
                        'allocation_key' => "house:payment:{$paymentId}:item:{$item->id}",
                        'allocated_by' => $actorId,
                        'allocated_at' => now(),
                    ]);
                    $remaining -= $take;
                    if ($item->charge_type === 'development_fee') {
                        $feeCollected += $take;
                    }
                }

                $this->ledger($period->id, $data['payment_date'], 'house', $member,
                    'house_payment', MessHelper::negateMoney($amount), 'house_payment',
                    $paymentId, "house:payment:{$paymentId}:cash", $actorId);

                if ($feeCollected > 0) {
                    $this->ledger($period->id, $data['payment_date'], 'development_fund',
                        null, 'development_fee_collection', MessHelper::centsToMoney($feeCollected),
                        'house_payment', $paymentId, "house:payment:{$paymentId}:development_fee", $actorId);
                }

                $this->audit($request, $actorId, $period->id, 'house.payment.received',
                    'house_payments', $paymentId, null, [
                        'member_id' => $member, 'amount' => $amount,
                        'receipt_number' => $receipt,
                        'allocated_development_fee' => MessHelper::centsToMoney($feeCollected),
                        'unapplied_advance' => MessHelper::centsToMoney($remaining),
                    ]);
            }, 3);
        } catch (QueryException $e) {
            $existing = DB::table('house_payments')
                ->where('request_key', $data['request_key'])->where('member_id', $member)->exists();
            if (! $existing || (int) ($e->errorInfo[1] ?? 0) !== 1062) {
                throw $e;
            }
        }

        return redirect()->route('house.show', ['member' => $member, 'month' => $month])
            ->with('status', 'House receipt saved. Development Fund was credited only for allocated Development Fees.');
    }

    public function voidPayment(Request $request, int $payment): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);
        $reason = trim($data['reason']);
        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => 'A reason is required.']);
        }
        $actorId = (int) $request->attributes->get('mess_user')->id;

        $info = DB::transaction(function () use ($request, $payment, $actorId, $reason): array {
            $this->lockAdmin($actorId);
            $record = DB::table('house_payments')->where('id', $payment)->first();
            abort_unless($record, 404);

            if (DB::table('users')->where('id', $record->member_id)
                ->where('settlement_status', 'settled')->exists()) {
                throw ValidationException::withMessages(['reason' =>
                    'A confirmed final settlement uses this account. House receipts cannot be voided afterward.']);
            }

            $period = $this->openExistingPeriod((int) $record->period_id);

            $record = DB::table('house_payments')->where('id', $payment)->lockForUpdate()->first();
            abort_unless($record->status === 'posted', 409, 'Receipt already voided.');

            if (DB::table('house_payments')
                ->where('member_id', $record->member_id)->where('status', 'posted')
                ->where(function ($q) use ($record): void {
                    $q->where('payment_date', '>', $record->payment_date)
                        ->orWhere(function ($same) use ($record): void {
                            $same->where('payment_date', $record->payment_date)
                                ->where('id', '>', $record->id);
                        });
                })->exists()) {
                throw ValidationException::withMessages(['reason' =>
                    'Void the latest House payment first to preserve FIFO allocations.']);
            }

            $this->reverseActive('house_payment', $payment, $actorId, null);

            DB::table('house_payment_allocations')
                ->where('house_payment_id', $payment)->whereNull('reversed_at')
                ->update(['reversed_by' => $actorId, 'reversed_at' => now(),
                    'reversal_reason' => $reason]);
            DB::table('house_payments')->where('id', $payment)->update([
                'status' => 'voided', 'voided_by' => $actorId,
                'voided_at' => now(), 'void_reason' => $reason, 'updated_at' => now(),
            ]);

            $this->audit($request, $actorId, $period->id, 'house.payment.voided',
                'house_payments', $payment, ['status' => 'posted', 'amount' => $record->amount],
                ['status' => 'voided', 'reason' => $reason]);

            return ['member_id' => $record->member_id, 'month' => substr($record->payment_date, 0, 7)];
        }, 3);

        return redirect()->route('house.show', ['member' => $info['member_id'], 'month' => $info['month']])
            ->with('status', 'Receipt voided. House and Development Fund entries reversed.');
    }

    public function openingForm(int $member): View
    {
        $user = $this->findMember($member);
        $jan = DB::table('monthly_periods')->where('period_month', '2027-01-01')->first();
        $existing = $jan ? DB::table('opening_member_balances')
            ->where('period_id', $jan->id)->where('member_id', $member)->first() : null;
        $claims = $jan ? DB::table('house_bill_items')
            ->where('period_id', $jan->id)->where('member_id', $member)
            ->where('is_opening_component', 1)->orderBy('charge_month')->get() : collect();

        $feeText = $claims->where('charge_type', 'development_fee')
            ->map(fn ($item) => substr($item->charge_month, 0, 7).' '.$item->amount)->implode("\n");

        return view('house.opening', compact('user', 'existing', 'feeText'));
    }

    public function saveOpening(Request $request, int $member): RedirectResponse
    {
        $data = $request->validate([
            'house_due' => ['required', 'regex:/\A-?(?:0|[1-9]\d{0,13})(?:\.\d{1,2})?\z/D'],
            'evidence' => ['required', 'string', 'max:500'],
            'fee_claims' => ['nullable', 'string', 'max:3000'],
        ]);
        $actorId = (int) $request->attributes->get('mess_user')->id;
        $due = MessHelper::signedMoneyToCents($data['house_due']);
        $feeClaims = [];
        $feeSum = 0;
        foreach (preg_split('/\r\n|\r|\n/', trim((string) ($data['fee_claims'] ?? ''))) as $line) {
            if (trim($line) === '') continue;
            if (! preg_match('/\A(20\d{2}-(?:0[1-9]|1[0-2]))\s+([0-9]+(?:\.[0-9]{1,2})?)\z/D', trim($line), $match)
                || $match[1] >= '2027-01') {
                throw ValidationException::withMessages(['fee_claims' =>
                    'Enter one pre-2027 fee per line, like 2026-11 100.00.']);
            }
            if (isset($feeClaims[$match[1]])) {
                throw ValidationException::withMessages(['fee_claims' => 'Duplicate fee month: '.$match[1]]);
            }
            $fee = $this->positiveMoney($match[2]);
            $feeClaims[$match[1]] = $fee;
            $feeSum += MessHelper::moneyToCents($fee);
        }
        if ($feeSum > max(0, $due)) {
            throw ValidationException::withMessages(['fee_claims' =>
                'Historical Development Fee claims cannot exceed the positive signed House opening due.']);
        }
        $remainder = max(0, $due) - $feeSum;

        DB::transaction(function () use ($request, $member, $actorId, $data, $due, $feeClaims, $remainder): void {
            $this->lockAdmin($actorId);
            $this->findMember($member, true);
            $jan = $this->openExistingMonth('2027-01-01');

            if (DB::table('house_payments')->where('member_id', $member)
                ->where('status', 'posted')->exists()) {
                throw ValidationException::withMessages(['house_due' =>
                    'Void existing House receipts before correcting opening claims.']);
            }

            $previous = DB::table('opening_member_balances')
                ->where('period_id', $jan->id)->where('member_id', $member)
                ->lockForUpdate()->first();

            if ($previous) {
                DB::table('opening_member_balances')->where('id', $previous->id)
                    ->update(['house_due' => MessHelper::centsToMoney($due), 'updated_at' => now()]);
            } else {
                DB::table('opening_member_balances')->insert([
                    'period_id' => $jan->id, 'member_id' => $member,
                    'meal_balance' => '0.00', 'house_due' => MessHelper::centsToMoney($due),
                    'evidence_note' => 'House opening entered; meal opening not yet verified.',
                    'entered_by' => $actorId, 'created_at' => now(), 'updated_at' => now(),
                ]);
            }

            // Opening fee claims describe existing debt; they are NOT new House charges.
            // Removing claims requires no existing allocations.
            $oldItems = DB::table('house_bill_items')
                ->where('period_id', $jan->id)->where('member_id', $member)
                ->where('is_opening_component', 1)->lockForUpdate()->get();
            if ($oldItems->isNotEmpty() && DB::table('house_payment_allocations')
                ->whereIn('house_bill_item_id', $oldItems->pluck('id'))->exists()) {
                throw ValidationException::withMessages(['fee_claims' =>
                    'Historical fee claims already have payment allocations and cannot be replaced.']);
            }
            DB::table('house_bill_items')->where('period_id', $jan->id)
                ->where('member_id', $member)->where('is_opening_component', 1)->delete();

            foreach ($feeClaims as $month => $fee) {
                $this->openingClaim($jan->id, $member, $month.'-01',
                    'development_fee', $fee, $actorId);
            }
            if ($remainder > 0) {
                $this->openingClaim($jan->id, $member, '2026-12-01',
                    'opening_other', MessHelper::centsToMoney($remainder), $actorId);
            }

            $this->audit($request, $actorId, $jan->id, 'house.opening.saved',
                'opening_member_balances', $member,
                ['house_due' => $previous?->house_due], [
                    'house_due' => MessHelper::centsToMoney($due),
                    'fee_claims' => $feeClaims, 'evidence' => trim($data['evidence']),
                ]);
        }, 3);

        return redirect()->route('house.show', ['member' => $member, 'month' => '2027-01'])
            ->with('status', 'House opening saved separately from Meal opening and fund cash.');
    }

    public function fund(Request $request): View
    {
        $actor = $request->attributes->get('mess_user');
        abort_unless($actor->status === 'active', 403);
        $month = $this->month($request);
        $jan = DB::table('monthly_periods')->where('period_month', '2027-01-01')->first();
        $opening = $jan ? DB::table('opening_fund_balances')
            ->where('period_id', $jan->id)->where('fund_type', 'development_fund')->first() : null;
        $movement = (string) DB::table('account_ledger_entries')
            ->where('account_type', 'development_fund')->sum('amount');
        $balance = MessHelper::signedMoneyToCents((string) ($opening?->opening_amount ?? '0.00'))
            + MessHelper::signedMoneyToCents($movement);

        $expenses = DB::table('development_expenses')
            ->where('expense_date', '>=', $month.'-01')
            ->where('expense_date', '<', CarbonImmutable::parse($month.'-01')->addMonth()->toDateString())
            ->orderByDesc('expense_date')->orderByDesc('id')->paginate(15)->withQueryString();

        $receipts = (string) DB::table('account_ledger_entries')
            ->where('account_type', 'development_fund')
            ->where('entry_kind', 'development_fee_collection')
            ->where('entry_date', '>=', $month.'-01')
            ->where('entry_date', '<', CarbonImmutable::parse($month.'-01')->addMonth()->toDateString())
            ->sum('amount');

        return view('fund.index', [
            'month' => $month, 'actor' => $actor, 'expenses' => $expenses,
            'fundBalance' => MessHelper::centsToMoney($balance),
            'opening' => $opening, 'receipts' => $receipts,
            'admin' => $actor->role === 'admin',
        ]);
    }

    public function saveFundOpening(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'opening_amount' => ['required', 'regex:/\A-?(?:0|[1-9]\d{0,13})(?:\.\d{1,2})?\z/D'],
            'evidence_note' => ['required', 'string', 'max:500'],
        ]);
        $amount = MessHelper::centsToMoney(MessHelper::signedMoneyToCents($data['opening_amount']));
        $actorId = (int) $request->attributes->get('mess_user')->id;

        DB::transaction(function () use ($request, $actorId, $data, $amount): void {
            $this->lockAdmin($actorId);
            $jan = $this->openExistingMonth('2027-01-01');
            $previous = DB::table('opening_fund_balances')
                ->where('period_id', $jan->id)->where('fund_type', 'development_fund')
                ->lockForUpdate()->first();
            $new = [
                'opening_amount' => $amount, 'evidence_note' => trim($data['evidence_note']),
                'verified_by' => $actorId, 'verified_at' => now(), 'updated_at' => now(),
            ];
            if ($previous) {
                DB::table('opening_fund_balances')->where('id', $previous->id)->update($new);
            } else {
                DB::table('opening_fund_balances')->insert($new + [
                    'period_id' => $jan->id, 'fund_type' => 'development_fund',
                    'entered_by' => $actorId, 'created_at' => now(),
                ]);
            }
            $this->audit($request, $actorId, $jan->id, 'development.opening.saved',
                'opening_fund_balances', $jan->id,
                ['amount' => $previous?->opening_amount],
                ['amount' => $amount, 'evidence' => trim($data['evidence_note'])]);
        }, 3);

        return redirect()->route('fund.index')->with('status', 'Verified Development Fund opening saved.');
    }

    public function expenseForm(Request $request, ?int $expense = null): View
    {
        $record = $expense ? DB::table('development_expenses')->where('id', $expense)->first() : null;
        if ($expense !== null) {
            abort_unless($record && $record->status === 'active', 404);
            $this->openExistingPeriod((int) $record->period_id, false);
        }
        $month = $record ? substr($record->expense_date, 0, 7) : $this->month($request);
        return view('fund.expense', [
            'record' => $record, 'date' => $record?->expense_date ?? $this->defaultDate($month),
            'requestKey' => (string) Str::uuid(),
        ]);
    }

    public function saveExpense(Request $request, ?int $expense = null): RedirectResponse
    {
        $rules = [
            'expense_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:2027-01-01'],
            'amount' => ['required', 'regex:/\A(?:0|[1-9]\d{0,13})(?:\.\d{1,2})?\z/D'],
            'purpose' => ['required', 'string', 'max:500'],
        ];
        $rules[$expense ? 'expected_amount' : 'request_key'] = $expense
            ? ['required', 'string'] : ['required', 'uuid'];

        $data = $request->validate($rules);
        $amount = $this->positiveMoney($data['amount']);
        $purpose = trim($data['purpose']);
        if ($purpose === '') {
            throw ValidationException::withMessages(['purpose' => 'Purpose is required.']);
        }

        $actorId = (int) $request->attributes->get('mess_user')->id;
        $month = substr($data['expense_date'], 0, 7);

        DB::transaction(function () use ($request, $data, $expense, $amount, $purpose, $actorId, $month): void {
            $this->lockAdmin($actorId);
            if ($expense === null) {
                $existing = DB::table('development_expenses')
                    ->where('request_key', $data['request_key'])->first();
                if ($existing) return;
                $period = $this->openPeriod($month.'-01');
                $id = DB::table('development_expenses')->insertGetId([
                    'period_id' => $period->id, 'expense_date' => $data['expense_date'],
                    'amount' => $amount, 'purpose' => $purpose,
                    'status' => 'active', 'request_key' => $data['request_key'],
                    'created_by' => $actorId, 'created_at' => now(), 'updated_at' => now(),
                ]);
                $revision = 1;
                $before = null;
            } else {
                $raw = DB::table('development_expenses')->where('id', $expense)->first();
                abort_unless($raw, 404);
                $period = $this->openExistingPeriod((int) $raw->period_id);
                $record = DB::table('development_expenses')->where('id', $expense)
                    ->lockForUpdate()->first();
                abort_unless($record->status === 'active', 409);
                if ((string) $record->amount !== (string) $data['expected_amount']) {
                    throw ValidationException::withMessages(['amount' =>
                        'This fund expense changed since opening the page. Reload it.']);
                }
                if (substr($period->period_month, 0, 7) !== $month) {
                    throw ValidationException::withMessages(['expense_date' =>
                        'Expense cannot move into a different accounting month.']);
                }
                $this->reverseActive('development_expense', $expense, $actorId, 1);
                $id = $expense;
                $revision = DB::table('account_ledger_entries')
                    ->where('source_type', 'development_expense')->where('source_id', $id)
                    ->where('entry_kind', 'development_fund_expense')->count() + 1;
                $before = ['amount' => $record->amount, 'purpose' => $record->purpose];
                DB::table('development_expenses')->where('id', $expense)->update([
                    'expense_date' => $data['expense_date'], 'amount' => $amount,
                    'purpose' => $purpose, 'updated_by' => $actorId, 'updated_at' => now(),
                ]);
            }

            $this->ledger($period->id, $data['expense_date'], 'development_fund', null,
                'development_fund_expense', MessHelper::negateMoney($amount),
                'development_expense', $id, "development:expense:{$id}:{$revision}", $actorId);

            $this->audit($request, $actorId, $period->id,
                $expense ? 'development.expense.updated' : 'development.expense.created',
                'development_expenses', $id, $before, [
                    'amount' => $amount, 'purpose' => $purpose, 'date' => $data['expense_date'],
                ]);
        }, 3);

        return redirect()->route('fund.index', ['month' => $month])
            ->with('status', 'Development Fund expense saved and ledger updated.');
    }

    public function cancelExpense(Request $request, int $expense): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);
        $reason = trim($data['reason']);
        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => 'Cancellation reason is required.']);
        }
        $actorId = (int) $request->attributes->get('mess_user')->id;

        $month = DB::transaction(function () use ($request, $expense, $actorId, $reason): string {
            $this->lockAdmin($actorId);
            $raw = DB::table('development_expenses')->where('id', $expense)->first();
            abort_unless($raw, 404);
            $period = $this->openExistingPeriod((int) $raw->period_id);
            $record = DB::table('development_expenses')->where('id', $expense)
                ->lockForUpdate()->first();
            abort_unless($record->status === 'active', 409);

            $this->reverseActive('development_expense', $expense, $actorId, 1);
            DB::table('development_expenses')->where('id', $expense)->update([
                'status' => 'cancelled', 'cancelled_by' => $actorId,
                'cancelled_at' => now(), 'cancel_reason' => $reason, 'updated_at' => now(),
            ]);
            $this->audit($request, $actorId, $period->id, 'development.expense.cancelled',
                'development_expenses', $expense,
                ['amount' => $record->amount, 'status' => 'active'],
                ['status' => 'cancelled', 'reason' => $reason]);

            return substr($record->expense_date, 0, 7);
        }, 3);

        return redirect()->route('fund.index', ['month' => $month])
            ->with('status', 'Expense cancelled; its Development Fund debit was reversed.');
    }

    /** Trusted internal reader for closing and exit settlement; never a public HTTP route. */
    public function balanceForMonth(int $member, string $month): array
    {
        if (! preg_match('/\A20\d{2}-(?:0[1-9]|1[0-2])\z/D', $month) || $month < '2027-01') {
            throw new \InvalidArgumentException('Invalid accounting month.');
        }

        return $this->balance($member, $month);
    }

    private function balance(int $member, string $month): array
    {
        $jan = DB::table('monthly_periods')->where('period_month', '2027-01-01')->first();
        $opening = $jan ? DB::table('opening_member_balances')
            ->where('period_id', $jan->id)->where('member_id', $member)
            ->value('house_due') : null;
        $start = $month.'-01';

        $before = (string) DB::table('account_ledger_entries')
            ->where('account_type', 'house')->where('member_id', $member)
            ->where('entry_date', '<', $start)->sum('amount');

        $next = CarbonImmutable::parse($start)->addMonth()->toDateString();
        // Ledger net includes reversals. Separate gross charges and cash receipt
        // totals come from the current posted bill/receipt source records.
        $net = (string) DB::table('account_ledger_entries')
            ->where('account_type', 'house')->where('member_id', $member)
            ->where('entry_date', '>=', $start)->where('entry_date', '<', $next)
            ->sum('amount');
        $charges = (string) DB::table('house_bill_items as i')
            ->join('house_bills as b', 'b.id', '=', 'i.house_bill_id')
            ->join('monthly_periods as p', 'p.id', '=', 'b.period_id')
            ->where('b.status', 'posted')->where('b.member_id', $member)
            ->where('p.period_month', $start)->where('i.is_opening_component', 0)
            ->sum('i.amount');
        $payments = (string) DB::table('house_payments')
            ->where('member_id', $member)->where('status', 'posted')
            ->where('payment_date', '>=', $start)->where('payment_date', '<', $next)
            ->sum('amount');

        $openingCents = MessHelper::signedMoneyToCents((string) ($opening ?? '0.00'))
            + MessHelper::signedMoneyToCents($before);
        $closingCents = $openingCents
            + MessHelper::signedMoneyToCents($net);

        return [
            'opening' => MessHelper::centsToMoney($openingCents),
            'closing' => MessHelper::centsToMoney($closingCents),
            'charges' => $charges,
            'payments' => $payments,
        ];
    }

    private function openPeriod(string $month): object
    {
        DB::table('monthly_periods')->insertOrIgnore([
            'period_month' => $month, 'status' => 'open',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        return $this->openExistingMonth($month);
    }

    private function openExistingMonth(string $month): object
    {
        $period = DB::table('monthly_periods')->where('period_month', $month)
            ->lockForUpdate()->first();
        abort_unless($period && $period->status === 'open', 403, 'Accounting month is closed.');
        if (DB::table('monthly_periods')
            ->where('period_month', '>', $month)->where('status', 'closed')->exists()) {
            throw ValidationException::withMessages(['month' =>
                'A later month is already closed. Reopen affected later months before changing historical House/Fund data.']);
        }
        return $period;
    }

    private function openExistingPeriod(int $id, bool $lock = true): object
    {
        $query = DB::table('monthly_periods')->where('id', $id);
        $period = $lock ? $query->lockForUpdate()->first() : $query->first();
        abort_unless($period && $period->status === 'open', 403, 'Accounting month is closed.');
        if ($lock && DB::table('monthly_periods')
            ->where('period_month', '>', $period->period_month)->where('status', 'closed')->exists()) {
            throw ValidationException::withMessages(['month' =>
                'Later closed periods prevent this financial correction. Reopen them first.']);
        }
        return $period;
    }

    private function lockAdmin(int $actorId): void
    {
        $admin = DB::table('users')->where('id', $actorId)
            ->lockForUpdate()->first(['role', 'status']);
        abort_unless($admin && $admin->role === 'admin' && $admin->status === 'active', 403);
    }

    private function findMember(int $id, bool $lock = false): object
    {
        $query = DB::table('users')->where('id', $id)->select('id', 'name', 'role', 'status');
        $record = $lock ? $query->lockForUpdate()->first() : $query->first();
        abort_unless($record, 404);
        return $record;
    }

    private function validatedCharges(Request $request): array
    {
        $data = $request->validate([
            'charges' => ['required', 'array:'.implode(',', self::CHARGES)],
            'charges.*' => ['required', 'regex:/\A(?:0|[1-9]\d{0,13})(?:\.\d{1,2})?\z/D'],
        ]);
        $amounts = [];
        foreach (self::CHARGES as $type) {
            if (! isset($data['charges'][$type])) {
                throw ValidationException::withMessages(['charges' => 'All seven charge categories are required.']);
            }
            $amounts[$type] = MessHelper::centsToMoney(MessHelper::moneyToCents($data['charges'][$type]));
        }
        return $amounts;
    }

    private function positiveMoney(string $amount): string
    {
        $cents = MessHelper::moneyToCents($amount);
        if ($cents < 1) {
            throw ValidationException::withMessages(['amount' => 'Amount must be above zero.']);
        }
        return MessHelper::centsToMoney($cents);
    }

    private function defaultDate(string $month): string
    {
        $today = now('Asia/Dhaka')->toDateString();
        return substr($today, 0, 7) === $month ? $today : $month.'-01';
    }

    private function month(Request $request): string
    {
        $value = $request->query('month', now('Asia/Dhaka')->format('Y-m'));
        if (! is_string($value)) {
            throw ValidationException::withMessages(['month' => 'Invalid month.']);
        }
        return $this->validMonth($value);
    }

    private function validMonth(string $value): string
    {
        if (! preg_match('/\A20\d{2}-(?:0[1-9]|1[0-2])\z/D', $value)) {
            throw ValidationException::withMessages(['month' => 'Use YYYY-MM accounting month.']);
        }
        return $value < self::FIRST_MONTH ? self::FIRST_MONTH : $value;
    }

    private function openingClaim(
        int $periodId, int $member, string $month, string $type, string $amount, int $actor
    ): void {
        DB::table('house_bill_items')->insert([
            'house_bill_id' => null, 'period_id' => $periodId, 'member_id' => $member,
            'charge_month' => $month, 'charge_type' => $type, 'amount' => $amount,
            'is_opening_component' => 1,
            'remarks' => 'Historical outstanding claim; no new House charge posting.',
            'created_by' => $actor, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function ledger(
        int $period, string $date, string $account, ?int $member,
        string $kind, string $amount, string $type, int $sourceId, string $key, int $actor
    ): void {
        DB::table('account_ledger_entries')->insert([
            'period_id' => $period, 'entry_date' => $date, 'account_type' => $account,
            'member_id' => $member, 'entry_kind' => $kind, 'amount' => $amount,
            'source_type' => $type, 'source_id' => $sourceId,
            'posting_key' => $key, 'created_by' => $actor, 'created_at' => now(),
        ]);
    }


    /**
     * Allocate previously unassigned House cash to posted claims in fee-first FIFO.
     * Cash itself was already posted in its original receipt month. Allocation to a
     * later Development Fee creates the Fund receipt in the CURRENT bill month.
     */
    private function applyPriorAdvances(object $period, int $member, string $monthDate, int $actor): string
    {
        $payments = DB::table('house_payments')
            ->where('member_id', $member)->where('status', 'posted')
            ->where('payment_date', '<', $monthDate)
            ->orderBy('payment_date')->orderBy('id')->get(['id', 'amount']);

        if ($payments->isEmpty()) {
            return '0.00';
        }

        $items = DB::table('house_bill_items as i')
            ->leftJoin('house_bills as b', 'b.id', '=', 'i.house_bill_id')
            ->where('i.member_id', $member)
            ->where('i.charge_month', '<=', $monthDate)
            ->where(function ($q): void {
                $q->where('i.is_opening_component', 1)->orWhere('b.status', 'posted');
            })
            ->orderByRaw("CASE WHEN i.charge_type = 'development_fee' THEN 0 ELSE 1 END")
            ->orderBy('i.charge_month')->orderBy('i.id')
            ->get(['i.id', 'i.amount', 'i.charge_type']);

        if ($items->isEmpty()) {
            return '0.00';
        }

        $allocations = DB::table('house_payment_allocations')
            ->whereNull('reversed_at')
            ->where(function ($query) use ($payments, $items): void {
                $query->whereIn('house_payment_id', $payments->pluck('id'))
                    ->orWhereIn('house_bill_item_id', $items->pluck('id'));
            })
            ->get(['house_payment_id', 'house_bill_item_id', 'amount']);

        $usedByPayment = [];
        $usedByItem = [];
        foreach ($allocations as $allocation) {
            $cents = MessHelper::moneyToCents((string) $allocation->amount);
            $usedByPayment[$allocation->house_payment_id] =
                ($usedByPayment[$allocation->house_payment_id] ?? 0) + $cents;
            $usedByItem[$allocation->house_bill_item_id] =
                ($usedByItem[$allocation->house_bill_item_id] ?? 0) + $cents;
        }

        $feeTotal = 0;
        foreach ($payments as $payment) {
            $remaining = MessHelper::moneyToCents((string) $payment->amount)
                - ($usedByPayment[$payment->id] ?? 0);
            if ($remaining <= 0) continue;

            foreach ($items as $item) {
                if ($remaining <= 0) break;
                $due = MessHelper::moneyToCents((string) $item->amount)
                    - ($usedByItem[$item->id] ?? 0);
                if ($due <= 0) continue;

                $take = min($remaining, $due);
                DB::table('house_payment_allocations')->insert([
                    'house_payment_id' => $payment->id,
                    'house_bill_item_id' => $item->id,
                    'amount' => MessHelper::centsToMoney($take),
                    'allocation_key' => "house:payment:{$payment->id}:item:{$item->id}",
                    'allocated_by' => $actor, 'allocated_at' => now(),
                ]);
                $usedByPayment[$payment->id] = ($usedByPayment[$payment->id] ?? 0) + $take;
                $usedByItem[$item->id] = ($usedByItem[$item->id] ?? 0) + $take;
                $remaining -= $take;

                if ($item->charge_type === 'development_fee') {
                    $feeTotal += $take;
                    $this->ledger((int) $period->id, $monthDate, 'development_fund',
                        null, 'development_fee_collection', MessHelper::centsToMoney($take),
                        'house_payment', (int) $payment->id,
                        "house:advance:payment:{$payment->id}:item:{$item->id}:development", $actor);
                }
            }
        }

        return MessHelper::centsToMoney($feeTotal);
    }

    private function reverseActive(string $type, int $sourceId, int $actorId, ?int $expected): void
    {
        $entries = DB::table('account_ledger_entries as l')
            ->where('l.source_type', $type)->where('l.source_id', $sourceId)
            ->whereNull('l.reversal_of_id')
            ->whereNotExists(function ($sub): void {
                $sub->selectRaw('1')->from('account_ledger_entries as r')
                    ->whereColumn('r.reversal_of_id', 'l.id');
            })->orderBy('l.id')->lockForUpdate()->get();

        if ($expected !== null && $entries->count() !== $expected) {
            throw ValidationException::withMessages(['amount' =>
                'Inconsistent financial postings. Correction blocked; no partial changes saved.']);
        }
        if ($type === 'house_payment') {
            $house = $entries->where('account_type', 'house')->where('entry_kind', 'house_payment');
            $development = $entries->where('account_type', 'development_fund')
                ->where('entry_kind', 'development_fee_collection');
            if ($house->count() !== 1 || $entries->count() !== 1 + $development->count()) {
                throw ValidationException::withMessages(['reason' => 'House receipt ledger mismatch.']);
            }
        }
        foreach ($entries as $entry) {
            $this->ledger((int) $entry->period_id, $entry->entry_date,
                $entry->account_type, $entry->member_id ? (int) $entry->member_id : null,
                'reversal', MessHelper::negateMoney((string) $entry->amount), $type,
                $sourceId, 'reverse:'.$entry->posting_key, $actorId);
            $lastId = DB::getPdo()->lastInsertId();
            DB::table('account_ledger_entries')->where('id', $lastId)
                ->update(['reversal_of_id' => $entry->id,
                    'remarks' => 'Reversal of posting '.$entry->id]);
        }
    }

    private function audit(
        Request $request, int $actor, ?int $period, string $action,
        string $type, int $id, ?array $before, array $after
    ): void {
        DB::table('audit_logs')->insert([
            'actor_id' => $actor, 'period_id' => $period,
            'action' => $action, 'entity_type' => $type, 'entity_id' => $id,
            'old_data' => $before === null ? null : json_encode($before, JSON_THROW_ON_ERROR),
            'new_data' => json_encode($after, JSON_THROW_ON_ERROR),
            'ip_address' => $request->ip(), 'created_at' => now(),
        ]);
    }
}
