@extends('layouts.app')

@section('title', 'Dashboard')

@section('content')
<main class="dashboard-shell">
    @include('partials.topbar')

    <section class="dashboard-main">
        <p class="eyebrow">YOUR WORKSPACE</p>
        <div class="dashboard-heading">
            <div>
                <h1>Hello, {{ $user->name }}</h1>
                <p class="muted">You are signed in as {{ ucfirst($user->role) }}.</p>
            </div>
            <span class="status-pill {{ $user->status === 'active' ? 'active' : 'inactive' }}">
                {{ ucfirst($user->status) }}
            </span>
        </div>

        @if ($user->status === 'inactive')
            <div class="notice">Your account is read-only. You can review your own historical Meal, Bazar, House and Report records.</div>
        @else
            <div class="notice success">Daily Meals, Bazar, Deposits, House Billing, Development Fund and Monthly Reports are available.</div>
        @endif

        @if ($stats !== null)
            <div class="stats-grid">
                <div class="stat-card"><span>Total members</span><strong>{{ $stats['members'] }}</strong></div>
                <div class="stat-card"><span>Active members</span><strong>{{ $stats['active_members'] }}</strong></div>
                <div class="stat-card"><span>Available menus</span><strong>{{ $stats['active_menus'] }}</strong></div>
            </div>
        @endif

        @if ($stats !== null)
            <section class="workspace-card admin-shortcuts">
                <h2>Admin Management</h2>
                <p class="muted">Manage members and available meal menus.</p>
                <div class="action-row">
                    <a class="btn btn-primary" href="{{ route('admin.members.index') }}">Manage Members</a>
                    <a class="btn btn-outline" href="{{ route('admin.menus.index') }}">Menu Catalog</a>
                    <a class="btn btn-outline" href="{{ route('closing.index') }}">Month Closing</a>
                    <a class="btn btn-outline" href="{{ route('admin.settlements.index') }}">Exit Settlements</a>
                </div>
            </section>
        @endif

        <section class="workspace-card">
            <h2>Accounting workspace</h2>
            @if ($period)
                <p class="muted">Current configured period: {{ \Carbon\Carbon::parse($period->period_month)->format('F Y') }} ({{ ucfirst($period->status) }})</p>
            @else
                <p class="muted">No accounting period has been configured yet.</p>
            @endif
            <div class="module-grid">
                <a class="module-tile module-link" href="{{ route('meals.index') }}"><span class="module-icon">🍽</span><strong>Meals</strong><small>Open daily meals</small></a>
                <a class="module-tile module-link" href="{{ route('bazar.index') }}"><span class="module-icon">🛒</span><strong>Bazar</strong><small>Record and view shopping</small></a>
                <a class="module-tile module-link" href="{{ route('deposits.index') }}"><span class="module-icon">৳</span><strong>Deposits</strong><small>Member credits and fund</small></a>
                <a class="module-tile module-link" href="{{ route('accounting.index') }}"><span class="module-icon">▤</span><strong>Accounting</strong><small>Meal cost & balances</small></a>
                <a class="module-tile module-link" href="{{ route('house.index') }}"><span class="module-icon">🏠</span><strong>House Bills</strong><small>Private dues & payments</small></a>
                @if($user->status === 'active')
                    <a class="module-tile module-link" href="{{ route('fund.index') }}"><span class="module-icon">🏗</span><strong>Development Fund</strong><small>Fees collected & expenses</small></a>
                @endif
                <a class="module-tile module-link" href="{{ route('reports.index') }}"><span class="module-icon">📊</span><strong>Monthly Reports</strong><small>PDF & Excel exports</small></a>
                @if($user->status === 'inactive' && $user->settlement_status === 'settled')
                    <a class="module-tile module-link" href="{{ route('settlement.my-receipt') }}"><span class="module-icon">📄</span><strong>Final Receipt</strong><small>Download your own receipt</small></a>
                @endif
            </div>
        </section>
    </section>
</main>
@endsection
