@extends('layouts.app')

@section('title', 'Deposits')

@section('content')
<main class="dashboard-shell">
    @include('partials.topbar')
    <section class="admin-container">
        <div class="admin-heading">
            <div>
                <h1>Deposit History</h1>

            </div>
            @if($canManageMealOperations && $cutoverEditable && (!$period || $period->status === 'open'))
                <a class="btn btn-primary" href="{{ route('deposits.create', ['month' => $month]) }}">+ Add Manual Deposit</a>
            @endif
        </div>
        @if(session('status')) <div class="notice success" role="status">{{ session('status') }}</div> @endif
        @if($errors->any())
            <div class="notice error" role="alert">
                @foreach($errors->all() as $error) <p>{{ $error }}</p> @endforeach
            </div>
        @endif

        @if($month === '2026-12')
            <div class="notice">December 31 only. Entries adjust January opening balances.
                @if(!$cutoverEditable) Admin must complete opening setup or reopen January. @endif
            </div>
        @endif
        <section class="admin-panel">
            <form class="bazar-filter" action="{{ route('deposits.index') }}" method="GET">
                <div>
                    <label for="month">Accounting Month</label>
                    <input id="month" type="month" name="month" min="2026-12" value="{{ $month }}" required>
                </div>
                <button class="btn btn-outline" type="submit">View</button>
                <a class="btn btn-outline" href="{{ route('bazar.index', ['month' => $month]) }}">← Bazar</a>
            </form>
            <p class="form-hint">Member Advance → Member Credit only. Common Fund Deposit → Member Credit plus Common Fund cash receipt. Neither is counted twice.</p>
            @if($period && $period->status === 'closed')
                <div class="notice">This month is closed. Admin must reopen it before changing deposits.</div>
            @endif
        </section>

        <section class="admin-panel">
            <div class="bazar-section-head">
                <h2>{{ \Carbon\CarbonImmutable::parse($month.'-01')->format('F Y') }} Deposits</h2>
                <span class="badge-soft">{{ $period ? ucfirst($period->status) : 'Not Started' }}</span>
            </div>
            <div class="admin-list-wrap">
                <table class="admin-list bazar-table hm-record-table" role="table">
                    <thead role="rowgroup">
                        <tr role="row"><th role="columnheader" scope="col">Date</th><th role="columnheader" scope="col">Credited Member</th><th role="columnheader" scope="col">Type</th><th role="columnheader" scope="col">Amount</th><th role="columnheader" scope="col">Remarks / Status</th><th role="columnheader" scope="col" class="text-right">Action</th></tr>
                    </thead>
                    <tbody role="rowgroup">
                        @forelse($deposits as $deposit)
                            <tr role="row">
                                <td role="cell" data-label="Date" class="hm-cell-primary">{{ \Carbon\CarbonImmutable::parse($deposit->deposit_date)->format('d M Y') }}</td>
                                <td role="cell" data-label="Credited Member"><strong>{{ $deposit->member_name }}</strong></td>
                                <td role="cell" data-label="Type">{{ $deposit->deposit_type === 'common_fund' ? 'Common Fund' : 'Member Advance' }}</td>
                                <td role="cell" data-label="Amount"><strong>{{ \App\Helpers\MessHelper::formatMoney((string)$deposit->amount) }}</strong></td>
                                <td role="cell" data-label="Remarks / Status" class="hm-cell-wide">
                                    <span class="badge-soft {{ $deposit->status === 'active' ? 'active' : 'inactive' }}">{{ ucfirst($deposit->status) }}</span>
                                    @if($deposit->remarks) <small>{{ $deposit->remarks }}</small> @endif
                                    @if($deposit->cancel_reason) <small>Cancelled: {{ $deposit->cancel_reason }}</small> @endif
                                </td>
                                <td role="cell" data-label="Action" class="hm-cell-action hm-cell-wide text-right">
                                    @if($canManageMealOperations && $deposit->status === 'active' && (!$period || $period->status === 'open') && $cutoverEditable)
                                        <a href="{{ route('deposits.edit', $deposit->id) }}">Edit</a>
                                        <details class="bazar-cancel">
                                            <summary>Cancel</summary>
                                            <form method="POST" action="{{ route('deposits.cancel', $deposit->id) }}">
                                                @csrf
                                                <input type="hidden" name="revision" value="{{ $deposit->revision }}">
                                                <label for="cancel-deposit-{{ $deposit->id }}">Cancellation reason</label>
                                                <input id="cancel-deposit-{{ $deposit->id }}" name="cancel_reason"
                                                    maxlength="500" required placeholder="Why cancel?">
                                                <button class="btn btn-danger" type="submit">Confirm Cancellation</button>
                                            </form>
                                        </details>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr role="row"><td role="cell" colspan="6" class="empty-state">No deposits for this month.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if($deposits->hasPages())
                <div class="pagination-container action-row">
                    @if(!$deposits->onFirstPage())
                        <a class="btn btn-outline" href="{{ $deposits->previousPageUrl() }}">← Previous</a>
                    @endif
                    <span class="text-small">Page {{ $deposits->currentPage() }} of {{ $deposits->lastPage() }}</span>
                    @if($deposits->hasMorePages())
                        <a class="btn btn-outline" href="{{ $deposits->nextPageUrl() }}">Next →</a>
                    @endif
                </div>
            @endif
        </section>
    </section>
</main>
@endsection
