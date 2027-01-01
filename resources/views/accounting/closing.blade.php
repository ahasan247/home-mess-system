@extends('layouts.app')
@section('title', 'Month Closing')
@section('content')
<main class="dashboard-shell">@include('partials.topbar')
<section class="admin-container">
    <div class="admin-heading">
        <div><h1>Month Closing & Reopening</h1>
            <p class="muted">Validate the entire month before committing an immutable financial snapshot.</p></div>
        <span class="badge-soft {{ $period && $period->status === 'closed' ? 'inactive' : 'active' }}">{{ $period ? ucfirst($period->status) : 'Not Started' }}</span>
    </div>
    @if(session('status'))<div class="notice success" role="status">{{ session('status') }}</div>@endif
    @if($errors->any())<div class="notice error" role="alert">
        @foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach
    </div>@endif

    <section class="admin-panel">
        <form method="GET" action="{{ route('closing.index') }}" class="bazar-filter">
            <div><label for="period-month">Accounting Month</label>
                <input type="month" id="period-month" name="month" min="2027-01" value="{{ $month }}" required></div>
            <button class="btn btn-outline" type="submit">Review Month</button>
            <a href="{{ route('accounting.index',['month'=>$month]) }}" class="btn btn-outline">Monthly Accounting</a>
        </form>
        @if($period && $period->reopen_count > 0)
            <p class="form-hint">Previously reopened {{ $period->reopen_count }} time(s). Latest reason: {{ $period->reopen_reason }}</p>
        @endif
    </section>

    <section class="account-stats">
        <div class="account-stat"><span>Bazar Expense</span><strong>{{ \App\Helpers\MessHelper::formatMoney($plan['expense']) }}</strong></div>
        <div class="account-stat"><span>Weighted Units</span><strong>{{ $plan['total_units'] }}</strong></div>
        <div class="account-stat"><span>Allocated Meal Cost</span><strong>{{ \App\Helpers\MessHelper::formatMoney($plan['allocated']) }}</strong></div>
        <div class="account-stat"><span>Rounding Difference</span><strong>{{ \App\Helpers\MessHelper::formatMoney($plan['difference']) }}</strong></div>
    </section>

    <section class="admin-panel">
        <div class="account-section-head">
            <div><h2>Pre-close Validation</h2>
                <p class="muted text-small">Full calendar days, explicit own/guest attendance, reconciled ledger and verified openings.</p>
            </div>
            <span class="badge-soft {{ count($issues) ? 'inactive' : 'active' }}">{{ count($issues) ? count($issues).' Blocking issue(s)' : 'Ready for Close' }}</span>
        </div>
        @if($issues)
            <div class="notice error" role="alert">
                <strong>The month cannot be closed yet.</strong>
                <ul class="account-error-list">
                    @foreach($issues as $issue)<li>{{ $issue }}</li>@endforeach
                </ul>
            </div>
        @else
            <div class="notice success">All blocking checks passed. Close is available to Admin.</div>
        @endif
        @if($warnings)
            <div class="notice"><strong>Allowed warnings</strong>
                <ul class="account-error-list">
                    @foreach($warnings as $warning)<li>{{ $warning }}</li>@endforeach
                </ul>
            </div>
        @endif

        @if($period && $period->status === 'open')
            <form method="POST" action="{{ route('closing.close') }}">
                @csrf
                <input type="hidden" name="month" value="{{ $month }}">
                <label class="closing-confirm">
                    <input type="checkbox" name="acknowledge" value="1" required>
                    I have reviewed all member, meal, Bazar, House and Fund balances and approve closing this month.
                </label>
                <button class="btn btn-primary" type="submit" @disabled(count($issues) > 0)>
                    Close {{ \Carbon\CarbonImmutable::parse($month.'-01')->format('F Y') }}
                </button>
            </form>
        @elseif($period && $period->status === 'closed')
            <div class="notice">This month is closed. All normal financial writes are blocked until Admin reopens it.</div>
            <form method="POST" action="{{ route('closing.reopen') }}">
                @csrf
                <input type="hidden" name="month" value="{{ $month }}">
                <div class="form-group">
                    <label for="reopen-reason">Mandatory Reopen Reason *</label>
                    <textarea name="reason" id="reopen-reason" maxlength="500" rows="2" required
                        placeholder="Explain the financial correction required.">{{ old('reason') }}</textarea>
                </div>
                <button type="submit" class="btn btn-outline">Reopen This Month</button>
                <p class="form-hint">Later closed months must be reopened first; open downstream snapshots are recalculated or marked unfinished.</p>
            </form>
        @endif
    </section>

    @if($month === '2027-01' && (!$period || $period->status === 'open'))
        <section class="admin-panel" id="fund-openings">
            <h2>Common Bazar Fund — 1 January 2027 Opening</h2>
            <p class="muted text-small">{{ $cutoverEnabled ? 'Enter actual fund cash through December 30; December 31 fund movements are applied automatically.' : 'One signed verified cash ledger opening; not a Member Credit and not a new deposit.' }}</p>
            <form method="POST" action="{{ route('closing.bazar-opening') }}">
                @csrf
                <div class="form-grid">
                    <div class="form-group">
                        <label for="opening_amount">Signed Common Fund Opening (BDT)</label>
                        <input id="opening_amount" name="opening_amount" type="text" inputmode="decimal" required
                            pattern="-?(0|[1-9][0-9]{0,13})(\.[0-9]{1,2})?"
                            value="{{ old('opening_amount',$bazarOpening->opening_amount ?? '0.00') }}">
                    </div>
                    <div class="form-group">
                        <label for="evidence_note">Verified December Statement *</label>
                        <input id="evidence_note" name="evidence_note" type="text" maxlength="500" required
                            value="{{ old('evidence_note',$bazarOpening->evidence_note ?? '') }}">
                    </div>
                </div>
                <button type="submit" class="btn btn-primary">Verify Fund Opening</button>
            </form>
            <div class="action-row" style="margin-top:12px">
                <a href="{{ route('accounting.index',['month'=>'2027-01']) }}">Meal Opening Balances</a>
                <a href="{{ route('house.index',['month'=>'2027-01']) }}">House Opening Balances</a>
                <a href="{{ route('fund.index',['month'=>'2027-01']) }}">Development Fund Opening</a>
            </div>
        </section>
    @endif
</section></main>
@endsection
