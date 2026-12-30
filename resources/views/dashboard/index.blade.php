@extends('layouts.app')

@section('title', 'Dashboard')

@section('content')
@php
    $money = fn ($amount) => \App\Helpers\MessHelper::formatMoney((string) $amount);
    $isAdmin = $user->role === 'admin' && $user->status === 'active';
    $isManager = $user->status === 'active' && $manager && (int) $manager->id === (int) $user->id;
    $mealCents = $meal ? \App\Helpers\MessHelper::signedMoneyToCents($meal['closing']) : null;
    $houseCents = \App\Helpers\MessHelper::signedMoneyToCents($house['closing']);
    $billTone = match ($billStatus) {
        'Paid' => 'good', 'Partial Paid' => 'warn', 'Unpaid' => 'bad', default => 'neutral',
    };
@endphp
<main class="dashboard-shell">
    @include('partials.topbar')

    <section class="dashboard-main hm-dashboard">
        <div class="dashboard-heading hm-dashboard-heading">
            <div>
                <h1>Hello, {{ $user->name }}</h1>
                <p class="hm-dashboard-period">{{ $monthLabel }} · {{ $periodStatus === 'not_started' ? 'Not started' : ucfirst($periodStatus) }}</p>
            </div>
            <span class="status-pill {{ $user->status === 'active' ? 'active' : 'inactive' }}">
                {{ $isAdmin ? 'Admin' : ($isManager ? 'Manager' : ucfirst($user->status)) }}
            </span>
        </div>

        @if(session('status'))<div class="notice success" role="status">{{ session('status') }}</div>@endif
        @if($errors->any())
            <div class="notice error" role="alert">{{ $errors->first() }}</div>
        @endif
        @if ($user->status === 'inactive')
            <div class="notice">Read-only account.</div>
        @endif

        <section class="hm-finance-grid" aria-label="Monthly financial summary">
            <a class="hm-finance-card hm-meal-balance" href="{{ route('accounting.index', ['month' => $month]) }}">
                <div class="hm-finance-top">
                    <span class="hm-finance-icon"><svg viewBox="0 0 24 24" aria-hidden="true"><use href="#hm-icon-wallet"/></svg></span>
                    <span class="hm-finance-label">Meal Balance</span>
                    <span class="hm-finance-arrow" aria-hidden="true">›</span>
                </div>
                <strong class="hm-finance-value">{{ $mealCents !== null ? $money($meal['closing']) : '—' }}</strong>
                <span class="hm-finance-note">
                    {{ $mealCents === null ? 'No account for this month' : ($mealCents < 0 ? 'Amount due' : ($mealCents > 0 ? 'Available credit' : 'Balanced')) }}
                    @if($mealProvisional && $mealCents !== null)<span class="hm-provisional"> · Provisional</span>@endif
                </span>
                @if($meal)
                    <div class="hm-finance-breakdown">
                        <span>Meal cost <strong>{{ $money($meal['cost']) }}</strong></span>
                        <span>Credits <strong>{{ $money($meal['credits']) }}</strong></span>
                    </div>
                @endif
            </a>

            <a class="hm-finance-card" href="{{ route('accounting.index', ['month' => $month]) }}">
                <div class="hm-finance-top">
                    <span class="hm-finance-icon hm-rate-icon"><svg viewBox="0 0 24 24" aria-hidden="true"><use href="#hm-icon-meals"/></svg></span>
                    <span class="hm-finance-label">Meal Rate</span>
                    <span class="hm-finance-arrow" aria-hidden="true">›</span>
                </div>
                <strong class="hm-finance-value">{{ $mealRate !== null ? '৳'.number_format((float) $mealRate, 2) : '—' }}</strong>
                <span class="hm-finance-note">{{ $mealRate !== null ? 'Per weighted unit' : 'No meal units yet' }}</span>
                @if($meal)<div class="hm-finance-footer">Your units <strong>{{ rtrim(rtrim($meal['units'], '0'), '.') ?: '0' }}</strong></div>@endif
            </a>

            <a class="hm-finance-card" href="{{ route('house.show', ['member' => $user->id, 'month' => $month]) }}">
                <div class="hm-finance-top">
                    <span class="hm-finance-icon hm-house-icon"><svg viewBox="0 0 24 24" aria-hidden="true"><use href="#hm-icon-house"/></svg></span>
                    <span class="hm-finance-label">House Bill</span>
                    <span class="hm-finance-arrow" aria-hidden="true">›</span>
                </div>
                <strong class="hm-finance-value">{{ $billStatus !== 'Not generated' ? $money($house['charges']) : '—' }}</strong>
                <span class="hm-bill-status {{ $billTone }}">{{ $billStatus }}</span>
                @if($billStatus !== 'Not generated')
                    <div class="hm-finance-breakdown hm-house-breakdown">
                        <span>Paid <strong>{{ $money($housePaid) }}</strong></span>
                        <span>Unpaid <strong>{{ $money($houseBillDue) }}</strong></span>
                    </div>
                @endif
                <div class="hm-finance-footer">{{ $houseCents < 0 ? 'Total advance' : 'Total due' }} <strong>{{ $money(\App\Helpers\MessHelper::centsToMoney(abs($houseCents))) }}</strong></div>
            </a>
        </section>

        <section class="hm-manager-card" aria-label="Mess manager">
            <div class="hm-manager-info">
                <span class="hm-manager-icon"><svg viewBox="0 0 24 24" aria-hidden="true"><use href="#hm-icon-users"/></svg></span>
                <div>
                    <span class="hm-finance-label">Mess Manager</span>
                    <h2>{{ $isManager ? 'You' : ($manager?->name ?? 'Vacant') }}</h2>
                </div>
            </div>
            @if($isManager)
                <details class="hm-manager-handover" @if($errors->has('member_id')) open @endif>
                    <summary class="btn btn-outline">Handover</summary>
                    @if($managerCandidates->isNotEmpty())
                        <form method="POST" action="{{ route('manager.handover') }}" class="hm-manager-confirm">
                            @csrf
                            <label for="manager-member">Handover to</label>
                            <select name="member_id" id="manager-member" required>
                                <option value="">Select a member</option>
                                @foreach($managerCandidates as $candidate)
                                    <option value="{{ $candidate->id }}" @selected((string) old('member_id') === (string) $candidate->id)>{{ $candidate->name }}</option>
                                @endforeach
                            </select>
                            <button class="btn btn-primary" type="submit">Confirm Handover</button>
                        </form>
                    @else
                        <p class="hm-manager-empty">No other active member.</p>
                    @endif
                </details>
            @elseif($user->status === 'active')
                <form method="POST" action="{{ route('manager.claim') }}" class="hm-manager-action">
                    @csrf
                    <button type="submit" class="btn btn-primary">BE The Manager</button>
                </form>
            @endif
        </section>

        <section class="workspace-card hm-dashboard-workspace">
            <h2>Quick access</h2>
            <div class="module-grid">
                <a class="module-tile module-link" href="{{ route('meals.index') }}"><span class="module-icon"><svg viewBox="0 0 24 24" aria-hidden="true"><use href="#hm-icon-meals"/></svg></span><strong>Meals</strong></a>
                <a class="module-tile module-link" href="{{ route('bazar.index') }}"><span class="module-icon"><svg viewBox="0 0 24 24" aria-hidden="true"><use href="#hm-icon-cart"/></svg></span><strong>Bazar</strong></a>
                <a class="module-tile module-link" href="{{ route('deposits.index') }}"><span class="module-icon"><svg viewBox="0 0 24 24" aria-hidden="true"><use href="#hm-icon-wallet"/></svg></span><strong>Deposits</strong></a>
                <a class="module-tile module-link" href="{{ route('accounting.index', ['month' => $month]) }}"><span class="module-icon"><svg viewBox="0 0 24 24" aria-hidden="true"><use href="#hm-icon-account"/></svg></span><strong>Accounting</strong></a>
                <a class="module-tile module-link" href="{{ route('house.index', ['month' => $month]) }}"><span class="module-icon"><svg viewBox="0 0 24 24" aria-hidden="true"><use href="#hm-icon-house"/></svg></span><strong>House Bills</strong></a>
                @if($user->status === 'active')
                    <a class="module-tile module-link" href="{{ route('fund.index') }}"><span class="module-icon"><svg viewBox="0 0 24 24" aria-hidden="true"><use href="#hm-icon-fund"/></svg></span><strong>Development Fund</strong></a>
                @endif
                <a class="module-tile module-link" href="{{ route('reports.index', ['month' => $month]) }}"><span class="module-icon"><svg viewBox="0 0 24 24" aria-hidden="true"><use href="#hm-icon-reports"/></svg></span><strong>Monthly Reports</strong></a>
                @if($user->status === 'inactive' && $user->settlement_status === 'settled')
                    <a class="module-tile module-link" href="{{ route('settlement.my-receipt') }}"><span class="module-icon"><svg viewBox="0 0 24 24" aria-hidden="true"><use href="#hm-icon-reports"/></svg></span><strong>Final Receipt</strong></a>
                @endif
            </div>
        </section>
        <div data-install-target></div>
    </section>
</main>
@endsection
