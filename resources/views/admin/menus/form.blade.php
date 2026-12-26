@extends('layouts.app')

@section('title', 'Edit Menu')

@section('content')
<main class="dashboard-shell">
    @include('admin.partials.topbar')
    <section class="admin-container">
        <div class="admin-heading">
            <div>
                <p class="eyebrow">MENU CATALOG</p>
                <h1>Edit {{ $menu->name }}</h1>
                <p class="muted">Changes apply to future menu selections. Historical session weights stay unchanged.</p>
            </div>
            <a class="btn btn-outline" href="{{ route('admin.menus.index') }}">Back to Menus</a>
        </div>

        <form class="admin-panel" method="POST" action="{{ route('admin.menus.update', $menu->id) }}">
            @csrf
            @method('PUT')
            @if($errors->any())
                <div class="notice error" role="alert">Please correct the highlighted fields.</div>
            @endif

            <div class="form-grid">
                <div class="form-group">
                    <label for="code">Menu Code (fixed)</label>
                    <input id="code" value="{{ $menu->code }}" disabled>
                    <p class="form-hint">The permanent code preserves stable identification.</p>
                </div>
                <div class="form-group">
                    <label for="name">Menu Name *</label>
                    <input id="name" type="text" name="name" maxlength="100" required
                        value="{{ old('name', $menu->name) }}">
                    @error('name') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div class="form-group">
                    <label for="weight">Menu Weight *</label>
                    <input id="weight" type="number" name="weight" required
                        min="0.0001" max="999999.9999" step="0.0001"
                        value="{{ old('weight', $menu->weight) }}">
                    @error('weight') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div class="form-group">
                    <label for="is_active">Availability *</label>
                    <select id="is_active" name="is_active">
                        <option value="1" @selected(old('is_active', (string)$menu->is_active) == '1')>Active</option>
                        <option value="0" @selected(old('is_active', (string)$menu->is_active) == '0')>Inactive</option>
                    </select>
                    @error('is_active') <p class="field-error">{{ $message }}</p> @enderror
                </div>
            </div>

            <div class="action-row">
                <button class="btn btn-primary" type="submit">Save Menu Changes</button>
                <a class="btn btn-outline" href="{{ route('admin.menus.index') }}">Cancel</a>
            </div>
        </form>
    </section>
</main>
@endsection
