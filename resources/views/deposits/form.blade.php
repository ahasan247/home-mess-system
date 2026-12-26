@extends('layouts.app')

@section('title', $deposit ? 'Edit Deposit' : 'Add Manual Deposit')

@section('content')
<main class="dashboard-shell">
    @include('partials.topbar')
    <section class="admin-container">
        <div class="admin-heading">
            <div>
                <p class="eyebrow">ADMIN ONLY</p>
                <h1>{{ $deposit ? 'Edit Deposit #'.$deposit->id : 'Manual Deposit' }}</h1>
                <p class="muted">Record an advance or cash receipt with linked Member Credit.</p>
            </div>
            <a class="btn btn-outline" href="{{ route('deposits.index', ['month' => substr($date, 0, 7)]) }}">Back to Deposits</a>
        </div>

        @if($errors->any())
            <div class="notice error" role="alert">
                <strong>Deposit not saved.</strong>
                @foreach($errors->all() as $error) <p>{{ $error }}</p> @endforeach
            </div>
        @endif

        <section class="admin-panel">
            <form method="POST" action="{{ $deposit ? route('deposits.update', $deposit->id) : route('deposits.store') }}">
                @csrf
                @if($deposit)
                    @method('PUT')
                    <input type="hidden" name="revision" value="{{ $deposit->revision }}">
                @else
                    <input type="hidden" name="request_key" value="{{ old('request_key', $requestKey) }}">
                @endif
                <div class="form-grid">
                    <div class="form-group">
                        <label for="deposit_date">Deposit Date *</label>
                        <input id="deposit_date" name="deposit_date" type="date"
                            min="{{ $deposit ? substr($date, 0, 7).'-01' : '2027-01-01' }}"
                            @if($deposit) max="{{ \Carbon\CarbonImmutable::parse(substr($date, 0, 7).'-01')->endOfMonth()->toDateString() }}" @endif
                            value="{{ old('deposit_date', $date) }}" required>
                        @error('deposit_date') <p class="field-error">{{ $message }}</p> @enderror
                    </div>
                    <div class="form-group">
                        <label for="amount">Amount (৳) *</label>
                        <input id="amount" name="amount" type="number" step="0.01" min="0.01"
                            value="{{ old('amount', $deposit->amount ?? '') }}" required placeholder="e.g. 1500.00">
                        @error('amount') <p class="field-error">{{ $message }}</p> @enderror
                    </div>
                    <div class="form-group">
                        <label for="member_id">Member Receiving Credit *</label>
                        <select id="member_id" name="member_id" required>
                            <option value="">Select member</option>
                            @foreach($members as $member)
                                <option value="{{ $member->id }}"
                                    @selected((string)old('member_id', $deposit->member_id ?? '') === (string)$member->id)>
                                    {{ $member->name }}{{ $member->status === 'inactive' ? ' (Inactive)' : '' }}
                                </option>
                            @endforeach
                        </select>
                        @error('member_id') <p class="field-error">{{ $message }}</p> @enderror
                    </div>
                    <div class="form-group">
                        <label for="deposit_type">Deposit Type *</label>
                        <select id="deposit_type" name="deposit_type" required>
                            <option value="member_advance" @selected(old('deposit_type', $deposit->deposit_type ?? '') === 'member_advance')>Member Advance (to another shopper)</option>
                            <option value="common_fund" @selected(old('deposit_type', $deposit->deposit_type ?? 'common_fund') === 'common_fund')>Common Bazar Fund</option>
                        </select>
                        @error('deposit_type') <p class="field-error">{{ $message }}</p> @enderror
                    </div>
                    <div class="form-group form-full">
                        <label for="remarks">Remarks / Explanation</label>
                        <textarea id="remarks" name="remarks" rows="3" maxlength="500"
                            placeholder="Advance purpose, method or cash receipt details">{{ old('remarks', $deposit->remarks ?? '') }}</textarea>
                        @error('remarks') <p class="field-error">{{ $message }}</p> @enderror
                    </div>
                </div>
                <div class="notice success">
                    <strong>Posting rules:</strong> Member Advance credits the selected member only; physical cash holder is not tracked.
                    Common Fund Deposit credits the member and adds cash to the single fund ledger. Existing negative fund balance offsets automatically.
                </div>
                @if($deposit)
                    <p class="form-hint">Changes reverse previous postings and write a new revision. The original accounting month stays fixed.</p>
                @endif
                <div class="action-row">
                    <button class="btn btn-primary" type="submit">{{ $deposit ? 'Save Deposit Changes' : 'Save Manual Deposit' }}</button>
                    <a class="btn btn-outline" href="{{ route('deposits.index', ['month' => substr($date, 0, 7)]) }}">Cancel</a>
                </div>
            </form>
        </section>
    </section>
</main>
@endsection
