@php
    $navUser = request()->attributes->get('mess_user');
    $navAdmin = $navUser && $navUser->role === 'admin' && $navUser->status === 'active';
@endphp

<header class="hm-mobile-header">
    <a class="hm-mobile-brand" href="{{ route('dashboard') }}">
        <span class="brand-mini" aria-hidden="true">HM</span>
        <span>Home Mess</span>
    </a>
    <button type="button" class="hm-menu-toggle" data-nav-open aria-label="Open navigation menu"
            aria-controls="hm-sidebar" aria-expanded="false">
        <svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true">
            <path d="M4 6h16M4 12h16M4 18h16"/>
        </svg>
    </button>
</header>

<div class="hm-nav-backdrop" data-nav-backdrop hidden></div>
<aside class="hm-sidebar" id="hm-sidebar" aria-label="Application navigation">
    <div class="hm-sidebar-head">
        <a class="hm-sidebar-brand" href="{{ route('dashboard') }}">
            <span class="brand-mini" aria-hidden="true">HM</span>
            <span>Home Mess</span>
        </a>
        <button type="button" class="hm-menu-close" data-nav-close aria-label="Close navigation menu">
            <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true">
                <path d="M6 6l12 12M18 6L6 18"/>
            </svg>
        </button>
    </div>

    <nav class="hm-side-links" aria-label="Main navigation">
        <span class="hm-nav-group">Workspace</span>
        <a href="{{ route('dashboard') }}" @if(request()->routeIs('dashboard')) aria-current="page" @endif><span class="hm-link-icon" aria-hidden="true">⌂</span>Dashboard</a>
        <a href="{{ route('meals.index') }}" @if(request()->routeIs('meals.*')) aria-current="page" @endif><span class="hm-link-icon" aria-hidden="true">◷</span>Meals</a>
        <a href="{{ route('bazar.index') }}" @if(request()->routeIs('bazar.*')) aria-current="page" @endif><span class="hm-link-icon" aria-hidden="true">▧</span>Bazar</a>
        <a href="{{ route('deposits.index') }}" @if(request()->routeIs('deposits.*')) aria-current="page" @endif><span class="hm-link-icon" aria-hidden="true">৳</span>Deposits</a>
        <a href="{{ route('house.index') }}" @if(request()->routeIs('house.*')) aria-current="page" @endif><span class="hm-link-icon" aria-hidden="true">⌂</span>House</a>
        @if($navUser && $navUser->status === 'active')
            <a href="{{ route('fund.index') }}" @if(request()->routeIs('fund.*')) aria-current="page" @endif><span class="hm-link-icon" aria-hidden="true">◇</span>Development Fund</a>
        @endif
        <a href="{{ route('accounting.index') }}" @if(request()->routeIs('accounting.*')) aria-current="page" @endif><span class="hm-link-icon" aria-hidden="true">▤</span>Accounting</a>
        <a href="{{ route('reports.index') }}" @if(request()->routeIs('reports.*')) aria-current="page" @endif><span class="hm-link-icon" aria-hidden="true">▥</span>Reports</a>

        @if($navUser && $navUser->status === 'inactive' && $navUser->settlement_status === 'settled')
            <a href="{{ route('settlement.my-receipt') }}" @if(request()->routeIs('settlement.my-receipt')) aria-current="page" @endif><span class="hm-link-icon" aria-hidden="true">▤</span>My Exit Receipt</a>
        @endif

        @if($navAdmin)
            <span class="hm-nav-group">Management</span>
            <a href="{{ route('closing.index') }}" @if(request()->routeIs('closing.*')) aria-current="page" @endif><span class="hm-link-icon" aria-hidden="true">◉</span>Month Close</a>
            <a href="{{ route('admin.settlements.index') }}" @if(request()->routeIs('admin.settlements.*')) aria-current="page" @endif><span class="hm-link-icon" aria-hidden="true">⇄</span>Exit Settlement</a>
            <a href="{{ route('admin.members.index') }}" @if(request()->routeIs('admin.members.*')) aria-current="page" @endif><span class="hm-link-icon" aria-hidden="true">♙</span>Members</a>
            <a href="{{ route('admin.menus.index') }}" @if(request()->routeIs('admin.menus.*')) aria-current="page" @endif><span class="hm-link-icon" aria-hidden="true">☷</span>Menus</a>
        @endif
    </nav>
    <div class="hm-sidebar-foot">
        @if($navUser)
            <div class="hm-nav-account">
                <span class="hm-account-avatar" aria-hidden="true">{{ strtoupper(substr($navUser->name, 0, 1)) }}</span>
                <span class="hm-account-meta"><strong>{{ $navUser->name }}</strong><small>{{ ucfirst($navUser->role) }}</small></span>
            </div>
        @endif
        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button type="submit" class="hm-signout">Sign out</button>
        </form>
    </div>
</aside>

<nav class="hm-bottom-nav" aria-label="Quick navigation">
    <a href="{{ route('dashboard') }}" @if(request()->routeIs('dashboard')) aria-current="page" @endif><span aria-hidden="true">⌂</span><small>Home</small></a>
    <a href="{{ route('meals.index') }}" @if(request()->routeIs('meals.*')) aria-current="page" @endif><span aria-hidden="true">◷</span><small>Meals</small></a>
    <a href="{{ route('bazar.index') }}" @if(request()->routeIs('bazar.*')) aria-current="page" @endif><span aria-hidden="true">▧</span><small>Bazar</small></a>
    <a href="{{ route('accounting.index') }}" @if(request()->routeIs('accounting.*')) aria-current="page" @endif><span aria-hidden="true">▤</span><small>Accounts</small></a>
</nav>
