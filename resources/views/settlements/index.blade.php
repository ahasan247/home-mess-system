@extends('layouts.app')
@section('title', 'Member Exit Settlements')
@section('content')
<main class="dashboard-shell">@include('partials.topbar')
<section class="admin-container">
    <div class="admin-heading">
        <div><p class="eyebrow">ADMIN — MEMBER LIFECYCLE</p><h1>Exit Settlements</h1>
            <p class="muted">Inactive members stay Settlement Pending until explicit cash confirmation.</p></div>
        <a class="btn btn-outline" href="{{ route('admin.members.index') }}">Members</a>
    </div>
    @if(session('status'))<div class="notice success" role="status">{{ session('status') }}</div>@endif
    <section class="admin-panel">
        <div class="admin-list-wrap">
            <table class="admin-list">
                <thead><tr><th>Member</th><th>Leaving Date</th><th>Status</th><th>Latest Settlement</th><th class="text-right">Action</th></tr></thead>
                <tbody>
                    @forelse($members as $member)
                        @php $latest = $settlements->get($member->id)?->first(); @endphp
                        <tr>
                            <td><strong>{{ $member->name }}</strong></td>
                            <td>{{ $member->left_on ?? '—' }}</td>
                            <td><span class="badge-soft {{ $member->settlement_status === 'settled' ? 'active' : 'inactive' }}">{{ ucwords(str_replace('_',' ',$member->settlement_status)) }}</span></td>
                            <td>{{ $latest ? ucfirst($latest->status) : 'Not prepared' }}</td>
                            <td class="text-right"><a href="{{ route('admin.settlements.member',$member->id) }}">View</a></td>
                        </tr>
                    @empty<tr><td colspan="5" class="empty-state">No inactive members awaiting a final settlement.</td></tr>@endforelse
                </tbody>
            </table>
        </div>
    </section>
</section></main>
@endsection
