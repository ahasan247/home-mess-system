@extends('layouts.app')

@section('title', 'Bazar')

@section('content')
<main class="dashboard-shell">
    @include('partials.topbar')
    <section class="admin-container">
        <div class="admin-heading">
            <div>
                <h1>Bazar</h1>

            </div>
            @if($active && $cutoverEditable && (!$period || $period->status === 'open'))
                <a class="btn btn-primary" href="{{ route('bazar.create', ['month' => $month]) }}">+ Add Bazar</a>
            @endif
        </div>

        @if(session('status')) <div class="notice success" role="status">{{ session('status') }}</div> @endif
        @if($errors->any())
            <div class="notice error" role="alert">
                @foreach($errors->all() as $error) <p>{{ $error }}</p> @endforeach
            </div>
        @endif
        @if(!$active)
            <div class="notice">Your account is inactive. Only your own historical Bazar entries are visible.</div>
        @elseif($period && $period->status === 'closed')
            <div class="notice">This month is closed. Entries cannot be created, edited or cancelled until Admin reopens it.</div>
        @endif

        @if($month === '2026-12')
            <div class="notice">December 31 only. Entries adjust January opening balances.
                @if(!$cutoverEditable) Admin must complete opening setup or reopen January. @endif
            </div>
        @endif
        <section class="admin-panel">
            <form class="bazar-filter" method="GET" action="{{ route('bazar.index') }}">
                <div>
                    <label for="month">Accounting Month</label>
                    <input id="month" name="month" type="month" min="2026-12" value="{{ $month }}" required>
                </div>
                <button type="submit" class="btn btn-outline">View Month</button>
                <a class="btn btn-outline" href="{{ route('deposits.index', ['month' => $month]) }}">Deposit History</a>
                @if($canManageMealOperations && $cutoverEditable && (!$period || $period->status === 'open'))
                    <a class="btn btn-outline" href="{{ route('deposits.create', ['month' => $month]) }}">+ Manual Deposit</a>
                @endif
            </form>
            <div class="bazar-kpis">
                <div class="bazar-kpi">
                    <span>{{ $month === '2026-12' ? '31 Dec Bazar Expense' : ($active ? 'Month Bazar Expense' : 'My Shopping Expense') }}</span>
                    <strong>{{ \App\Helpers\MessHelper::formatMoney((string)$monthlyExpense) }}</strong>
                </div>
                @if($active)
                    <div class="bazar-kpi">
                        <span>Posted Common Bazar Fund</span>
                        <strong class="{{ (float)$fundBalance < 0 ? 'balance-negative' : 'balance-positive' }}">
                            {{ \App\Helpers\MessHelper::formatMoney((string)$fundBalance) }}
                        </strong>
                        <small>Negative fund balance is allowed.</small>
                    </div>
                @endif
            </div>
            <p class="form-hint">Fund balance reflects posted fund ledger entries. January opening fund cash will be entered in the Opening Balances phase.</p>
        </section>

        <section class="admin-panel">
            <div class="bazar-section-head">
                <h2>{{ \Carbon\CarbonImmutable::parse($month.'-01')->format('F Y') }} Bazar Entries</h2>
                <span class="badge-soft">{{ $period ? ucfirst($period->status) : 'Not Started' }}</span>
            </div>
            <div class="admin-list-wrap">
                <table class="admin-list bazar-table hm-record-table" role="table">
                    <thead role="rowgroup">
                        <tr role="row">
                            <th role="columnheader" scope="col">Date / Shopper</th><th role="columnheader" scope="col">Paid With</th><th role="columnheader" scope="col">Amount</th><th role="columnheader" scope="col">Notes / Status</th><th role="columnheader" scope="col" class="text-right">Action</th>
                        </tr>
                    </thead>
                    <tbody role="rowgroup">
                        @forelse($bazar as $entry)
                            <tr role="row">
                                <td role="cell" data-label="Date / Shopper" class="hm-cell-primary"><strong>{{ \Carbon\CarbonImmutable::parse($entry->bazar_date)->format('d M Y') }}</strong><small>{{ $entry->shopper_name }}</small></td>
                                <td role="cell" data-label="Paid With">
                                    @if($entry->funding_source === 'member')
                                        <span>Member money</span><small>Credited: {{ $entry->payer_name ?? 'Unknown' }}</small>
                                    @else
                                        <span>Common Fund</span><small>No new member credit</small>
                                    @endif
                                </td>
                                <td role="cell" data-label="Amount"><strong>{{ \App\Helpers\MessHelper::formatMoney((string)$entry->amount) }}</strong></td>
                                <td role="cell" data-label="Notes / Status" class="hm-cell-wide">
                                    <span class="badge-soft {{ $entry->status === 'active' ? 'active' : 'inactive' }}">{{ ucfirst($entry->status) }}</span>
                                    @if($entry->remarks) <small>{{ $entry->remarks }}</small> @endif
                                    @if($entry->cancel_reason) <small>Cancelled: {{ $entry->cancel_reason }}</small> @endif
                                </td>
                                <td role="cell" data-label="Action" class="hm-cell-action hm-cell-wide text-right">
                                    @if($active && $entry->status === 'active' && (!$period || $period->status === 'open') && $cutoverEditable
                                        && ($canManageMealOperations || ((int)$entry->shopper_id === (int)$actor->id && $entry->funding_source !== 'fund')))
                                        <a href="{{ route('bazar.edit', $entry->id) }}">Edit</a>
                                    @endif
                                    @if($canManageMealOperations && $entry->status === 'active' && (!$period || $period->status === 'open') && $cutoverEditable)
                                        <details class="bazar-cancel">
                                            <summary>Cancel</summary>
                                            <form method="POST" action="{{ route('bazar.cancel', $entry->id) }}">
                                                @csrf
                                                <input type="hidden" name="revision" value="{{ $entry->revision }}">
                                                <label for="cancel-bazar-{{ $entry->id }}">Cancellation reason</label>
                                                <input id="cancel-bazar-{{ $entry->id }}" name="cancel_reason"
                                                    maxlength="500" required placeholder="Why cancel?">
                                                <button class="btn btn-danger" type="submit">Confirm Cancellation</button>
                                            </form>
                                        </details>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr role="row"><td role="cell" colspan="5" class="empty-state">No Bazar entries for this month.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if($bazar->hasPages())
                <div class="pagination-container action-row">
                    @if(!$bazar->onFirstPage())
                        <a class="btn btn-outline" href="{{ $bazar->previousPageUrl() }}">← Previous</a>
                    @endif
                    <span class="text-small">Page {{ $bazar->currentPage() }} of {{ $bazar->lastPage() }}</span>
                    @if($bazar->hasMorePages())
                        <a class="btn btn-outline" href="{{ $bazar->nextPageUrl() }}">Next →</a>
                    @endif
                </div>
            @endif
        </section>

        @if($active && $creditTotals->isNotEmpty())
            <section class="admin-panel">
                <h2>Member Deposit Credits</h2>
                <p class="muted text-small">Credits from personal-money Bazar and manual deposits, including corrections. Meal costs are calculated separately.</p>
                <div class="admin-list-wrap">
                    <table class="admin-list hm-compact-table">
                        <thead><tr><th>Member</th><th class="text-right">Net Credit</th></tr></thead>
                        <tbody>
                            @foreach($creditTotals as $credit)
                                <tr>
                                    <td>{{ $credit->name }}</td>
                                    <td class="text-right"><strong>{{ \App\Helpers\MessHelper::formatMoney((string)$credit->credit_amount) }}</strong></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>
        @endif
    </section>
</main>
@endsection
