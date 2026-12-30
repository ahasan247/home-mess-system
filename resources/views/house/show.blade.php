@extends('layouts.app')
@section('title', 'House Account')
@section('content')
<main class="dashboard-shell">
    @include('partials.topbar')
    <section class="admin-container">
        <div class="admin-heading">
            <div>
                <h1>{{ $user->name }}</h1>
                <p class="muted">House billing and receipts for {{ \Carbon\CarbonImmutable::parse($month.'-01')->format('F Y') }}.</p>
            </div>
            <a href="{{ route('house.index', ['month'=>$month]) }}" class="btn btn-outline">← House Accounts</a>
        </div>
        @if(session('status'))<div class="notice success" role="status">{{ session('status') }}</div>@endif
        @if($errors->any())<div class="notice error">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
        @if(!$openingExists && $month === '2027-01')
            <div class="notice">January signed House opening is not entered. Displayed opening defaults to zero until verified by Admin.</div>
        @endif
        <section class="admin-panel">
            <form method="GET" action="{{ route('house.show', ['member'=>$user->id]) }}" class="bazar-filter">
                <div><label for="month">Month</label>
                    <input id="month" name="month" type="month" value="{{ $month }}" min="2027-01" required></div>
                <button class="btn btn-outline" type="submit">View</button>
                <span class="badge-soft {{ $period && $period->status === 'open' ? 'active':'inactive' }}">{{ $period ? ucfirst($period->status) : 'Not Started' }}</span>
            </form>
            @if($admin)
                <div class="action-row">
                    <a href="{{ route('house.defaults', $user->id) }}" class="btn btn-outline">Default Charges</a>
                    @if(!$period || $period->status === 'open')
                        <a href="{{ route('house.bill.form', ['member'=>$user->id,'month'=>$month]) }}" class="btn btn-primary">{{ $bill ? 'Edit Bill' : '+ Generate Bill' }}</a>
                        <a href="{{ route('house.payment.form', ['member'=>$user->id,'month'=>$month]) }}" class="btn btn-outline">+ Receive Payment</a>
                    @endif
                    <a href="{{ route('house.opening.form', $user->id) }}" class="btn btn-outline">January Opening</a>
                </div>
            @endif
        </section>
        <section class="house-summary-grid">
            <div class="account-stat"><span>Opening Signed Due</span><strong>{{ \App\Helpers\MessHelper::formatMoney($balance['opening']) }}</strong></div>
            <div class="account-stat"><span>New Charges</span><strong>{{ \App\Helpers\MessHelper::formatMoney($balance['charges']) }}</strong></div>
            <div class="account-stat"><span>Cash Payments</span><strong>{{ \App\Helpers\MessHelper::formatMoney($balance['payments']) }}</strong></div>
            <div class="account-stat"><span>Closing Signed Due</span><strong class="{{ str_starts_with($balance['closing'], '-')?'balance-positive':'balance-negative' }}">{{ \App\Helpers\MessHelper::formatMoney($balance['closing']) }}</strong></div>
        </section>
        <section class="admin-panel">
            <div class="account-section-head">
                <h2>Monthly House Charges</h2>
                <span class="badge-soft">{{ $bill ? ucfirst($bill->status) : 'No Bill' }}</span>
            </div>
            <div class="admin-list-wrap">
                <table class="admin-list hm-compact-table"><thead><tr><th>Charge</th><th class="text-right">Applied Amount</th></tr></thead>
                    <tbody>
                        @forelse($items as $item)
                            <tr><td>{{ ucwords(str_replace('_',' ',$item->charge_type)) }}</td>
                                <td class="text-right">{{ \App\Helpers\MessHelper::formatMoney((string)$item->amount) }}</td></tr>
                        @empty<tr><td colspan="2" class="empty-state">No posted House bill for this month.</td></tr>@endforelse
                    </tbody>
                </table>
            </div>
            <p class="form-hint">Development Fee is billed here, but the Development Fund increases only when fee cash is allocated from a payment.</p>
        </section>
        <section class="admin-panel">
            <h2>Payment History</h2>
            <div class="admin-list-wrap">
                <table class="admin-list hm-record-table" role="table"><thead role="rowgroup">
                    <tr role="row"><th role="columnheader" scope="col">Receipt / Date</th><th role="columnheader" scope="col">Method</th><th role="columnheader" scope="col" class="text-right">Amount</th><th role="columnheader" scope="col">FIFO Allocations</th><th role="columnheader" scope="col">Status</th></tr>
                    </thead><tbody role="rowgroup">
                    @forelse($payments as $payment)
                        <tr role="row">
                            <td role="cell" data-label="Receipt / Date" class="hm-cell-primary"><strong>{{ $payment->receipt_number }}</strong><small class="account-sub">{{ $payment->payment_date }}</small></td>
                            <td role="cell" data-label="Method">{{ ucwords(str_replace('_',' ',$payment->payment_method)) }}</td>
                            <td role="cell" data-label="Amount" class="text-right">{{ \App\Helpers\MessHelper::formatMoney((string)$payment->amount) }}</td>
                            <td role="cell" data-label="FIFO Allocations" class="hm-cell-wide">
                                @forelse($allocations->get($payment->id, collect()) as $allocation)
                                    <small class="account-sub">
                                        {{ ucfirst(str_replace('_',' ',$allocation->charge_type)) }}
                                        ({{ substr($allocation->charge_month,0,7) }}):
                                        {{ \App\Helpers\MessHelper::formatMoney((string)$allocation->amount) }}
                                        {{ $allocation->reversed_at ? '— reversed' : '' }}
                                    </small>
                                @empty
                                    <small class="account-sub">Unallocated advance / cash credit</small>
                                @endforelse
                            </td>
                            <td role="cell" data-label="Status">
                                <span class="badge-soft {{ $payment->status === 'posted'?'active':'inactive' }}">{{ ucfirst($payment->status) }}</span>
                                @if($admin && $payment->status === 'posted' && $period && $period->status === 'open')
                                    <details class="bazar-cancel">
                                        <summary>Void receipt</summary>
                                        <form action="{{ route('house.payment.void',$payment->id) }}" method="POST">
                                            @csrf
                                            <label for="void-{{ $payment->id }}">Reason</label>
                                            <input id="void-{{ $payment->id }}" name="reason" maxlength="500" required>
                                            <button class="btn btn-danger" type="submit">Confirm Void</button>
                                        </form>
                                    </details>
                                @endif
                            </td>
                        </tr>
                    @empty<tr role="row"><td role="cell" colspan="5" class="empty-state">No payments recorded for this month.</td></tr>@endforelse
                    </tbody></table>
            </div>
            <p class="form-hint">Allocation order: oldest outstanding Development Fee first, then oldest other House charges. Overpayments carry as signed advance; unallocated cash does not become a Development Fee receipt until assigned.</p>
        </section>
    </section>
</main>
@endsection
