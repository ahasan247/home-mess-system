@extends('layouts.app')

@section('title', $member ? 'Edit Member' : 'Add Member')

@section('content')
<main class="dashboard-shell">
    @include('admin.partials.topbar')

    <section class="admin-container">
        <div class="admin-heading">
            <div>
                <p class="eyebrow">MEMBER MANAGEMENT</p>
                <h1>{{ $member ? 'Edit Member' : 'Add Member' }}</h1>
                <p class="muted">{{ $member ? 'Update access, identity or password.' : 'Create an active member with zero opening balances.' }}</p>
            </div>
            <a class="btn btn-outline" href="{{ route('admin.members.index') }}">Back to Members</a>
        </div>

        <form class="admin-panel" method="POST"
            action="{{ $member ? route('admin.members.update', $member->id) : route('admin.members.store') }}">
            @csrf
            @if($member) @method('PUT') @endif

            @if($errors->any())
                <div class="notice error" role="alert">Please correct the highlighted fields.</div>
            @endif

            <div class="form-grid">
                <div class="form-group">
                    <label for="name">Full Name *</label>
                    <input id="name" type="text" name="name" maxlength="120" required
                        value="{{ old('name', $member->name ?? '') }}" autocomplete="name">
                    @error('name') <p class="field-error">{{ $message }}</p> @enderror
                </div>

                <div class="form-group">
                    <label for="username">Username *</label>
                    <input id="username" type="text" name="username" maxlength="80" required
                        pattern="[a-zA-Z0-9._-]{3,80}" autocomplete="off"
                        value="{{ old('username', $member->username ?? '') }}">
                    <p class="form-hint">3–80 letters, numbers, dot, underscore or dash.</p>
                    @error('username') <p class="field-error">{{ $message }}</p> @enderror
                </div>

                <div class="form-group">
                    <label for="password">{{ $member ? 'New Password (optional)' : 'Password *' }}</label>
                    <input id="password" type="password" name="password" autocomplete="new-password"
                        {{ $member ? '' : 'required' }}>
                    <p class="form-hint">{{ $member ? 'Leave blank to keep existing password.' : 'Use a unique password. Passwords are hashed before storage.' }}</p>
                    @error('password') <p class="field-error">{{ $message }}</p> @enderror
                </div>

                <div class="form-group">
                    <label for="password_confirmation">Confirm Password {{ $member ? '' : '*' }}</label>
                    <input id="password_confirmation" type="password" name="password_confirmation"
                        autocomplete="new-password" {{ $member ? '' : 'required' }}>
                </div>

                <div class="form-group">
                    <label for="joined_on">Joining Date</label>
                    <input id="joined_on" type="date" name="joined_on"
                        value="{{ old('joined_on', $member->joined_on ?? now()->toDateString()) }}">
                    @error('joined_on') <p class="field-error">{{ $message }}</p> @enderror
                </div>

                @if($member)
                    <div class="form-group">
                        <label for="status">Membership Status *</label>
                        <select id="status" name="status" required>
                            <option value="active" @selected(old('status', $member->status) === 'active')>Active</option>
                            <option value="inactive" @selected(old('status', $member->status) === 'inactive')>Inactive / Leaving</option>
                        </select>
                        <p class="form-hint">Leaving members remain read-only with settlement pending.</p>
                        @error('status') <p class="field-error">{{ $message }}</p> @enderror
                    </div>

                    <div class="form-group">
                        <label for="left_on">Leaving Date (if inactive)</label>
                        <input id="left_on" type="date" name="left_on"
                            value="{{ old('left_on', $member->left_on ?? '') }}">
                        @error('left_on') <p class="field-error">{{ $message }}</p> @enderror
                    </div>

                    <div class="form-group">
                        <label for="status_reason">Reason for status change</label>
                        <input id="status_reason" name="status_reason" type="text"
                            maxlength="500" value="{{ old('status_reason') }}"
                            placeholder="Required if changing active/inactive">
                        @error('status_reason') <p class="field-error">{{ $message }}</p> @enderror
                    </div>
                @endif
            </div>

            <div class="action-row">
                <button class="btn btn-primary" type="submit">{{ $member ? 'Save Member Changes' : 'Create Member' }}</button>
                <a class="btn btn-outline" href="{{ route('admin.members.index') }}">Cancel</a>
            </div>
            <p class="form-hint" style="margin-top:16px">Financial balances, meal history and audit records are never deleted on status changes.</p>
        </form>
    </section>
</main>
@endsection
