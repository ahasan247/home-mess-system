@extends('layouts.app')
@section('title', $record ? 'Edit Fund Expense' : 'Add Fund Expense')
@section('content')
<main class="dashboard-shell">@include('partials.topbar')
<section class="admin-container">
    <div class="admin-heading">
        <div><p class="eyebrow">ADMIN — DEVELOPMENT FUND</p>
            <h1>{{ $record ? 'Edit Expense' : 'Record Fund Expense' }}</h1>
            <p class="muted">Expenses reduce the single Development Fund and may make it negative.</p></div>
        <a class="btn btn-outline" href="{{ route('fund.index',['month'=>substr($date,0,7)]) }}">Back</a>
    </div>
    @if($errors->any())<div class="notice error">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
    <form action="{{ $record ? route('fund.expense.update',$record->id) : route('fund.expense.save') }}" method="POST" class="admin-panel">
        @csrf
        @if($record)
            @method('PUT')
            <input type="hidden" name="expected_amount" value="{{ $record->amount }}">
        @else
            <input type="hidden" name="request_key" value="{{ old('request_key',$requestKey) }}">
        @endif
        <div class="form-grid">
            <div class="form-group"><label for="expense_date">Expense Date *</label>
                <input id="expense_date" name="expense_date" type="date" required
                    min="{{ $record ? substr($date,0,7).'-01' : '2027-01-01' }}"
                    @if($record)max="{{ \Carbon\CarbonImmutable::parse(substr($date,0,7).'-01')->endOfMonth()->toDateString() }}"@endif
                    value="{{ old('expense_date',$date) }}"></div>
            <div class="form-group"><label for="amount">Amount (৳) *</label>
                <input id="amount" name="amount" type="number" min="0.01" step="0.01" required
                    value="{{ old('amount',$record->amount ?? '') }}"></div>
            <div class="form-group form-full"><label for="purpose">Purpose *</label>
                <textarea name="purpose" id="purpose" maxlength="500" rows="3" required
                    placeholder="Describe the development-related expense">{{ old('purpose',$record->purpose ?? '') }}</textarea></div>
        </div>
        <div class="notice">No Expense entry is hard-deleted. Edits and cancellations use signed reversal ledger entries with audit history. Closed months cannot be edited.</div>
        <button type="submit" class="btn btn-primary">{{ $record ? 'Save Corrected Expense' : 'Record Development Expense' }}</button>
    </form>
</section></main>
@endsection
