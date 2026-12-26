@extends('layouts.app')

@section('title', 'Sign in')

@section('content')
<main class="auth-shell">
    <div class="auth-panel">
        <div class="brand-symbol" aria-hidden="true">HM</div>
        <p class="eyebrow">HOME MESS SYSTEM</p>
        <h1>Welcome back</h1>
        <p class="muted auth-subtitle">Sign in to manage your daily meals and shared expenses.</p>

        @if (session('status'))
            <div class="notice success" role="status">{{ session('status') }}</div>
        @endif

        <form method="POST" action="{{ route('login.attempt') }}">
            @csrf
            <div class="form-group">
                <label for="username">Username</label>
                <input id="username" name="username" type="text" value="{{ old('username') }}"
                    autocomplete="username" maxlength="80" required autofocus
                    aria-invalid="{{ $errors->has('username') ? 'true' : 'false' }}">
                @error('username')
                    <p class="field-error" role="alert">{{ $message }}</p>
                @enderror
            </div>

            <div class="form-group">
                <label for="password">Password</label>
                <input id="password" name="password" type="password"
                    autocomplete="current-password" required maxlength="256"
                    aria-invalid="{{ $errors->has('password') ? 'true' : 'false' }}">
                @error('password')
                    <p class="field-error" role="alert">{{ $message }}</p>
                @enderror
            </div>

            <button type="submit" class="btn btn-primary btn-wide">Sign in</button>
        </form>

        <p class="auth-footnote">Access is managed by the Mess Administrator.</p>
    </div>
    <p class="auth-footer">Simple records. Clear balances. Shared accountability.</p>
</main>
@endsection
