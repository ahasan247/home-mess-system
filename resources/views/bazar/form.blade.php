@extends('layouts.app')

@section('title', $entry ? 'Edit Bazar' : 'Add Bazar')

@section('content')
<main class="dashboard-shell">
    @include('partials.topbar')
    <section class="admin-container">
        <div class="admin-heading">
            <div>
                <h1>{{ $entry ? 'Edit Bazar #'.$entry->id : 'Add Bazar' }}</h1>
                <p class="muted">Shopper: {{ $entry ? $entry->shopper_name : request()->attributes->get('mess_user')->name }}. This cannot be changed after creation.</p>
            </div>
            <a class="btn btn-outline" href="{{ route('bazar.index', ['month' => substr($date, 0, 7)]) }}">Back to Bazar</a>
        </div>

        @if($errors->any())
            <div class="notice error" role="alert">
                <strong>Cannot save this Bazar.</strong>
                @foreach($errors->all() as $error) <p>{{ $error }}</p> @endforeach
            </div>
        @endif

        <section class="admin-panel">
            <form method="POST" action="{{ $entry ? route('bazar.update', $entry->id) : route('bazar.store') }}">
                @csrf
                @if($entry)
                    @method('PUT')
                    <input type="hidden" name="revision" value="{{ $entry->revision }}">
                @else
                    <input type="hidden" name="request_key" value="{{ old('request_key', $requestKey) }}">
                @endif
                <div class="form-grid">
                    <div class="form-group">
                        <label for="bazar_date">Bazar Date *</label>
                        <input id="bazar_date" name="bazar_date" type="date" min="{{ $entry ? max('2026-12-31', substr($date, 0, 7).'-01') : '2026-12-31' }}"
                            @if($entry) max="{{ \Carbon\CarbonImmutable::parse(substr($date, 0, 7).'-01')->endOfMonth()->toDateString() }}" @endif
                            value="{{ old('bazar_date', $date) }}" required>
                        @error('bazar_date') <p class="field-error">{{ $message }}</p> @enderror
                    </div>
                    <div class="form-group">
                        <label for="amount">Total Bazar Amount (৳) *</label>
                        <input id="amount" name="amount" type="number" min="0.01" step="0.01"
                            value="{{ old('amount', $entry->amount ?? '') }}" required placeholder="e.g. 450.50">
                        @error('amount') <p class="field-error">{{ $message }}</p> @enderror
                    </div>
                    <div class="form-group">
                        <label for="funding_source">Paid With *</label>
                        <select id="funding_source" name="funding_source" required data-funding-source>
                            <option value="member" @selected(old('funding_source', $entry->funding_source ?? 'member') === 'member')>Member's Own Money</option>
                            @if($canUseFund)
                                <option value="fund" @selected(old('funding_source', $entry->funding_source ?? '') === 'fund')>Common Bazar Fund</option>
                            @endif
                        </select>
                        @error('funding_source') <p class="field-error">{{ $message }}</p> @enderror
                    </div>
                    <div class="form-group" data-payer-field>
                        <label for="payer_member_id">Who Paid With Own Money? *</label>
                        <select id="payer_member_id" name="payer_member_id">
                            <option value="">Select paying member</option>
                            @foreach($members as $member)
                                <option value="{{ $member->id }}"
                                    @selected((string)old('payer_member_id', $entry->payer_member_id ?? request()->attributes->get('mess_user')->id) === (string)$member->id)>
                                    {{ $member->name }}{{ ($member->status ?? 'active') === 'inactive' ? ' (Inactive)' : '' }}
                                </option>
                            @endforeach
                        </select>
                        <p class="form-hint">This member receives an automatic Meal Deposit Credit. No prior deposit required.</p>
                        @error('payer_member_id') <p class="field-error">{{ $message }}</p> @enderror
                    </div>
                    <div class="form-group form-full">
                        <label for="remarks">Items / Remarks</label>
                        <textarea id="remarks" name="remarks" maxlength="500" rows="3" placeholder="e.g. rice, chicken, vegetables">{{ old('remarks', $entry->remarks ?? '') }}</textarea>
                        @error('remarks') <p class="field-error">{{ $message }}</p> @enderror
                    </div>
                </div>

                <div class="notice success" data-funding-hint>Member-funded Bazar credits the selected payer exactly once. Fund-funded Bazar reduces Common Bazar Fund, with no duplicate Member Credit.</div>
                @if($entry)
                    <p class="form-hint">Editing reverses the existing financial posting and creates the corrected posting. The shopper and accounting month remain unchanged.</p>
                @endif
                <div class="action-row">
                    <button type="submit" class="btn btn-primary">{{ $entry ? 'Save Bazar Changes' : 'Save Bazar Entry' }}</button>
                    <a class="btn btn-outline" href="{{ route('bazar.index', ['month' => substr($date, 0, 7)]) }}">Cancel</a>
                </div>
            </form>
        </section>
    </section>
</main>
@endsection

@section('scripts')
<script src="{{ asset('assets/js/bazar.js') }}" defer></script>
@endsection
