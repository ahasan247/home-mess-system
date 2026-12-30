@extends('layouts.app')

@section('title', 'Member Management')

@section('content')
<main class="dashboard-shell">
    @include('admin.partials.topbar')

    <section class="admin-container">
        <div class="admin-heading">
            <div>
                <h1>Members</h1>

            </div>
            <a class="btn btn-primary" href="{{ route('admin.members.create') }}">+ Add Member</a>
        </div>

        @if(session('status'))
            <div class="notice success" role="status">{{ session('status') }}</div>
        @endif

        <section class="admin-panel">
            <form class="admin-search" method="GET" action="{{ route('admin.members.index') }}">
                <label for="search" class="form-hint">Search members</label>
                <input id="search" type="search" name="search" maxlength="80"
                    placeholder="Search by name or username" value="{{ $search }}">
                <button type="submit" class="btn btn-outline">Search</button>
                @if($search !== '')
                    <a href="{{ route('admin.members.index') }}" class="btn btn-outline">Clear</a>
                @endif
            </form>

            <div class="admin-list-wrap">
                <table class="admin-list hm-record-table" role="table">
                    <thead role="rowgroup">
                        <tr role="row">
                            <th role="columnheader" scope="col">Member</th>
                            <th role="columnheader" scope="col">Username</th>
                            <th role="columnheader" scope="col">Status</th>
                            <th role="columnheader" scope="col">Settlement</th>
                            <th role="columnheader" scope="col">Joined</th>
                            <th role="columnheader" scope="col" class="text-right">Action</th>
                        </tr>
                    </thead>
                    <tbody role="rowgroup">
                        @forelse($members as $member)
                            <tr role="row">
                                <td role="cell" data-label="Member" class="hm-cell-primary"><strong>{{ $member->name }}</strong></td>
                                <td role="cell" data-label="Username">{{ $member->username }}</td>
                                <td role="cell" data-label="Status"><span class="badge-soft {{ $member->status }}">{{ ucfirst($member->status) }}</span></td>
                                <td role="cell" data-label="Settlement"><span class="badge-soft">{{ ucwords(str_replace('_', ' ', $member->settlement_status)) }}</span></td>
                                <td role="cell" data-label="Joined">{{ $member->joined_on ?? '—' }}</td>
                                <td role="cell" data-label="Action" class="hm-cell-action hm-cell-wide text-right"><a href="{{ route('admin.members.edit', $member->id) }}">Edit</a></td>
                            </tr>
                        @empty
                            <tr role="row"><td role="cell" colspan="6"><div class="empty-state">No members found. Create your first member.</div></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="pagination-container">@if($members->hasPages())
                <div class="action-row">
                    @if($members->onFirstPage())
                        <span class="btn btn-outline" aria-disabled="true">Previous</span>
                    @else
                        <a class="btn btn-outline" href="{{ $members->previousPageUrl() }}">Previous</a>
                    @endif
                    <span class="text-small">Page {{ $members->currentPage() }} of {{ $members->lastPage() }}</span>
                    @if($members->hasMorePages())
                        <a class="btn btn-outline" href="{{ $members->nextPageUrl() }}">Next</a>
                    @else
                        <span class="btn btn-outline" aria-disabled="true">Next</span>
                    @endif
                </div>
            @endif</div>
        </section>
    </section>
</main>
@endsection
