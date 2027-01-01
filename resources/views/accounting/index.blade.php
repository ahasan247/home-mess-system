@extends('layouts.app')

@section('title', 'Monthly Meal Accounting')

@section('content')
<main class="dashboard-shell">
    @include('partials.topbar')
    <section class="admin-container">
        <div class="admin-heading">
            <div>
                <h1>Monthly Accounting</h1>

            </div>
            <span class="badge-soft {{ $current['period_status'] === 'open' ? 'active' : 'inactive' }}">
                {{ $current['period_status'] === 'not_started' ? 'Not Started' : ucfirst($current['period_status']) }}
            </span>
        </div>

        @if(session('status'))
            <div class="notice success" role="status">{{ session('status') }}</div>
        @endif
        @if($errors->any())
            <div class="notice error" role="alert">
                <strong>Unable to save the accounting changes.</strong>
                <ul class="account-error-list">
                    @foreach($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <section class="admin-panel">
            <form method="GET" action="{{ route('accounting.index') }}" class="bazar-filter">
                <div>
                    <label for="account-month">Accounting Month</label>
                    <input id="account-month" type="month" name="month" min="2027-01"
                        value="{{ $month }}" required>
                </div>
                <button type="submit" class="btn btn-outline">View Month</button>
                @if(!$readOnly)
                    <a class="btn btn-outline" href="{{ route('bazar.index', ['month' => $month]) }}">Bazar History</a>
                    <a class="btn btn-outline" href="{{ route('meals.index', ['date' => $month.'-01']) }}">Meal Attendance</a>
                @endif
            </form>
            <p class="form-hint">
                {{ \Carbon\CarbonImmutable::parse($month.'-01')->format('F Y') }}
                · Live calculation from recorded data
                @if($stored && $stored->calculated_at)
                    · Last stored snapshot: {{ \Carbon\CarbonImmutable::parse($stored->calculated_at)->format('d M Y, h:i A') }}
                @endif
            </p>
        </section>

        @if($readOnly)
            <div class="notice">Your membership is inactive. You can view only your own historical meal-account balances.</div>
        @else
            <section class="account-stats">
                <div class="account-stat"><span>Total Bazar Expense</span><strong>{{ \App\Helpers\MessHelper::formatMoney($current['expense']) }}</strong></div>
                <div class="account-stat"><span>Weighted Meal Units</span><strong>{{ rtrim(rtrim($current['total_units'], '0'), '.') ?: '0' }}</strong></div>
                <div class="account-stat"><span>Precise Meal Rate / Unit</span>
                    <strong>
                        @if($current['meal_rate'] !== null)
                            {{ rtrim(rtrim($current['meal_rate'], '0'), '.') ?: '0' }} ৳
                        @else
                            —
                        @endif
                    </strong>
                </div>
                <div class="account-stat"><span>Allocated Meal Cost</span><strong>{{ \App\Helpers\MessHelper::formatMoney($current['allocated']) }}</strong></div>
            </section>
        @endif

        @if(!$readOnly && $current['unallocated_cents'] > 0)
            <div class="notice error" role="alert">
                <strong>Cannot allocate this month's Bazar expense yet.</strong>
                You recorded {{ \App\Helpers\MessHelper::formatMoney($current['difference']) }} of Bazar but no weighted meals.
                Enter Lunch/Dinner attendance before saving the accounting snapshot. No member is charged until allocation is possible.
            </div>
        @endif

        @if(!$readOnly && count($current['missing_openings']) > 0)
            <div class="notice">
                <strong>January 2027 opening balances need verification.</strong>
                {{ count($current['missing_openings']) }} existing member(s) do not yet have verified signed opening meal balances.
                Displayed balances are provisional until Admin records them.
            </div>
        @endif

        <section class="admin-panel">
            <div class="account-section-head">
                <div>
                    <h2>{{ \Carbon\CarbonImmutable::parse($month.'-01')->format('F Y') }} — Member Meal Balances</h2>
                    <p class="muted text-small">Closing = Opening + Net Deposits/Credits − Allocated Meal Cost</p>
                </div>
                @if(!$readOnly)
                    <span class="badge-soft {{ $current['difference'] === '0.00' ? 'active' : 'inactive' }}">
                        Difference: {{ \App\Helpers\MessHelper::formatMoney($current['difference']) }}
                    </span>
                @endif
            </div>
            <div class="admin-list-wrap">
                <table class="admin-list account-table hm-record-table" role="table">
                    <thead role="rowgroup">
                        <tr role="row">
                            <th role="columnheader" scope="col">Member</th>
                            <th role="columnheader" scope="col" class="text-right">Own / Guest</th>
                            <th role="columnheader" scope="col" class="text-right">Units</th>
                            <th role="columnheader" scope="col" class="text-right">Opening</th>
                            <th role="columnheader" scope="col" class="text-right">Credits</th>
                            <th role="columnheader" scope="col" class="text-right">Meal Cost</th>
                            <th role="columnheader" scope="col" class="text-right">Closing</th>
                        </tr>
                    </thead>
                    <tbody role="rowgroup">
                        @forelse($rows as $row)
                            <tr role="row">
                                <td role="cell" data-label="Member" class="hm-cell-primary">
                                    <strong>{{ $row['name'] }}</strong>
                                    @if($row['status'] === 'inactive')<small class="account-sub">Inactive</small>@endif
                                </td>
                                <td role="cell" data-label="Own / Guest" class="text-right">{{ $row['own_meals'] }} / {{ $row['guest_meals'] }}</td>
                                <td role="cell" data-label="Units" class="text-right">{{ rtrim(rtrim($row['units'], '0'), '.') ?: '0' }}</td>
                                <td role="cell" data-label="Opening" class="text-right account-num {{ str_starts_with($row['opening'], '-') ? 'balance-negative' : '' }}">{{ \App\Helpers\MessHelper::formatMoney($row['opening']) }}
                                    @if($row['cutover_adjustment'] !== null)
                                        <small class="account-sub">31 Dec: {{ \App\Helpers\MessHelper::formatMoney($row['cutover_adjustment']) }}</small>
                                    @endif
                                </td>
                                <td role="cell" data-label="Credits" class="text-right account-num {{ str_starts_with($row['credits'], '-') ? 'balance-negative' : '' }}">{{ \App\Helpers\MessHelper::formatMoney($row['credits']) }}</td>
                                <td role="cell" data-label="Meal Cost" class="text-right account-num">{{ \App\Helpers\MessHelper::formatMoney($row['cost']) }}</td>
                                <td role="cell" data-label="Closing" class="text-right account-num {{ str_starts_with($row['closing'], '-') ? 'balance-negative' : 'balance-positive' }}"><strong>{{ \App\Helpers\MessHelper::formatMoney($row['closing']) }}</strong></td>
                            </tr>
                        @empty
                            <tr role="row"><td role="cell" colspan="7" class="empty-state">No members or meal history available for this month.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <p class="form-hint">
                All amounts use signed BDT. Guest meals belong to the host member.
                Meal and House balances stay separate; there is no automatic House offset.
            </p>
        </section>

        @if($admin && $month === '2027-01' && $historical->isNotEmpty())
            <section class="admin-panel" id="january-opening">
                <div class="account-section-head">
                    <div>
                        <h2>January Opening Meal Balances</h2>
                        @if($cutoverEnabled)
                            <a href="{{ route('meals.index', ['date' => '2026-12-31']) }}">31 Dec Meal</a>
                            · <a href="{{ route('bazar.index', ['month' => '2026-12']) }}">Bazar</a>
                            · <a href="{{ route('deposits.index', ['month' => '2026-12']) }}">Deposits</a>
                        @endif
                        <p class="muted text-small">{{ $cutoverEnabled ? 'Enter balances through 30 December. December 31 transactions automatically adjust the displayed January opening.' : 'Enter verified balances carried from 31 December 2026.' }} Positive = member credit; negative = member due.</p>
                    </div>
                    <span class="badge-soft">Admin only</span>
                </div>
                @if(!$openingPeriod || $openingPeriod->status !== 'open')
                    <div class="notice">January is closed or unavailable. Its opening balances cannot be edited.</div>
                @else
                    <form method="POST" action="{{ route('accounting.opening-meals.save') }}">
                        @csrf
                        <div class="account-opening-list">
                            @foreach($historical as $member)
                                @php $savedOpening = $openingRows->get($member->id); @endphp
                                <div class="account-opening-row">
                                    <div class="account-opening-name">
                                        <strong>{{ $member->name }}</strong>
                                        <small>{{ $savedOpening && $savedOpening->verified_by ? 'Verified' : 'Not verified' }}</small>
                                    </div>
                                    <div class="form-group">
                                        <label for="opening-{{ $member->id }}">Signed Meal Balance (৳)</label>
                                        <input id="opening-{{ $member->id }}" type="text" inputmode="decimal"
                                            name="balances[{{ $member->id }}][meal_balance]"
                                            placeholder="-100.00 or 250.00"
                                            value="{{ old('balances.'.$member->id.'.meal_balance', $savedOpening->meal_balance ?? '0.00') }}"
                                            required maxlength="18" pattern="-?(0|[1-9][0-9]{0,13})(\.[0-9]{1,2})?">
                                    </div>
                                    <div class="form-group">
                                        <label for="evidence-{{ $member->id }}">Evidence / Note</label>
                                        <input id="evidence-{{ $member->id }}" type="text"
                                            name="balances[{{ $member->id }}][evidence_note]" maxlength="500"
                                            placeholder="Verified December closing statement"
                                            value="{{ old('balances.'.$member->id.'.evidence_note', $savedOpening->evidence_note ?? '') }}">
                                    </div>
                                </div>
                            @endforeach
                        </div>
                        <p class="form-hint">A signed zero balance is valid. Nonzero values require evidence notes. These are opening adjustments—not new cash deposits or Common Fund receipts. Existing House opening values are preserved.</p>
                        <button type="submit" class="btn btn-primary">Save & Verify Meal Openings</button>
                    </form>
                @endif
            </section>
        @endif

        @if($canRecalculate)
            <section class="admin-panel">
                <div class="account-section-head">
                    <div>
                        <h2>Update Monthly Accounting Snapshots</h2>
                        <p class="muted text-small">Recalculate open months and refresh downstream signed meal carry-forwards.</p>
                    </div>
                    <span class="badge-soft">Manager / Admin</span>
                </div>
                @if($current['period_status'] === 'closed')
                    <div class="notice">This month is closed. Its stored accounting snapshot is immutable until Admin reopens it.</div>
                @else
                    <form method="POST" action="{{ route('accounting.recalculate') }}">
                        @csrf
                        <input type="hidden" name="month" value="{{ $month }}">
                        <button class="btn btn-primary" type="submit"
                            @disabled($current['unallocated_cents'] > 0 || count($current['missing_openings']) > 0)>
                            Recalculate Open Months
                        </button>
                    </form>
                    <p class="form-hint">
                        Recalculation does not create cash movements, Meal Cost ledger postings, or close a month.
                        If any earlier or later closed accounting month conflicts with the live records, saving is blocked.
                    </p>
                @endif
            </section>
        @endif
    </section>
</main>
@endsection
