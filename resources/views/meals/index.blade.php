@extends('layouts.app')

@section('title', 'Daily Meals')

@section('content')
<main class="dashboard-shell">
    @include('partials.topbar')

    <section class="admin-container">
        <div class="admin-heading meal-top">
            <div>
                <h1>Daily Meals</h1>
                <p class="muted">
                    {{ \Carbon\CarbonImmutable::parse($date)->format('D, d M Y') }}

                </p>
            </div>
            <span class="badge-soft {{ $period && $period->status === 'closed' ? 'inactive' : 'active' }}">
                {{ $period ? ucfirst($period->status) : 'Not Started' }}
            </span>
        </div>

        @if(session('status'))
            <div class="notice success" role="status">{{ session('status') }}</div>
        @endif

        @if($errors->any())
            <div class="notice error" role="alert">
                <strong>Changes were not saved.</strong>
                <ul style="margin:7px 0 0;padding-left:18px">
                    @foreach($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        @if($readOnly)
            <div class="notice">Your account is inactive. Only your own historical meals are available, in read-only mode.</div>
        @elseif(!$canEdit)
            <div class="notice">{{ $date === '2026-12-31' ? 'December 31 is locked. Admin must complete the historical opening setup or reopen January.' : 'This month is closed. Admin must reopen it before changing meals.' }}</div>
        @endif

        <section class="admin-panel">
            <form method="GET" action="{{ route('meals.index') }}" class="meal-date-toolbar" aria-label="Select meal date">
                @if($prevDate)
                    <a class="btn btn-outline meal-date-nav" href="{{ route('meals.index', ['date' => $prevDate]) }}" aria-label="Previous day">‹</a>
                @else
                    <span class="meal-date-nav is-disabled" aria-hidden="true">‹</span>
                @endif
                <div class="date-input">
                    <label class="visually-hidden" for="meal-date">Select Date</label>
                    <input type="date" id="meal-date" name="date" min="2026-12-31" value="{{ $date }}" aria-label="Meal date" required>
                </div>
                <button class="btn btn-primary meal-date-view" type="submit">Go</button>
                <a class="btn btn-outline meal-date-nav" href="{{ route('meals.index', ['date' => $nextDate]) }}" aria-label="Next day">›</a>
            </form>
        </section>

        @foreach(['lunch' => 'Lunch', 'dinner' => 'Dinner'] as $slot => $label)
            @php
                $session = $sessions->get($slot);
                $slotEntries = $attendance[$slot] ?? [];
            @endphp

            @if(!$readOnly || $session)
                <section class="admin-panel" id="{{ $slot }}">
                    <div class="meal-header-row">
                        <div>
                            <h2>{{ $label }}</h2>
                            <p class="muted text-small">
                                @if($session)
                                    {{ $session->menu_name }} · {{ $session->applied_weight }} units per own meal
                                @else
                                    Menu not selected
                                @endif
                            </p>
                        </div>
                        <span class="meal-slot-badge">{{ $session ? 'Menu set' : 'Pending menu' }}</span>
                    </div>

                    @if($canEdit)
                        <form method="POST" action="{{ route('meals.menu.save') }}" class="meal-menu-form">
                            @csrf
                            <input type="hidden" name="date" value="{{ $date }}">
                            <input type="hidden" name="meal_type" value="{{ $slot }}">
                            <div class="form-group">
                                <label for="menu-{{ $slot }}">Menu</label>
                                <select id="menu-{{ $slot }}" name="menu_item_id" required>
                                    <option value="">Select a menu</option>
                                    @foreach($menus as $menu)
                                        <option value="{{ $menu->id }}"
                                            @selected((int)($session->menu_item_id ?? 0) === (int)$menu->id)>
                                            {{ $menu->name }} ({{ rtrim(rtrim((string)$menu->weight, '0'), '.') }} units)
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                            <button type="submit" class="btn btn-outline">Save Menu</button>
                        </form>
                    @endif

                    @if($session)
                        @if($readOnly)
                            @php $mine = $slotEntries[$members->first()->id] ?? null; @endphp
                            @if($mine)
                                <div class="meal-attendance-title">Your attendance</div>
                                <div class="meal-readonly-row">
                                    <span>
                                        {{ $mine->own_meal ? 'Eating' : 'No own meal' }}
                                        · {{ $mine->guest_count }} guest(s)
                                    </span>
                                    <strong>{{ (rtrim(rtrim((string)$mine->weighted_units, '0'), '.') ?: '0') }} units</strong>
                                </div>
                            @endif
                        @else
                            <div class="meal-attendance-title">Attendance & Guests</div>
                            @if($members->isEmpty())
                                <p class="muted">No members are registered for this date. Add members first.</p>
                            @else
                                <form method="POST" action="{{ route('meals.attendance.save') }}"
                                    class="meal-attendance-form" data-weight="{{ $session->applied_weight }}">
                                    @csrf
                                    <input type="hidden" name="date" value="{{ $date }}">
                                    <input type="hidden" name="meal_type" value="{{ $slot }}">
                                    <input type="hidden" name="session_id" value="{{ $session->id }}">
                                    <input type="hidden" name="expected_menu_item_id" value="{{ $session->menu_item_id }}">
                                    <input type="hidden" name="expected_weight" value="{{ $session->applied_weight }}">

                                    <div class="meal-list">
                                        @foreach($members as $member)
                                            @php
                                                $saved = $slotEntries[$member->id] ?? null;
                                                $isThisForm = old('meal_type') === $slot;
                                                $valueOwn = $isThisForm
                                                    ? old('attendance.'.$member->id.'.own_meal', $saved?->own_meal)
                                                    : $saved?->own_meal;
                                                $valueGuest = $isThisForm
                                                    ? old('attendance.'.$member->id.'.guest_count', $saved?->guest_count ?? 0)
                                                    : ($saved?->guest_count ?? 0);
                                                $monthly = $monthlyStats->get($member->id);
                                            @endphp
                                            <div class="meal-row" data-meal-row>
                                                <div class="meal-person">
                                                    <strong>{{ $member->name }}</strong>
                                                    <small>
                                                        {{ $member->role === 'admin' ? 'Admin' : ((int) $member->id === (int) request()->attributes->get('mess_user')->current_manager_id ? 'Manager' : 'Member') }}
                                                        · {{ $date === '2026-12-31' ? '31 Dec' : 'Month' }}: {{ (rtrim(rtrim((string)($monthly->total_units ?? '0.000000'), '0'), '.') ?: '0') }} units
                                                    </small>
                                                </div>

                                                <div>
                                                    <label for="{{ $slot }}-own-{{ $member->id }}">Own meal</label>
                                                    <select id="{{ $slot }}-own-{{ $member->id }}"
                                                        name="attendance[{{ $member->id }}][own_meal]"
                                                        data-own-meal @disabled(!$canEdit)>
                                                        <option value="" @selected($valueOwn === null || $valueOwn === '')>Not entered</option>
                                                        <option value="1" @selected((string)$valueOwn === '1')>Eating (1)</option>
                                                        <option value="0" @selected((string)$valueOwn === '0')>No meal (0)</option>
                                                    </select>
                                                </div>

                                                <div>
                                                    <label for="{{ $slot }}-guest-{{ $member->id }}">Guests</label>
                                                    <input id="{{ $slot }}-guest-{{ $member->id }}"
                                                        type="number" min="0" max="99" step="1"
                                                        name="attendance[{{ $member->id }}][guest_count]"
                                                        value="{{ $valueGuest }}" data-guest-count required @disabled(!$canEdit)>
                                                </div>

                                                <div class="meal-units">
                                                    <span data-row-units>{{ $saved ? (rtrim(rtrim((string)$saved->weighted_units, '0'), '.') ?: '0') : '—' }}</span>
                                                    <small>units</small>
                                                </div>

                                                <input type="hidden"
                                                    name="attendance[{{ $member->id }}][original_own_meal]"
                                                    value="{{ $saved?->own_meal ?? '' }}">
                                                <input type="hidden"
                                                    name="attendance[{{ $member->id }}][original_guest_count]"
                                                    value="{{ $saved?->guest_count ?? 0 }}">
                                            </div>
                                        @endforeach
                                    </div>

                                    <div class="meal-summary-bar">
                                        <span class="text-small">Daily {{ $label }} weighted units</span>
                                        <span class="meal-summary-number" data-total-units>0</span>
                                    </div>

                                    @if($canEdit)
                                        <button class="btn btn-primary meal-save" type="submit">Save {{ $label }} Attendance</button>
                                        <details class="meal-help"><summary>Meal entry help</summary><p>Not entered means no record; No meal (0) is confirmed. Each guest counts as half the selected menu weight, charged to the host.</p></details>
                                    @endif
                                </form>
                            @endif
                        @endif
                    @endif
                </section>
            @endif
        @endforeach

        <section class="admin-panel">
            <div class="meal-header-row">
                <h2>{{ \Carbon\CarbonImmutable::parse($date)->format('F Y') }} summary</h2>
                <span class="meal-slot-badge">{{ $readOnly ? 'Personal' : 'All members' }}</span>
            </div>
            <div class="admin-list-wrap">
                <table class="meal-summary-table">
                    <thead>
                        <tr>
                            <th>Member</th>
                            <th>Own Meals</th>
                            <th>Guests</th>
                            <th>Total Units</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($monthlyMembers as $member)
                            @php $summary = $monthlyStats->get($member->id); @endphp
                            <tr>
                                <td><strong>{{ $member->name }}</strong></td>
                                <td>{{ $summary->own_count ?? 0 }}</td>
                                <td>{{ $summary->guest_count ?? 0 }}</td>
                                <td>
                                    <strong>{{ (rtrim(rtrim((string)($summary->total_units ?? '0.000000'), '0'), '.') ?: '0') }}</strong>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="empty-state">No meal records for this date.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    </section>
</main>
@endsection

@section('scripts')
<script src="{{ asset('assets/js/meal.js') }}" defer></script>
@endsection
