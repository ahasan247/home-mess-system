@extends('layouts.app')
@section('title', 'January House Opening')
@section('content')
<main class="dashboard-shell">@include('partials.topbar')
<section class="admin-container">
    <div class="admin-heading">
        <div><p class="eyebrow">JANUARY 2027 CUTOVER</p><h1>Opening House Due</h1>
        <p class="muted">{{ $user->name }} · Carry actual 31 Dec 2026 balances without creating new charges.</p></div>
        <a href="{{ route('house.show',['member'=>$user->id,'month'=>'2027-01']) }}" class="btn btn-outline">Back</a>
    </div>
    @if($errors->any())<div class="notice error">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
    <form class="admin-panel" method="POST" action="{{ route('house.opening.save',$user->id) }}">
        @csrf
        <div class="form-group"><label for="house_due">Signed House Due (৳)</label>
            <input id="house_due" type="text" inputmode="decimal" name="house_due" required
                value="{{ old('house_due',$existing->house_due ?? '0.00') }}"
                pattern="-?(0|[1-9][0-9]{0,13})(\.[0-9]{1,2})?" placeholder="e.g. 800.00 or -200.00">
            <p class="form-hint">Positive = unpaid due. Negative = member advance. This is separate from Meal Balance.</p>
        </div>
        <div class="form-group"><label for="fee_claims">Unpaid Historical Development Fees</label>
            <textarea id="fee_claims" name="fee_claims" rows="5" placeholder="2026-11 100.00&#10;2026-12 100.00">{{ old('fee_claims',$feeText) }}</textarea>
            <p class="form-hint">One month and amount per line. Older claims are allocated first when payment arrives. Sum cannot exceed positive House Due. Remaining due becomes an opening Other claim.</p>
        </div>
        <div class="form-group"><label for="evidence">Verified December Closing Evidence *</label>
            <textarea id="evidence" name="evidence" maxlength="500" rows="2" required
                placeholder="e.g. Signed December 2026 house sheet">{{ old('evidence') }}</textarea></div>
        <div class="notice">This entry does not create a cash receipt, a fresh House charge, or a Development Fund collection. Opening Meal balances remain untouched.</div>
        <button type="submit" class="btn btn-primary">Save January House Opening</button>
    </form>
</section></main>
@endsection
