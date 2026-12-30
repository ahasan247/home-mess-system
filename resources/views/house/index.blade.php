@extends('layouts.app')
@section('title', 'House Billing')
@section('content')
<main class="dashboard-shell">
    @include('partials.topbar')
    <section class="admin-container">
        <div class="admin-heading">
            <div>
                <h1>House Billing</h1>
                <p class="muted">{{ $admin ? 'Admin view of each member’s House account.' : 'Only your House account is visible.' }}</p>
            </div>
        </div>
        @if(session('status'))<div class="notice success" role="status">{{ session('status') }}</div>@endif
        @if($errors->any())<div class="notice error">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
        <section class="admin-panel">
            <form class="bazar-filter" method="GET" action="{{ route('house.index') }}">
                <div><label for="house-month">Month</label>
                    <input id="house-month" type="month" name="month" min="2027-01" value="{{ $month }}" required>
                </div>
                <button class="btn btn-outline" type="submit">View Month</button>
            </form>
            <p class="form-hint">House Due and Meal Balance are independent. Positive = due, negative = paid in advance.</p>
        </section>
        <section class="admin-panel">
            <h2>{{ \Carbon\CarbonImmutable::parse($month.'-01')->format('F Y') }} — House Balances</h2>
            <div class="admin-list-wrap">
                <table class="admin-list hm-record-table" role="table">
                    <thead role="rowgroup"><tr role="row"><th role="columnheader" scope="col">Member</th><th role="columnheader" scope="col" class="text-right">Opening Due</th><th role="columnheader" scope="col" class="text-right">Charges</th><th role="columnheader" scope="col" class="text-right">Payments</th><th role="columnheader" scope="col" class="text-right">Closing Due</th><th role="columnheader" scope="col" class="text-right">View</th></tr></thead>
                    <tbody role="rowgroup">
                        @forelse($overview as $row)
                            <tr role="row">
                                <td role="cell" data-label="Member" class="hm-cell-primary"><strong>{{ $row['member']->name }}</strong><small class="account-sub">{{ ucfirst($row['member']->status) }}</small></td>
                                <td role="cell" data-label="Opening Due" class="text-right">{{ \App\Helpers\MessHelper::formatMoney($row['balance']['opening']) }}</td>
                                <td role="cell" data-label="Charges" class="text-right">{{ \App\Helpers\MessHelper::formatMoney($row['balance']['charges']) }}</td>
                                <td role="cell" data-label="Payments" class="text-right">{{ \App\Helpers\MessHelper::formatMoney($row['balance']['payments']) }}</td>
                                <td role="cell" data-label="Closing Due" class="text-right {{ str_starts_with($row['balance']['closing'], '-') ? 'balance-positive' : 'balance-negative' }}">
                                    <strong>{{ \App\Helpers\MessHelper::formatMoney($row['balance']['closing']) }}</strong>
                                </td>
                                <td role="cell" data-label="View" class="hm-cell-action hm-cell-wide text-right"><a href="{{ route('house.show', ['member'=>$row['member']->id, 'month'=>$month]) }}">Details</a></td>
                            </tr>
                        @empty<tr role="row"><td role="cell" colspan="6" class="empty-state">No accounts available.</td></tr>@endforelse
                    </tbody>
                </table>
            </div>
        </section>
    </section>
</main>
@endsection
