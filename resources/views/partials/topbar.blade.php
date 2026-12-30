@php
    $navUser = request()->attributes->get('mess_user');
    $navAdmin = $navUser && $navUser->role === 'admin' && $navUser->status === 'active';
    $navManager = $navUser && $navUser->is_manager;
@endphp

<svg class="hm-icon-sprite" aria-hidden="true" focusable="false" width="0" height="0" xmlns="http://www.w3.org/2000/svg">
    <symbol id="hm-icon-home" viewBox="0 0 24 24"><path d="m3 10 9-7 9 7v11H3zM9 21v-7h6v7"/></symbol>
    <symbol id="hm-icon-meals" viewBox="0 0 24 24"><path d="M4 3v8M7 3v8M10 3v8M7 11v10M18 3v18M18 3c-3 3-3 8 0 8"/></symbol>
    <symbol id="hm-icon-cart" viewBox="0 0 24 24"><path d="M2 3h2l2.5 12h12l3-9H5"/><circle cx="9" cy="20" r="1"/><circle cx="19" cy="20" r="1"/></symbol>
    <symbol id="hm-icon-wallet" viewBox="0 0 24 24"><rect x="3" y="5" width="18" height="15" rx="2"/><path d="M3 10h18"/><circle cx="16" cy="15" r="1"/></symbol>
    <symbol id="hm-icon-house" viewBox="0 0 24 24"><path d="m2 11 10-8 10 8M5 10v11h14V10"/></symbol>
    <symbol id="hm-icon-fund" viewBox="0 0 24 24"><path d="M3 21h18M7 21V10h10v11M5 10l7-6 7 6M10 14h4"/></symbol>
    <symbol id="hm-icon-account" viewBox="0 0 24 24"><rect x="3" y="3" width="18" height="18" rx="2"/><path d="M7 8h3v3H7zM13 8h5M13 12h5M7 16h11"/></symbol>
    <symbol id="hm-icon-reports" viewBox="0 0 24 24"><path d="M5 3h10l4 4v14H5zM14 3v5h5M8 17v-4M12 17V10M16 17v-6"/></symbol>
    <symbol id="hm-icon-calendar" viewBox="0 0 24 24"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M7 3v4M17 3v4M3 10h18M8 15l2 2 4-4"/></symbol>
    <symbol id="hm-icon-arrows" viewBox="0 0 24 24"><path d="M4 8h16m-4-4 4 4-4 4M20 16H4m4-4-4 4 4 4"/></symbol>
    <symbol id="hm-icon-users" viewBox="0 0 24 24"><circle cx="9" cy="8" r="3"/><path d="M3 20v-2a6 6 0 0 1 12 0v2M17 5a3 3 0 0 1 0 6M17 14a5 5 0 0 1 4 5v1"/></symbol>
    <symbol id="hm-icon-menu" viewBox="0 0 24 24"><path d="M4 6h16M4 12h16M4 18h16"/></symbol>
</svg>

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
        <a href="{{ route('dashboard') }}" @if(request()->routeIs('dashboard')) aria-current="page" @endif><span class="hm-link-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><use href="#hm-icon-home"/></svg></span>Dashboard</a>
        <a href="{{ route('meals.index') }}" @if(request()->routeIs('meals.*')) aria-current="page" @endif><span class="hm-link-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><use href="#hm-icon-meals"/></svg></span>Meals</a>
        <a href="{{ route('bazar.index') }}" @if(request()->routeIs('bazar.*')) aria-current="page" @endif><span class="hm-link-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><use href="#hm-icon-cart"/></svg></span>Bazar</a>
        <a href="{{ route('deposits.index') }}" @if(request()->routeIs('deposits.*')) aria-current="page" @endif><span class="hm-link-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><use href="#hm-icon-wallet"/></svg></span>Deposits</a>
        <a href="{{ route('house.index') }}" @if(request()->routeIs('house.*')) aria-current="page" @endif><span class="hm-link-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><use href="#hm-icon-house"/></svg></span>House</a>
        @if($navUser && $navUser->status === 'active')
            <a href="{{ route('fund.index') }}" @if(request()->routeIs('fund.*')) aria-current="page" @endif><span class="hm-link-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><use href="#hm-icon-fund"/></svg></span>Development Fund</a>
        @endif
        <a href="{{ route('accounting.index') }}" @if(request()->routeIs('accounting.*')) aria-current="page" @endif><span class="hm-link-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><use href="#hm-icon-account"/></svg></span>Accounting</a>
        <a href="{{ route('reports.index') }}" @if(request()->routeIs('reports.*')) aria-current="page" @endif><span class="hm-link-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><use href="#hm-icon-reports"/></svg></span>Reports</a>

        @if($navUser && $navUser->status === 'inactive' && $navUser->settlement_status === 'settled')
            <a href="{{ route('settlement.my-receipt') }}" @if(request()->routeIs('settlement.my-receipt')) aria-current="page" @endif><span class="hm-link-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><use href="#hm-icon-reports"/></svg></span>My Exit Receipt</a>
        @endif

        @if($navAdmin)
            <span class="hm-nav-group">Management</span>
            <a href="{{ route('closing.index') }}" @if(request()->routeIs('closing.*')) aria-current="page" @endif><span class="hm-link-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><use href="#hm-icon-calendar"/></svg></span>Month Close</a>
            <a href="{{ route('admin.settlements.index') }}" @if(request()->routeIs('admin.settlements.*')) aria-current="page" @endif><span class="hm-link-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><use href="#hm-icon-arrows"/></svg></span>Exit Settlement</a>
            <a href="{{ route('admin.members.index') }}" @if(request()->routeIs('admin.members.*')) aria-current="page" @endif><span class="hm-link-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><use href="#hm-icon-users"/></svg></span>Members</a>
            <a href="{{ route('admin.menus.index') }}" @if(request()->routeIs('admin.menus.*')) aria-current="page" @endif><span class="hm-link-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><use href="#hm-icon-menu"/></svg></span>Menus</a>
        @endif
    </nav>
    <div class="hm-sidebar-foot">
        @if($navUser)
            <div class="hm-nav-account">
                <span class="hm-account-avatar" aria-hidden="true">{{ strtoupper(substr($navUser->name, 0, 1)) }}</span>
                <span class="hm-account-meta"><strong>{{ $navUser->name }}</strong><small>{{ $navAdmin ? ($navManager ? 'Admin · Manager' : 'Admin') : ($navManager ? 'Manager' : 'Member') }}</small></span>
            </div>
        @endif
        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button type="submit" class="hm-signout">Sign out</button>
        </form>
    </div>
</aside>

<nav class="hm-bottom-nav" aria-label="Quick navigation">
    <a href="{{ route('dashboard') }}" @if(request()->routeIs('dashboard')) aria-current="page" @endif><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><use href="#hm-icon-home"/></svg><small>Home</small></a>
    <a href="{{ route('meals.index') }}" @if(request()->routeIs('meals.*')) aria-current="page" @endif><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><use href="#hm-icon-meals"/></svg><small>Meals</small></a>
    <a href="{{ route('bazar.index') }}" @if(request()->routeIs('bazar.*')) aria-current="page" @endif><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><use href="#hm-icon-cart"/></svg><small>Bazar</small></a>
    <a href="{{ route('accounting.index') }}" @if(request()->routeIs('accounting.*')) aria-current="page" @endif><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><use href="#hm-icon-account"/></svg><small>Accounts</small></a>
</nav>
