@extends('layouts.app')
@section('title', 'House Billing')
@section('content')
<main class="dashboard-shell">
    @include('partials.topbar')
    <section class="admin-container">
        <div class="admin-heading">
            <div>
                <p class="eyebrow">PRIVATE HOUSE ACCOUNTS</p>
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
                <table class="admin-list">
                    <thead><tr><th>Member</th><th class="text-right">Opening Due</th><th class="text-right">Charges</th><th class="text-right">Payments</th><th class="text-right">Closing Due</th><th class="text-right">View</th></tr></thead>
                    <tbody>
                        @forelse($overview as $row)
                            <tr>
                                <td><strong>{{ $row['member']->name }}</strong><small class="account-sub">{{ ucfirst($row['member']->status) }}</small></td>
                                <td class="text-right">{{ \App\Helpers\MessHelper::formatMoney($row['balance']['opening']) }}</td>
                                <td class="text-right">{{ \App\Helpers\MessHelper::formatMoney($row['balance']['charges']) }}</td>
                                <td class="text-right">{{ \App\Helpers\MessHelper::formatMoney($row['balance']['payments']) }}</td>
                                <td class="text-right {{ str_starts_with($row['balance']['closing'], '-') ? 'balance-positive' : 'balance-negative' }}">
                                    <strong>{{ \App\Helpers\MessHelper::formatMoney($row['balance']['closing']) }}</strong>
                                </td>
                                <td class="text-right"><a href="{{ route('house.show', ['member'=>$row['member']->id, 'month'=>$month]) }}">Details</a></td>
                            </tr>
                        @empty<tr><td colspan="6" class="empty-state">No accounts available.</td></tr>@endforelse
                    </tbody>
                </table>
            </div>
        </section>
    </section>
</main>
@endsection
