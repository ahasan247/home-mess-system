@extends('layouts.app')
@section('title', 'Final Member Settlement')
@section('content')
<main class="dashboard-shell">@include('partials.topbar')
<section class="admin-container">
    <div class="admin-heading">
        <div><p class="eyebrow">ADMIN — EXPLICIT EXIT OFFSET</p>
            <h1>{{ $user->name }}</h1>
            <p class="muted">Leaving: {{ $user->left_on ?? 'Not set' }} · {{ ucwords(str_replace('_',' ',$user->settlement_status)) }}</p>
        </div>
        <a class="btn btn-outline" href="{{ route('admin.settlements.index') }}">← Exit Settlements</a>
    </div>
    @if(session('status'))<div class="notice success" role="status">{{ session('status') }}</div>@endif
    @if($errors->any())<div class="notice error" role="alert">
        @foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach
    </div>@endif

    @if($confirmed)
        <section class="admin-panel">
            <h2>Settlement Confirmed</h2>
            <div class="notice success">The member is Settled. This receipt is permanent and the member can download it from their own account.</div>
            <div class="house-summary-grid">
                <div class="account-stat"><span>Meal Balance Before</span><strong>{{ \App\Helpers\MessHelper::formatMoney((string)$confirmed->meal_balance_before) }}</strong></div>
                <div class="account-stat"><span>House Due Before</span><strong>{{ \App\Helpers\MessHelper::formatMoney((string)$confirmed->house_due_before) }}</strong></div>
                <div class="account-stat"><span>Explicit Offset</span><strong>{{ \App\Helpers\MessHelper::formatMoney((string)$confirmed->offset_signed) }}</strong></div>
                <div class="account-stat"><span>Cash {{ str_replace('_',' ',$confirmed->cash_direction) }}</span><strong>{{ \App\Helpers\MessHelper::formatMoney((string)$confirmed->cash_amount) }}</strong></div>
            </div>
            <a class="btn btn-primary" href="{{ route('settlement.receipt',$confirmed->id) }}">Download Final Settlement Receipt (PDF)</a>
        </section>
    @else
        @if($notice)<div class="notice">{{ $notice }}</div>@endif
        @if($snapshot)
            <section class="house-summary-grid">
                <div class="account-stat"><span>Signed Meal Balance</span><strong>{{ \App\Helpers\MessHelper::formatMoney($snapshot['meal_balance_before']) }}</strong></div>
                <div class="account-stat"><span>Signed House Due</span><strong>{{ \App\Helpers\MessHelper::formatMoney($snapshot['house_due_before']) }}</strong></div>
                <div class="account-stat"><span>Exit Offset</span><strong>{{ \App\Helpers\MessHelper::formatMoney($snapshot['offset_signed']) }}</strong></div>
                <div class="account-stat"><span>{{ ucwords(str_replace('_',' ',$snapshot['cash_direction'])) }}</span><strong>{{ \App\Helpers\MessHelper::formatMoney($snapshot['cash_amount']) }}</strong></div>
            </section>
            <section class="admin-panel">
                <h2>Step 1 — Prepare Final Calculation</h2>
                <p class="muted text-small">Meal and House remain independent until this exceptional leaving-member offset is confirmed.</p>
                <form method="POST" action="{{ route('admin.settlements.prepare',$user->id) }}">
                    @csrf
                    <div class="form-grid">
                        <div class="form-group">
                            <label for="settlement_date">Actual Settlement Date *</label>
                            <input type="date" id="settlement_date" name="settlement_date"
                                value="{{ old('settlement_date',now('Asia/Dhaka')->toDateString()) }}"
                                max="{{ now('Asia/Dhaka')->toDateString() }}" min="2027-01-01" required>
                        </div>
                        <div class="form-group">
                            <label for="remarks">Settlement Remarks</label>
                            <input type="text" id="remarks" name="remarks" maxlength="500"
                                value="{{ old('remarks',$pending->remarks ?? '') }}" placeholder="Cash/transfer reference">
                        </div>
                    </div>
                    <button class="btn btn-outline" type="submit">{{ $pending ? 'Refresh Pending Calculation' : 'Prepare Settlement' }}</button>
                </form>
            </section>
        @endif

        @if($pending)
            <section class="admin-panel">
                <h2>Step 2 — Confirm Actual Cash</h2>
                <div class="notice">
                    <strong>Pending settlement {{ $pending->id }}</strong> — {{ $pending->settlement_date }}.
                    Expected: {{ ucwords(str_replace('_',' ',$pending->cash_direction)) }}
                    {{ \App\Helpers\MessHelper::formatMoney((string)$pending->cash_amount) }}.
                </div>
                <form method="POST" action="{{ route('admin.settlements.confirm',$pending->id) }}">
                    @csrf
                    <div class="form-group">
                        <label for="cash_amount">Actual Cash Amount Paid / Collected (BDT)</label>
                        <input id="cash_amount" type="number" step="0.01" min="0"
                            name="cash_amount" value="{{ old('cash_amount',$pending->cash_amount) }}" required>
                    </div>
                    <label class="closing-confirm">
                        <input type="checkbox" name="actual_cash_confirmed" value="1" required>
                        I confirm the real refund/collection shown above was completed
                        (or no cash was required when the amount is zero).
                    </label>
                    <button class="btn btn-primary" type="submit">Confirm & Issue Permanent Receipt</button>
                </form>
                <p class="form-hint">Confirmation writes the signed offset and cash movements once. After confirmation, the member remains inactive, read-only and permanently Settled.</p>
            </section>
        @endif
    @endif
</section></main>
@endsection
