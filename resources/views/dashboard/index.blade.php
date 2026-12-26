@extends('layouts.app')

@section('title', 'Dashboard')

@section('content')
<main class="dashboard-shell">
    <header class="topbar">
        <div class="brand-inline"><span class="brand-mini">HM</span> Home Mess</div>
        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button class="btn btn-outline" type="submit">Sign out</button>
        </form>
    </header>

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
            <div class="notice">Your account is read-only. Historical account views will be available as their modules are released.</div>
        @else
            <div class="notice success">Member and Menu Management are available for Admin. Meal, Bazar and billing modules are upcoming.</div>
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
                <div class="module-tile"><span class="module-icon">🍽</span><strong>Meals</strong><small>Coming next</small></div>
                <div class="module-tile"><span class="module-icon">🛒</span><strong>Bazar</strong><small>Coming next</small></div>
                <div class="module-tile"><span class="module-icon">৳</span><strong>Accounts</strong><small>Coming next</small></div>
                <div class="module-tile"><span class="module-icon">▤</span><strong>Reports</strong><small>Coming next</small></div>
            </div>
        </section>
    </section>
</main>
@endsection
