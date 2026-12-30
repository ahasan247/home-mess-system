@extends('layouts.app')
@section('title', 'Member Exit Settlements')
@section('content')
<main class="dashboard-shell">@include('partials.topbar')
<section class="admin-container">
    <div class="admin-heading">
        <div><h1>Exit Settlements</h1>
            <p class="muted">Inactive members stay Settlement Pending until explicit cash confirmation.</p></div>
        <a class="btn btn-outline" href="{{ route('admin.members.index') }}">Members</a>
    </div>
    @if(session('status'))<div class="notice success" role="status">{{ session('status') }}</div>@endif
    <section class="admin-panel">
        <div class="admin-list-wrap">
            <table class="admin-list hm-record-table" role="table">
                <thead role="rowgroup"><tr role="row"><th role="columnheader" scope="col">Member</th><th role="columnheader" scope="col">Leaving Date</th><th role="columnheader" scope="col">Status</th><th role="columnheader" scope="col">Latest Settlement</th><th role="columnheader" scope="col" class="text-right">Action</th></tr></thead>
                <tbody role="rowgroup">
                    @forelse($members as $member)
                        @php $latest = $settlements->get($member->id)?->first(); @endphp
                        <tr role="row">
                            <td role="cell" data-label="Member" class="hm-cell-primary"><strong>{{ $member->name }}</strong></td>
                            <td role="cell" data-label="Leaving Date">{{ $member->left_on ?? '—' }}</td>
                            <td role="cell" data-label="Status"><span class="badge-soft {{ $member->settlement_status === 'settled' ? 'active' : 'inactive' }}">{{ ucwords(str_replace('_',' ',$member->settlement_status)) }}</span></td>
                            <td role="cell" data-label="Latest Settlement">{{ $latest ? ucfirst($latest->status) : 'Not prepared' }}</td>
                            <td role="cell" data-label="Action" class="hm-cell-action hm-cell-wide text-right"><a href="{{ route('admin.settlements.member',$member->id) }}">View</a></td>
                        </tr>
                    @empty<tr role="row"><td role="cell" colspan="5" class="empty-state">No inactive members awaiting a final settlement.</td></tr>@endforelse
                </tbody>
            </table>
        </div>
    </section>
</section></main>
@endsection
