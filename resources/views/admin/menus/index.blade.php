@extends('layouts.app')

@section('title', 'Menu Catalog')

@section('content')
<main class="dashboard-shell">
    @include('admin.partials.topbar')
    <section class="admin-container">
        <div class="admin-heading">
            <div>
                <h1>Menu Catalog</h1>

            </div>
        </div>

        @if(session('status'))
            <div class="notice success" role="status">{{ session('status') }}</div>
        @endif

        <section class="admin-panel">
            <h2>Add Menu</h2>
            @if($errors->any())
                <div class="notice error" role="alert">Please correct the menu fields.</div>
            @endif

            <form method="POST" action="{{ route('admin.menus.store') }}">
                @csrf
                <div class="form-grid">
                    <div class="form-group">
                        <label for="code">Menu Code *</label>
                        <input id="code" type="text" name="code" required maxlength="40"
                            pattern="[a-z][a-z0-9_]{1,39}" placeholder="e.g. beef_special"
                            value="{{ old('code') }}">
                        @error('code') <p class="field-error">{{ $message }}</p> @enderror
                    </div>
                    <div class="form-group">
                        <label for="name">Menu Name *</label>
                        <input id="name" type="text" name="name" required maxlength="100"
                            placeholder="Menu name" value="{{ old('name') }}">
                        @error('name') <p class="field-error">{{ $message }}</p> @enderror
                    </div>
                    <div class="form-group">
                        <label for="weight">Meal Weight *</label>
                        <input id="weight" type="number" name="weight" required
                            min="0.0001" max="999999.9999" step="0.0001"
                            placeholder="e.g. 2.0000" value="{{ old('weight', '1.0000') }}">
                        <p class="form-hint">Guests count as half of the applied menu weight.</p>
                        @error('weight') <p class="field-error">{{ $message }}</p> @enderror
                    </div>
                    <div class="form-group">
                        <label for="is_active">Availability *</label>
                        <select id="is_active" name="is_active">
                            <option value="1" @selected(old('is_active', '1') == '1')>Active</option>
                            <option value="0" @selected(old('is_active') == '0')>Inactive</option>
                        </select>
                        @error('is_active') <p class="field-error">{{ $message }}</p> @enderror
                    </div>
                </div>
                <button class="btn btn-primary" type="submit">+ Add Menu</button>
            </form>
        </section>

        <section class="admin-panel">
            <h2>Available Menu Types</h2>
            <div class="admin-list-wrap">
                <table class="admin-list hm-record-table" role="table">
                    <thead role="rowgroup">
                        <tr role="row"><th role="columnheader" scope="col">Menu</th><th role="columnheader" scope="col">Code</th><th role="columnheader" scope="col">Weight</th><th role="columnheader" scope="col">Guest Weight</th><th role="columnheader" scope="col">Status</th><th role="columnheader" scope="col" class="text-right">Action</th></tr>
                    </thead>
                    <tbody role="rowgroup">
                        @forelse($menus as $menu)
                            <tr role="row">
                                <td role="cell" data-label="Menu" class="hm-cell-primary"><strong>{{ $menu->name }}</strong></td>
                                <td role="cell" data-label="Code" class="text-small">{{ $menu->code }}</td>
                                <td role="cell" data-label="Weight">{{ rtrim(rtrim((string)$menu->weight, '0'), '.') }}</td>
                                <td role="cell" data-label="Guest Weight">{{ rtrim(rtrim(number_format(((float) $menu->weight) / 2, 5, '.', ''), '0'), '.') }}</td>
                                <td role="cell" data-label="Status"><span class="badge-soft {{ $menu->is_active ? 'active' : 'inactive' }}">{{ $menu->is_active ? 'Active' : 'Inactive' }}</span></td>
                                <td role="cell" data-label="Action" class="hm-cell-action hm-cell-wide text-right"><a href="{{ route('admin.menus.edit', $menu->id) }}">Edit</a></td>
                            </tr>
                        @empty
                            <tr role="row"><td role="cell" colspan="6"><div class="empty-state">No menu items available.</div></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <p class="form-hint">Changes to catalog weights never overwrite applied weights in past meal sessions.</p>
        </section>
    </section>
</main>
@endsection
