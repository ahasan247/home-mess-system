@extends('layouts.app')
@section('title', 'Monthly House Bill')
@section('content')
<main class="dashboard-shell">@include('partials.topbar')
<section class="admin-container">
    <div class="admin-heading">
        <div><p class="eyebrow">ADMIN — MONTHLY HOUSE BILL</p>
        <h1>{{ $bill ? 'Edit' : 'Generate' }} House Bill</h1>
        <p class="muted">{{ $user->name }} · {{ \Carbon\CarbonImmutable::parse($month.'-01')->format('F Y') }}</p></div>
        <a href="{{ route('house.show',['member'=>$user->id,'month'=>$month]) }}" class="btn btn-outline">Back</a>
    </div>
    @if($errors->any())<div class="notice error">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
    <form action="{{ route('house.bill.save',$user->id) }}" method="POST" class="admin-panel">
        @csrf
        <input type="hidden" name="month" value="{{ $month }}">
        <div class="form-grid">
            @foreach($charges as $type)
            <div class="form-group">
                <label for="bill-{{ $type }}">{{ ucwords(str_replace('_',' ',$type)) }} (৳)</label>
                <input id="bill-{{ $type }}" name="charges[{{ $type }}]" type="number" min="0" step="0.01" required
                    value="{{ old('charges.'.$type, $amounts[$type] ?? '0.00') }}">
                @error('charges.'.$type)<p class="field-error">{{ $message }}</p>@enderror
            </div>
            @endforeach
        </div>
        <div class="notice">Posting generates House charges only. It does not create a Development Fund receipt. Posted charge changes are blocked after subsequent House payments to protect FIFO allocations.</div>
        <button type="submit" class="btn btn-primary">{{ $bill ? 'Update Posted Bill' : 'Post Monthly Bill' }}</button>
    </form>
</section></main>
@endsection
