@extends('layouts.app')
@section('title', 'Reports & Exports')
@section('content')
<main class="dashboard-shell">@include('partials.topbar')
<section class="admin-container">
    <div class="admin-heading">
        <div><p class="eyebrow">ACCOUNTING RECORDS</p><h1>Reports & Exports</h1>
            <p class="muted">The PDF and Excel downloads use exactly the same role-filtered data as this screen.</p>
        </div>
    </div>
    @if($errors->any())<div class="notice error">
        @foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach
    </div>@endif
    <section class="admin-panel">
        <form action="{{ route('reports.index') }}" method="GET">
            <div class="form-grid">
                <div class="form-group">
                    <label for="report-type">Report Type</label>
                    <select id="report-type" name="type">
                        @foreach([
                            'meal'=>'Monthly Meal Settlement',
                            'attendance'=>'Daily Meal Attendance',
                            'bazar'=>'Bazar Register',
                            'deposits'=>'Member Deposits',
                            'bazar_fund'=>'Common Bazar Fund Movement',
                            'house'=>'Private House Statement',
                            'development'=>'Development Fund Ledger',
                            'audit'=>'Admin Audit & Closure Log',
                        ] as $key=>$name)
                            @if(($key !== 'audit' || ($actor->role === 'admin' && $actor->status === 'active'))
                                && (!in_array($key, ['development','bazar_fund'], true) || $actor->status === 'active'))
                                <option value="{{ $key }}" @selected($type === $key)>{{ $name }}</option>
                            @endif
                        @endforeach
                    </select>
                </div>
                <div class="form-group">
                    <label for="report-month">Month</label>
                    <input type="month" id="report-month" name="month" min="2027-01" value="{{ $month }}" required>
                </div>
                @if($actor->role === 'admin' && $actor->status === 'active')
                    <div class="form-group">
                        <label for="member">House Statement Member</label>
                        <select id="member" name="member">
                            @foreach($members as $member)
                                <option value="{{ $member->id }}" @selected((string)request('member',$actor->id) === (string)$member->id)>
                                    {{ $member->name }}
                                </option>
                            @endforeach
                        </select>
                        <p class="form-hint">Used only when Report Type is Private House Statement.</p>
                    </div>
                @endif
            </div>
            <button type="submit" class="btn btn-primary">View Report</button>
        </form>
    </section>

    <section class="admin-panel">
        <div class="account-section-head">
            <div><h2>{{ $title }}</h2><p class="muted text-small">{{ $subtitle }}</p></div>
            <span class="badge-soft">{{ count($rows) }} row(s)</span>
        </div>
        <div class="action-row report-actions">
            <a class="btn btn-outline" href="{{ route('reports.export',array_merge(['format'=>'pdf'],request()->only(['type','month','member']))) }}">Download PDF</a>
            <a class="btn btn-primary" href="{{ route('reports.export',array_merge(['format'=>'xlsx'],request()->only(['type','month','member']))) }}">Download Excel (.xlsx)</a>
        </div>
        <div class="admin-list-wrap">
            <table class="admin-list report-table">
                <thead><tr>@foreach($headers as $heading)<th>{{ $heading }}</th>@endforeach</tr></thead>
                <tbody>
                    @forelse($displayRows as $row)
                        <tr>@foreach($row as $value)<td>{{ $value }}</td>@endforeach</tr>
                    @empty
                        <tr><td colspan="{{ count($headers) }}" class="empty-state">No matching records for this month.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($truncated)<p class="form-hint">Only the first 250 rows are shown here; downloads include up to 5,000 records.</p>@endif
        <p class="form-hint">House statements are always member-private; inactive members can export only their own history. Files are generated on demand without retaining server-side report copies.</p>
    </section>
</section></main>
@endsection
