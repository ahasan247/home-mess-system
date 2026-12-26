@extends('layouts.app')

@section('title', 'Member Management')

@section('content')
<main class="dashboard-shell">
    @include('admin.partials.topbar')

    <section class="admin-container">
        <div class="admin-heading">
            <div>
                <p class="eyebrow">ADMINISTRATION</p>
                <h1>Members</h1>
                <p class="muted">Manage access without deleting historical financial records.</p>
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
                <table class="admin-list">
                    <thead>
                        <tr>
                            <th>Member</th>
                            <th>Username</th>
                            <th>Status</th>
                            <th>Settlement</th>
                            <th>Joined</th>
                            <th class="text-right">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($members as $member)
                            <tr>
                                <td><strong>{{ $member->name }}</strong></td>
                                <td>{{ $member->username }}</td>
                                <td><span class="badge-soft {{ $member->status }}">{{ ucfirst($member->status) }}</span></td>
                                <td><span class="badge-soft">{{ ucwords(str_replace('_', ' ', $member->settlement_status)) }}</span></td>
                                <td>{{ $member->joined_on ?? '—' }}</td>
                                <td class="text-right"><a href="{{ route('admin.members.edit', $member->id) }}">Edit</a></td>
                            </tr>
                        @empty
                            <tr><td colspan="6"><div class="empty-state">No members found. Create your first member.</div></td></tr>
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
