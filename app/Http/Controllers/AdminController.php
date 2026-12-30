<?php

namespace App\Http\Controllers;

use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AdminController extends Controller
{
    public function members(Request $request): View
    {
        $search = trim((string) $request->query('search', ''));

        $query = DB::table('users')
            ->where('role', 'member')
            ->select('id', 'name', 'username', 'status', 'settlement_status', 'joined_on', 'left_on', 'created_at');

        if ($search !== '') {
            $query->where(function ($q) use ($search): void {
                $q->where('name', 'like', '%'.$search.'%')
                  ->orWhere('username', 'like', '%'.$search.'%');
            });
        }

        return view('admin.members.index', [
            'members' => $query->orderBy('name')->orderBy('id')->paginate(12)->withQueryString(),
            'search' => $search,
        ]);
    }

    public function createMember(): View
    {
        return view('admin.members.form', ['member' => null]);
    }

    public function storeMember(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'username' => ['required', 'regex:/\A[a-zA-Z0-9._-]{3,80}\z/D', Rule::unique('users', 'username')],
            'password' => ['required', 'string', 'confirmed'],
            'joined_on' => ['nullable', 'date_format:Y-m-d'],
        ]);

        $name = trim($data['name']);
        $username = trim($data['username']);
        if ($name === '') {
            throw ValidationException::withMessages(['name' => 'Member name is required.']);
        }
        $this->validatePasswordBytes($data['password']);

        $actorId = (int) $request->attributes->get('mess_user')->id;

        try {
            DB::transaction(function () use ($request, $data, $name, $username, $actorId): void {
                $this->lockAdmin($actorId);
                $record = [
                    'name' => $name,
                    'username' => $username,
                    'password_hash' => Hash::make($data['password']),
                    'role' => 'member',
                    'status' => 'active',
                    'settlement_status' => 'not_required',
                    'joined_on' => $data['joined_on'] ?? now()->toDateString(),
                    'created_at' => now(),
                    'updated_at' => now(),
                ];

                $id = DB::table('users')->insertGetId($record);

                $this->audit($request, $actorId, 'member.created', 'users', $id, null, [
                    'name' => $name,
                    'username' => $username,
                    'role' => 'member',
                    'status' => 'active',
                    'joined_on' => $record['joined_on'],
                ]);
            }, 3);
        } catch (QueryException $e) {
            $this->handleDuplicate($e, 'username');
        }

        return redirect()->route('admin.members.index')->with('status', 'Member added successfully.');
    }

    public function editMember(int $member): View
    {
        $record = DB::table('users')->where('id', $member)->where('role', 'member')->first();
        abort_unless($record, 404);

        return view('admin.members.form', ['member' => $record]);
    }

    public function updateMember(Request $request, int $member): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'username' => [
                'required',
                'regex:/\A[a-zA-Z0-9._-]{3,80}\z/D',
                Rule::unique('users', 'username')->ignore($member),
            ],
            'password' => ['nullable', 'string', 'confirmed'],
            'joined_on' => ['nullable', 'date_format:Y-m-d'],
            'left_on' => ['nullable', 'date_format:Y-m-d'],
            'status' => ['required', Rule::in(['active', 'inactive'])],
            'status_reason' => ['nullable', 'string', 'max:500'],
        ]);

        $name = trim($data['name']);
        $username = trim($data['username']);
        if ($name === '') {
            throw ValidationException::withMessages(['name' => 'Member name is required.']);
        }
        if (isset($data['password'])) {
            $this->validatePasswordBytes($data['password']);
        }

        $actorId = (int) $request->attributes->get('mess_user')->id;
        try {
            DB::transaction(function () use ($request, $member, $data, $name, $username, $actorId): void {
                $this->lockAdmin($actorId);
                $old = DB::table('users')
                    ->where('id', $member)
                    ->where('role', 'member')
                    ->lockForUpdate()
                    ->first();
                abort_unless($old, 404);

                $statusChanged = $old->status !== $data['status'];
                $reason = trim((string) ($data['status_reason'] ?? ''));
                if ($statusChanged && $reason === '') {
                    throw ValidationException::withMessages([
                        'status_reason' => 'A reason is required when changing membership status.',
                    ]);
                }

                $update = [
                    'name' => $name,
                    'username' => $username,
                    'joined_on' => $data['joined_on'] ?? null,
                    'updated_at' => now(),
                ];

                if (isset($data['password'])) {
                    $update['password_hash'] = Hash::make($data['password']);
                }

                if ($statusChanged) {
                    if ($data['status'] === 'inactive') {
                        $update['status'] = 'inactive';
                        $update['settlement_status'] = 'pending';
                        $update['left_on'] = $data['left_on'] ?? now()->toDateString();
                    } else {
                        if ($old->settlement_status === 'settled') {
                            throw ValidationException::withMessages([
                                'status' => 'A fully settled membership cannot be automatically reactivated.',
                            ]);
                        }

                        if (DB::table('member_exit_settlements')
                            ->where('member_id', $member)
                            ->where('status', 'confirmed')
                            ->exists()) {
                            throw ValidationException::withMessages([
                                'status' => 'A member with a confirmed settlement cannot be automatically reactivated.',
                            ]);
                        }

                        $update['status'] = 'active';
                        $update['settlement_status'] = 'not_required';
                        $update['left_on'] = null;
                    }
                } elseif ($old->status === 'inactive' && ! empty($data['left_on'])) {
                    $update['left_on'] = $data['left_on'];
                }

                DB::table('users')->where('id', $member)->where('role', 'member')->update($update);

                // An inactive or departing member cannot retain the manager slot.
                if (($update['status'] ?? $old->status) === 'inactive') {
                    $released = DB::table('mess_manager')->where('id', 1)
                        ->where('manager_user_id', $member)->update([
                            'manager_user_id' => null,
                            'assigned_by' => $actorId,
                            'updated_at' => now(),
                        ]);
                    if ($released) {
                        $this->audit($request, $actorId, 'manager.released', 'mess_manager', 1,
                            ['manager_user_id' => $member], ['manager_user_id' => null], 'Member became inactive.');
                    }
                }

                $this->audit($request, $actorId, 'member.updated', 'users', $member, [
                    'name' => $old->name,
                    'username' => $old->username,
                    'status' => $old->status,
                    'settlement_status' => $old->settlement_status,
                    'joined_on' => $old->joined_on,
                    'left_on' => $old->left_on,
                ], [
                    'name' => $name,
                    'username' => $username,
                    'status' => $update['status'] ?? $old->status,
                    'settlement_status' => $update['settlement_status'] ?? $old->settlement_status,
                    'joined_on' => $update['joined_on'],
                    'left_on' => array_key_exists('left_on', $update) ? $update['left_on'] : $old->left_on,
                    'password_changed' => isset($data['password']),
                ], $reason ?: null);
            }, 3);
        } catch (QueryException $e) {
            $this->handleDuplicate($e, 'username');
        }

        return redirect()->route('admin.members.index')->with('status', 'Member updated successfully.');
    }

    public function menus(): View
    {
        return view('admin.menus.index', [
            'menus' => DB::table('menu_items')
                ->select('id', 'code', 'name', 'weight', 'is_active')
                ->orderByDesc('is_active')
                ->orderBy('name')
                ->get(),
        ]);
    }

    public function storeMenu(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'code' => ['required', 'regex:/\A[a-z][a-z0-9_]{1,39}\z/D', Rule::unique('menu_items', 'code')],
            'name' => ['required', 'string', 'max:100', Rule::unique('menu_items', 'name')],
            'weight' => ['required', 'regex:/\A\d{1,6}(?:\.\d{1,4})?\z/D'],
            'is_active' => ['required', Rule::in(['0', '1'])],
        ]);

        $name = trim($data['name']);
        if ($name === '') {
            throw ValidationException::withMessages(['name' => 'Menu name is required.']);
        }
        $this->validateWeight($data['weight']);
        $actorId = (int) $request->attributes->get('mess_user')->id;

        try {
            DB::transaction(function () use ($request, $data, $name, $actorId): void {
                $this->lockAdmin($actorId);
                $id = DB::table('menu_items')->insertGetId([
                    'code' => $data['code'],
                    'name' => $name,
                    'weight' => $data['weight'],
                    'is_active' => (int) $data['is_active'],
                    'created_by' => $actorId,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                $this->audit($request, $actorId, 'menu.created', 'menu_items', $id, null, [
                    'code' => $data['code'],
                    'name' => $name,
                    'weight' => $data['weight'],
                    'is_active' => (int) $data['is_active'],
                ]);
            }, 3);
        } catch (QueryException $e) {
            $this->handleDuplicate($e, 'code', 'Menu code or name is already in use.');
        }

        return redirect()->route('admin.menus.index')->with('status', 'Menu added successfully.');
    }

    public function editMenu(int $menu): View
    {
        $item = DB::table('menu_items')->where('id', $menu)->first();
        abort_unless($item, 404);

        return view('admin.menus.form', ['menu' => $item]);
    }

    public function updateMenu(Request $request, int $menu): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('menu_items', 'name')->ignore($menu)],
            'weight' => ['required', 'regex:/\A\d{1,6}(?:\.\d{1,4})?\z/D'],
            'is_active' => ['required', Rule::in(['0', '1'])],
        ]);

        $name = trim($data['name']);
        if ($name === '') {
            throw ValidationException::withMessages(['name' => 'Menu name is required.']);
        }
        $this->validateWeight($data['weight']);
        $actorId = (int) $request->attributes->get('mess_user')->id;

        try {
            DB::transaction(function () use ($request, $menu, $data, $name, $actorId): void {
                $this->lockAdmin($actorId);
                $old = DB::table('menu_items')->where('id', $menu)->lockForUpdate()->first();
                abort_unless($old, 404);

                DB::table('menu_items')->where('id', $menu)->update([
                    'name' => $name,
                    'weight' => $data['weight'],
                    'is_active' => (int) $data['is_active'],
                    'updated_at' => now(),
                ]);

                // Historical meal_sessions.applied_weight is intentionally unchanged.
                $this->audit($request, $actorId, 'menu.updated', 'menu_items', $menu, [
                    'code' => $old->code,
                    'name' => $old->name,
                    'weight' => $old->weight,
                    'is_active' => (int) $old->is_active,
                ], [
                    'code' => $old->code,
                    'name' => $name,
                    'weight' => $data['weight'],
                    'is_active' => (int) $data['is_active'],
                ]);
            }, 3);
        } catch (QueryException $e) {
            $this->handleDuplicate($e, 'name', 'Menu name already exists.');
        }

        return redirect()->route('admin.menus.index')->with('status', 'Menu updated successfully.');
    }


    public function settlements(Request $request): View
    {
        $members = DB::table('users')
            ->where('role', 'member')
            ->where('status', 'inactive')
            ->select('id', 'name', 'username', 'status', 'settlement_status', 'left_on')
            ->orderBy('name')->get();

        $settlements = DB::table('member_exit_settlements')
            ->whereIn('member_id', $members->pluck('id'))
            ->orderByDesc('id')->get()->groupBy('member_id');

        return view('settlements.index', [
            'members' => $members,
            'settlements' => $settlements,
        ]);
    }

    public function settlementForm(Request $request, int $member): View
    {
        $user = DB::table('users')->where('id', $member)
            ->where('role', 'member')->first();
        abort_unless($user, 404);

        $pending = DB::table('member_exit_settlements')
            ->where('member_id', $member)->where('status', 'pending')
            ->orderByDesc('id')->first();

        $confirmed = DB::table('member_exit_settlements')
            ->where('member_id', $member)->where('status', 'confirmed')
            ->orderByDesc('id')->first();

        $snapshot = null;
        $notice = null;

        if (! $confirmed && $user->status === 'inactive' && $user->left_on) {
            $date = now('Asia/Dhaka')->toDateString();
            $exitMonth = substr($user->left_on, 0, 7);

            if (substr($date, 0, 7) <= $exitMonth) {
                $notice = 'The leaving month must finish and be closed before final settlement.';
            } else {
                $closed = DB::table('monthly_periods')
                    ->where('period_month', $exitMonth.'-01')->value('status');
                if ($closed !== 'closed') {
                    $notice = 'Close the leaving month before preparing a final settlement.';
                } else {
                    try {
                        $snapshot = $this->departureSnapshot($user, $date);
                    } catch (ValidationException $e) {
                        $notice = implode(' ', array_merge(...array_values($e->errors())));
                    }
                }
            }
        }

        if (! $confirmed && $user->status !== 'inactive') {
            $notice = 'Deactivate the member and record the leaving date first.';
        } elseif (! $confirmed && ! $user->left_on) {
            $notice = 'Set the member leaving date before settlement.';
        }

        return view('settlements.form', compact(
            'user', 'pending', 'confirmed', 'snapshot', 'notice'
        ));
    }

    public function prepareSettlement(Request $request, int $member): RedirectResponse
    {
        $data = $request->validate([
            'settlement_date' => ['required', 'date_format:Y-m-d',
                'after_or_equal:2027-01-01', 'before_or_equal:today'],
            'remarks' => ['nullable', 'string', 'max:500'],
        ]);
        $actorId = (int) $request->attributes->get('mess_user')->id;

        DB::transaction(function () use ($request, $member, $data, $actorId): void {
            $this->lockAdmin($actorId);

            $user = DB::table('users')->where('id', $member)
                ->where('role', 'member')->lockForUpdate()->first();
            abort_unless($user && $user->status === 'inactive'
                && $user->settlement_status === 'pending', 403,
                'Only inactive members awaiting settlement can be prepared.');

            $period = $this->openSettlementPeriod($data['settlement_date']);
            $snapshot = $this->departureSnapshot($user, $data['settlement_date']);

            if (DB::table('member_exit_settlements')->where('member_id', $member)
                ->where('status', 'confirmed')->exists()) {
                throw ValidationException::withMessages([
                    'settlement_date' => 'This member already has a confirmed final settlement.',
                ]);
            }

            $pending = DB::table('member_exit_settlements')
                ->where('member_id', $member)->where('status', 'pending')
                ->lockForUpdate()->first();

            $attributes = [
                'settlement_date' => $data['settlement_date'],
                'meal_balance_before' => $snapshot['meal_balance_before'],
                'house_due_before' => $snapshot['house_due_before'],
                'offset_signed' => $snapshot['offset_signed'],
                'cash_direction' => $snapshot['cash_direction'],
                'cash_amount' => $snapshot['cash_amount'],
                'remarks' => $data['remarks'] ?? null,
                'updated_at' => now(),
            ];

            if ($pending) {
                DB::table('member_exit_settlements')->where('id', $pending->id)
                    ->update($attributes);
                $id = (int) $pending->id;
            } else {
                $id = DB::table('member_exit_settlements')->insertGetId($attributes + [
                    'member_id' => $member, 'status' => 'pending',
                    'created_by' => $actorId, 'created_at' => now(),
                ]);
            }

            $this->settlementAudit($request, $actorId, $period->id, 'settlement.prepared',
                $id, $pending ? [
                    'meal' => $pending->meal_balance_before,
                    'house' => $pending->house_due_before,
                    'amount' => $pending->cash_amount,
                ] : null, $snapshot);
        }, 3);

        return redirect()->route('admin.settlements.member', $member)
            ->with('status', 'Settlement calculation prepared. Confirm only after actual cash is exchanged.');
    }

    public function confirmSettlement(Request $request, int $settlement): RedirectResponse
    {
        $data = $request->validate([
            'cash_amount' => ['required', 'regex:/\A(?:0|[1-9]\d{0,13})(?:\.\d{1,2})?\z/D'],
            'actual_cash_confirmed' => ['accepted'],
        ]);
        $actorId = (int) $request->attributes->get('mess_user')->id;

        $memberId = DB::transaction(function () use ($request, $settlement, $data, $actorId): int {
            $this->lockAdmin($actorId);

            $settlementRow = DB::table('member_exit_settlements')
                ->where('id', $settlement)->first();
            abort_unless($settlementRow, 404);
            $member = DB::table('users')
                ->where('id', $settlementRow->member_id)
                ->lockForUpdate()->first();
            abort_unless($member && $member->role === 'member'
                && $member->status === 'inactive'
                && $member->settlement_status === 'pending', 403);

            $period = $this->openSettlementPeriod($settlementRow->settlement_date);
            $pending = DB::table('member_exit_settlements')
                ->where('id', $settlement)->lockForUpdate()->first();
            abort_unless($pending && $pending->status === 'pending', 409,
                'This settlement was already confirmed.');

            $snapshot = $this->departureSnapshot($member, $pending->settlement_date);
            foreach ([
                'meal_balance_before', 'house_due_before',
                'offset_signed', 'cash_direction', 'cash_amount',
            ] as $field) {
                if ((string) $pending->$field !== (string) $snapshot[$field]) {
                    throw ValidationException::withMessages([
                        'cash_amount' => 'Balances have changed since preparation. Recalculate the pending settlement first.',
                    ]);
                }
            }

            $actual = \App\Helpers\MessHelper::centsToMoney(
                \App\Helpers\MessHelper::moneyToCents($data['cash_amount'])
            );
            if ($actual !== (string) $pending->cash_amount) {
                throw ValidationException::withMessages([
                    'cash_amount' => 'Actual cash must match the calculated final amount.',
                ]);
            }

            $m = \App\Helpers\MessHelper::signedMoneyToCents((string) $pending->meal_balance_before);
            $h = \App\Helpers\MessHelper::signedMoneyToCents((string) $pending->house_due_before);
            $offset = \App\Helpers\MessHelper::signedMoneyToCents((string) $pending->offset_signed);
            $mRest = $m - $offset;
            $hRest = $h - $offset;

            if ($offset !== 0) {
                $this->settlementLedger((int) $period->id, $pending, $actorId,
                    'meal', -$offset, 'settlement_offset', 'meal_offset');
                $this->settlementLedger((int) $period->id, $pending, $actorId,
                    'house', -$offset, 'settlement_offset', 'house_offset');
            }

            // Explicit cash postings zero each remaining signed account balance.
            // Net actual cash direction/amount is mRest - hRest.
            if ($mRest !== 0) {
                $this->settlementLedger((int) $period->id, $pending, $actorId,
                    'meal', -$mRest, 'settlement_cash', 'meal_cash');
            }
            if ($hRest !== 0) {
                $this->settlementLedger((int) $period->id, $pending, $actorId,
                    'house', -$hRest, 'settlement_cash', 'house_cash');
            }

            $receipt = 'HM-EXIT-'.strtoupper(\Illuminate\Support\Str::random(16));
            DB::table('member_exit_settlements')->where('id', $settlement)->update([
                'status' => 'confirmed',
                'receipt_number' => $receipt,
                'confirmed_by' => $actorId,
                'confirmed_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('users')->where('id', $member->id)->update([
                'settlement_status' => 'settled',
                'updated_at' => now(),
            ]);

            $this->settlementAudit($request, $actorId, $period->id, 'settlement.confirmed',
                $settlement, [
                    'status' => 'pending',
                    'meal_balance_before' => $pending->meal_balance_before,
                    'house_due_before' => $pending->house_due_before,
                ], [
                    'status' => 'confirmed',
                    'receipt_number' => $receipt,
                    'offset_signed' => $pending->offset_signed,
                    'cash_direction' => $pending->cash_direction,
                    'cash_amount' => $pending->cash_amount,
                    'actual_cash_confirmed' => true,
                ]);

            return (int) $member->id;
        }, 3);

        return redirect()->route('admin.settlements.member', $memberId)
            ->with('status', 'Final settlement confirmed and receipt issued. Meal/House balances are settled.');
    }

    private function departureSnapshot(object $member, string $date): array
    {
        $leftOn = (string) ($member->left_on ?? '');
        if ($leftOn === '') {
            throw ValidationException::withMessages(['settlement_date' =>
                'Set the leaving date when deactivating the member.']);
        }

        $exitMonth = substr($leftOn, 0, 7);
        $month = substr($date, 0, 7);
        if ($month <= $exitMonth) {
            throw ValidationException::withMessages(['settlement_date' =>
                'Final settlement must take place after the leaving month is closed.']);
        }

        if (DB::table('monthly_periods')->where('period_month', $exitMonth.'-01')
            ->value('status') !== 'closed') {
            throw ValidationException::withMessages(['settlement_date' =>
                'Close the leaving month before final settlement.']);
        }

        $period = DB::table('monthly_periods')->where('period_month', $month.'-01')
            ->first(['id', 'status']);
        if ($period && $period->status !== 'open') {
            throw ValidationException::withMessages(['settlement_date' =>
                'The selected settlement month is already closed.']);
        }

        // Detect later-dated movements in the selected month; no cash settlement
        // may be based on a snapshot that excludes later postings.
        $future = DB::table('account_ledger_entries')
            ->where('member_id', $member->id)
            ->whereIn('account_type', ['meal', 'house'])
            ->where('entry_date', '>', $date)
            ->where('entry_date', '<', CarbonImmutable::parse($month.'-01')->addMonth()->toDateString())
            ->exists();
        if ($future) {
            throw ValidationException::withMessages(['settlement_date' =>
                'Member ledger has later-dated entries. Select a date after those entries.']);
        }

        $projection = app(AccountingController::class)->projectionForMonth($month);
        if ($projection['missing_openings'] || $projection['unallocated_cents'] > 0) {
            throw ValidationException::withMessages(['settlement_date' =>
                'Resolve unverified openings and unallocated meal expenses before settlement.']);
        }

        $mealRow = $projection['members'][(int) $member->id] ?? null;
        if (! $mealRow) {
            throw ValidationException::withMessages(['settlement_date' =>
                'No verified meal-account position exists for this member.']);
        }

        $house = app(HouseController::class)
            ->balanceForMonth((int) $member->id, $month);

        $meal = \App\Helpers\MessHelper::signedMoneyToCents($mealRow['closing']);
        $due = \App\Helpers\MessHelper::signedMoneyToCents($house['closing']);
        $offset = 0;

        if ($meal > 0 && $due > 0) {
            $offset = min($meal, $due);
        } elseif ($meal < 0 && $due < 0) {
            $offset = -min(abs($meal), abs($due));
        }

        $mealRest = $meal - $offset;
        $houseRest = $due - $offset;
        $cashNet = $mealRest - $houseRest;

        return [
            'meal_balance_before' => \App\Helpers\MessHelper::centsToMoney($meal),
            'house_due_before' => \App\Helpers\MessHelper::centsToMoney($due),
            'offset_signed' => \App\Helpers\MessHelper::centsToMoney($offset),
            'cash_direction' => $cashNet > 0 ? 'refund_to_member'
                : ($cashNet < 0 ? 'received_from_member' : 'none'),
            'cash_amount' => \App\Helpers\MessHelper::centsToMoney(abs($cashNet)),
        ];
    }

    private function openSettlementPeriod(string $date): object
    {
        $month = substr($date, 0, 7).'-01';
        DB::table('monthly_periods')->insertOrIgnore([
            'period_month' => $month,
            'status' => 'open',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $period = DB::table('monthly_periods')
            ->where('period_month', $month)->lockForUpdate()->first();

        abort_unless($period && $period->status === 'open', 403,
            'Settlement month is closed.');

        if (DB::table('monthly_periods')->where('period_month', '>', $month)
            ->where('status', 'closed')->exists()) {
            throw ValidationException::withMessages(['settlement_date' =>
                'Later closed months prevent retroactive settlement. Reopen affected months first.']);
        }

        return $period;
    }

    private function lockAdmin(int $actorId): void
    {
        $admin = DB::table('users')->where('id', $actorId)->lockForUpdate()
            ->first(['role', 'status']);
        abort_unless($admin && $admin->role === 'admin' && $admin->status === 'active', 403);
    }

    private function settlementLedger(
        int $periodId,
        object $settlement,
        int $actorId,
        string $account,
        int $signedCents,
        string $kind,
        string $suffix
    ): void {
        DB::table('account_ledger_entries')->insert([
            'period_id' => $periodId,
            'entry_date' => $settlement->settlement_date,
            'account_type' => $account,
            'member_id' => $settlement->member_id,
            'entry_kind' => $kind,
            'amount' => \App\Helpers\MessHelper::centsToMoney($signedCents),
            'source_type' => 'member_exit_settlement',
            'source_id' => $settlement->id,
            'posting_key' => 'exit:'.$settlement->id.':'.$suffix,
            'remarks' => 'Final member exit settlement',
            'created_by' => $actorId,
            'created_at' => now(),
        ]);
    }

    private function settlementAudit(
        Request $request,
        int $actor,
        int $periodId,
        string $action,
        int $id,
        ?array $before,
        array $after
    ): void {
        DB::table('audit_logs')->insert([
            'actor_id' => $actor,
            'period_id' => $periodId,
            'action' => $action,
            'entity_type' => 'member_exit_settlements',
            'entity_id' => $id,
            'old_data' => $before === null ? null : json_encode($before, JSON_THROW_ON_ERROR),
            'new_data' => json_encode($after, JSON_THROW_ON_ERROR),
            'ip_address' => $request->ip(),
            'created_at' => now(),
        ]);
    }

    private function validateWeight(string $weight): void
    {
        if (preg_match('/[1-9]/', $weight) !== 1) {
            throw ValidationException::withMessages(['weight' => 'Menu weight must be greater than zero.']);
        }
    }

    private function validatePasswordBytes(string $password): void
    {
        // bcrypt reads at most 72 bytes; reject longer input rather than silently truncating.
        if (strlen($password) > 72) {
            throw ValidationException::withMessages(['password' => 'Password cannot exceed 72 bytes.']);
        }
    }

    private function handleDuplicate(QueryException $e, string $field, string $message = 'Username already exists.'): never
    {
        if ((int) ($e->errorInfo[1] ?? 0) === 1062) {
            throw ValidationException::withMessages([$field => $message]);
        }

        throw $e;
    }

    private function audit(
        Request $request,
        int $actorId,
        string $action,
        string $entityType,
        int $entityId,
        ?array $oldData,
        array $newData,
        ?string $reason = null
    ): void {
        DB::table('audit_logs')->insert([
            'actor_id' => $actorId,
            'action' => $action,
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'old_data' => $oldData === null ? null : json_encode($oldData, JSON_THROW_ON_ERROR),
            'new_data' => json_encode($newData, JSON_THROW_ON_ERROR),
            'reason' => $reason,
            'ip_address' => $request->ip(),
            'created_at' => now(),
        ]);
    }
}
