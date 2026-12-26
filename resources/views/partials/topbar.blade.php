@php
    $navUser = request()->attributes->get('mess_user');
    $navAdmin = $navUser && $navUser->role === 'admin' && $navUser->status === 'active';
@endphp
<header class="topbar">
    <div class="brand-inline"><span class="brand-mini">HM</span><span>Home Mess</span></div>
    <nav class="admin-links" aria-label="Main navigation">
        <a href="{{ route('dashboard') }}" @if(request()->routeIs('dashboard')) aria-current="page" @endif>Dashboard</a>
        <a href="{{ route('meals.index') }}" @if(request()->routeIs('meals.*')) aria-current="page" @endif>Meals</a>
        <a href="{{ route('bazar.index') }}" @if(request()->routeIs('bazar.*')) aria-current="page" @endif>Bazar</a>
        <a href="{{ route('deposits.index') }}" @if(request()->routeIs('deposits.*')) aria-current="page" @endif>Deposits</a>
        <a href="{{ route('house.index') }}" @if(request()->routeIs('house.*')) aria-current="page" @endif>House</a>
        @if($navUser && $navUser->status === 'active')
            <a href="{{ route('fund.index') }}" @if(request()->routeIs('fund.*')) aria-current="page" @endif>Development Fund</a>
        @endif
        <a href="{{ route('accounting.index') }}" @if(request()->routeIs('accounting.*')) aria-current="page" @endif>Accounting</a>
        <a href="{{ route('reports.index') }}" @if(request()->routeIs('reports.*')) aria-current="page" @endif>Reports</a>
        @if($navUser && $navUser->status === 'inactive' && $navUser->settlement_status === 'settled')
            <a href="{{ route('settlement.my-receipt') }}">My Exit Receipt</a>
        @endif
        @if($navAdmin)
            <a href="{{ route('closing.index') }}" @if(request()->routeIs('closing.*')) aria-current="page" @endif>Month Close</a>
            <a href="{{ route('admin.settlements.index') }}" @if(request()->routeIs('admin.settlements.*')) aria-current="page" @endif>Exit Settlement</a>
            <a href="{{ route('admin.members.index') }}" @if(request()->routeIs('admin.members.*')) aria-current="page" @endif>Members</a>
            <a href="{{ route('admin.menus.index') }}" @if(request()->routeIs('admin.menus.*')) aria-current="page" @endif>Menus</a>
        @endif
    </nav>
    <form method="POST" action="{{ route('logout') }}">
        @csrf
        <button type="submit" class="btn btn-outline">Sign out</button>
    </form>
</header>
