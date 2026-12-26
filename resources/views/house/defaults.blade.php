@extends('layouts.app')
@section('title', 'House Defaults')
@section('content')
<main class="dashboard-shell">@include('partials.topbar')
<section class="admin-container">
    <div class="admin-heading">
        <div><p class="eyebrow">ADMIN — HOUSE BILLING</p><h1>Default Charges</h1>
        <p class="muted">{{ $user->name }} · These values prefill newly generated monthly bills.</p></div>
        <a href="{{ route('house.show',$user->id) }}" class="btn btn-outline">Back</a>
    </div>
    @if($errors->any())<div class="notice error">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
    <form action="{{ route('house.defaults.save',$user->id) }}" method="POST" class="admin-panel">
        @csrf
        <div class="form-grid">
            @foreach($charges as $type)
            <div class="form-group">
                <label for="charge-{{ $type }}">{{ $type === 'other' ? 'Other Charges' : ucwords(str_replace('_',' ',$type)) }} (৳)</label>
                <input id="charge-{{ $type }}" name="charges[{{ $type }}]" type="number" min="0" step="0.01" required
                    value="{{ old('charges.'.$type, $defaults[$type] ?? '0.00') }}">
                @error('charges.'.$type)<p class="field-error">{{ $message }}</p>@enderror
            </div>
            @endforeach
        </div>
        <p class="form-hint">Defaults can be changed later without changing previously posted monthly charge amounts.</p>
        <button type="submit" class="btn btn-primary">Save Default Charges</button>
    </form>
</section></main>
@endsection
