<header class="topbar">
    <div class="brand-inline">
        <span class="brand-mini">HM</span>
        <span>Home Mess</span>
    </div>
    <nav class="admin-links" aria-label="Admin navigation">
        <a href="{{ route('dashboard') }}" @if(request()->routeIs('dashboard')) aria-current="page" @endif>Dashboard</a>
        <a href="{{ route('admin.members.index') }}" @if(request()->routeIs('admin.members.*')) aria-current="page" @endif>Members</a>
        <a href="{{ route('admin.menus.index') }}" @if(request()->routeIs('admin.menus.*')) aria-current="page" @endif>Menus</a>
    </nav>
    <form method="POST" action="{{ route('logout') }}">
        @csrf
        <button type="submit" class="btn btn-outline">Sign out</button>
    </form>
</header>
