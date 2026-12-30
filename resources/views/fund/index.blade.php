@extends('layouts.app')
@section('title', 'Development Fund')
@section('content')
<main class="dashboard-shell">@include('partials.topbar')
<section class="admin-container">
    <div class="admin-heading">
        <div><h1>Development Fund</h1>
        <p class="muted">Verified opening + collected Development Fees − actual Fund expenses.</p></div>
        @if($admin)<a class="btn btn-primary" href="{{ route('fund.expense.create',['month'=>$month]) }}">+ Fund Expense</a>@endif
    </div>
    @if(session('status'))<div class="notice success" role="status">{{ session('status') }}</div>@endif
    @if($errors->any())<div class="notice error">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
    @if(!$opening)<div class="notice">Verified January Development Fund opening has not yet been entered. Current balance assumes zero opening until verified.</div>@endif
    <section class="admin-panel">
        <form action="{{ route('fund.index') }}" method="GET" class="bazar-filter">
            <div><label for="month">Expense & Collection Month</label>
                <input type="month" id="month" name="month" value="{{ $month }}" min="2027-01" required></div>
            <button type="submit" class="btn btn-outline">View Month</button>
        </form>
        <div class="house-summary-grid">
            <div class="account-stat"><span>Verified Opening Fund</span>
                <strong>{{ \App\Helpers\MessHelper::formatMoney((string)($opening->opening_amount ?? '0.00')) }}</strong></div>
            <div class="account-stat"><span>Current Running Fund Balance</span>
                <strong class="{{ str_starts_with($fundBalance,'-') ? 'balance-negative' : 'balance-positive' }}">{{ \App\Helpers\MessHelper::formatMoney($fundBalance) }}</strong>
                @if(str_starts_with($fundBalance,'-'))<small class="account-sub">Deficit — later collections offset it</small>@endif
            </div>
            <div class="account-stat"><span>Development Fees Collected This Month</span>
                <strong>{{ \App\Helpers\MessHelper::formatMoney((string)$receipts) }}</strong></div>
        </div>
        <p class="form-hint">Billed-but-unpaid Development Fee does not increase this fund. The balance never mixes with Common Bazar Fund or individual Meal balances.</p>
    </section>
    @if($admin)
        <section class="admin-panel">
            <h2>January 2027 Verified Fund Opening</h2>
            <form action="{{ route('fund.opening.save') }}" method="POST">
                @csrf
                <div class="form-grid">
                    <div class="form-group"><label for="opening_amount">Signed Opening Fund (৳)</label>
                        <input type="text" id="opening_amount" name="opening_amount" required inputmode="decimal"
                            pattern="-?(0|[1-9][0-9]{0,13})(\.[0-9]{1,2})?"
                            value="{{ old('opening_amount',$opening->opening_amount ?? '0.00') }}"></div>
                    <div class="form-group"><label for="evidence_note">Verification Evidence *</label>
                        <input type="text" id="evidence_note" name="evidence_note" required maxlength="500"
                            value="{{ old('evidence_note',$opening->evidence_note ?? '') }}"
                            placeholder="December 2026 fund statement"></div>
                </div>
                <button class="btn btn-primary" type="submit">Save Verified Fund Opening</button>
            </form>
        </section>
    @endif
    <section class="admin-panel">
        <div class="account-section-head"><h2>{{ \Carbon\CarbonImmutable::parse($month.'-01')->format('F Y') }} — Fund Expenses</h2>
            <span class="badge-soft">Aggregate history</span></div>
        <div class="admin-list-wrap">
            <table class="admin-list hm-record-table" role="table">
                <thead role="rowgroup"><tr role="row"><th role="columnheader" scope="col">Date</th><th role="columnheader" scope="col">Purpose</th><th role="columnheader" scope="col" class="text-right">Amount</th><th role="columnheader" scope="col">Status / Action</th></tr></thead>
                <tbody role="rowgroup">
                    @forelse($expenses as $expense)
                        <tr role="row">
                            <td role="cell" data-label="Date" class="hm-cell-primary">{{ $expense->expense_date }}</td>
                            <td role="cell" data-label="Purpose" class="hm-cell-wide">{{ $expense->purpose }}
                                @if($expense->cancel_reason)<small class="account-sub">Cancelled: {{ $expense->cancel_reason }}</small>@endif
                            </td>
                            <td role="cell" data-label="Amount" class="text-right">{{ \App\Helpers\MessHelper::formatMoney((string)$expense->amount) }}</td>
                            <td role="cell" data-label="Status / Action" class="hm-cell-wide">
                                <span class="badge-soft {{ $expense->status === 'active' ? 'active':'inactive' }}">{{ ucfirst($expense->status) }}</span>
                                @if($admin && $expense->status === 'active')
                                    <div class="action-row fund-actions">
                                        <a href="{{ route('fund.expense.edit',$expense->id) }}">Edit</a>
                                        <details class="bazar-cancel">
                                            <summary>Cancel</summary>
                                            <form method="POST" action="{{ route('fund.expense.cancel',$expense->id) }}">
                                                @csrf
                                                <label for="cancel-expense-{{ $expense->id }}">Reason</label>
                                                <input id="cancel-expense-{{ $expense->id }}" name="reason" maxlength="500" required>
                                                <button class="btn btn-danger" type="submit">Cancel Expense</button>
                                            </form>
                                        </details>
                                    </div>
                                @endif
                            </td>
                        </tr>
                    @empty<tr role="row"><td role="cell" colspan="4" class="empty-state">No Development Fund expenses for this month.</td></tr>@endforelse
                </tbody>
            </table>
        </div>
        @if($expenses->hasPages())
            <div class="action-row pagination-container">
                @if(!$expenses->onFirstPage())<a class="btn btn-outline" href="{{ $expenses->previousPageUrl() }}">Previous</a>@endif
                <span class="text-small">Page {{ $expenses->currentPage() }} of {{ $expenses->lastPage() }}</span>
                @if($expenses->hasMorePages())<a class="btn btn-outline" href="{{ $expenses->nextPageUrl() }}">Next</a>@endif
            </div>
        @endif
    </section>
</section></main>
@endsection
