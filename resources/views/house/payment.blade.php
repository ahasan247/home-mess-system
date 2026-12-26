@extends('layouts.app')
@section('title', 'Receive House Payment')
@section('content')
<main class="dashboard-shell">@include('partials.topbar')
<section class="admin-container">
    <div class="admin-heading">
        <div><p class="eyebrow">ADMIN — PAYMENT RECEIPT</p><h1>Receive House Payment</h1>
        <p class="muted">{{ $user->name }} · Current signed House Due: {{ \App\Helpers\MessHelper::formatMoney($balance['closing']) }}</p></div>
        <a href="{{ route('house.show',['member'=>$user->id,'month'=>$month]) }}" class="btn btn-outline">Back</a>
    </div>
    @if($errors->any())<div class="notice error">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
    <form action="{{ route('house.payment.save',$user->id) }}" method="POST" class="admin-panel">
        @csrf<input type="hidden" name="request_key" value="{{ old('request_key',$requestKey) }}">
        <div class="form-grid">
            <div class="form-group"><label for="payment_date">Payment Date *</label>
                <input id="payment_date" name="payment_date" type="date" min="2027-01-01" required
                    value="{{ old('payment_date',$date) }}"></div>
            <div class="form-group"><label for="amount">Received Amount (৳) *</label>
                <input id="amount" name="amount" type="number" min="0.01" step="0.01" required
                    value="{{ old('amount') }}" placeholder="e.g. 2500.00"></div>
            <div class="form-group"><label for="payment_method">Payment Method *</label>
                <select id="payment_method" name="payment_method">
                    @foreach(['cash'=>'Cash','bank'=>'Bank','mobile_banking'=>'Mobile Banking','other'=>'Other'] as $value=>$label)
                        <option value="{{ $value }}" @selected(old('payment_method','cash') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="form-group form-full"><label for="remarks">Receipt Notes</label>
                <textarea id="remarks" name="remarks" maxlength="500" rows="3">{{ old('remarks') }}</textarea></div>
        </div>
        <div class="notice success">Allocation runs automatically: oldest Development Fee → newest Development Fee → oldest other House dues. Only allocated Development Fee increases Development Fund. Extra cash becomes signed advance.</div>
        <button type="submit" class="btn btn-primary">Record Payment & Allocate</button>
    </form>
</section></main>
@endsection
