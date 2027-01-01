<?php

namespace App\Http\Controllers;

use App\Helpers\MessHelper;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class MealController extends Controller
{
    private const START_DATE = MessHelper::CUTOVER_DATE;

    public function index(Request $request): View
    {
        $date = $this->selectedDate($request);
        $month = substr($date, 0, 7).'-01';
        $viewer = $request->attributes->get('mess_user');
        $readOnly = $viewer->status !== 'active';

        $period = DB::table('monthly_periods')->where('period_month', $month)->first();
        $sessions = DB::table('meal_sessions as s')
            ->join('menu_items as m', 'm.id', '=', 's.menu_item_id')
            ->where('s.meal_date', $date)
            ->select('s.id', 's.meal_type', 's.menu_item_id', 's.applied_weight', 'm.name as menu_name')
            ->get()->keyBy('meal_type');

        $entriesQuery = DB::table('meal_attendance as a')
            ->join('meal_sessions as s', 's.id', '=', 'a.meal_session_id')
            ->where('s.meal_date', $date)
            ->select('a.id', 'a.member_id', 'a.own_meal', 'a.guest_count',
                'a.weighted_units', 's.meal_type');

        if ($readOnly) {
            $entriesQuery->where('a.member_id', $viewer->id);
        }

        $attendance = [];
        foreach ($entriesQuery->get() as $entry) {
            $attendance[$entry->meal_type][(int) $entry->member_id] = $entry;
        }

        if ($readOnly) {
            // Former members can only see meal sessions in which they participated.
            foreach (['lunch', 'dinner'] as $slot) {
                if (empty($attendance[$slot])) {
                    $sessions->forget($slot);
                }
            }

            $members = DB::table('users')
                ->where('id', $viewer->id)
                ->select('id', 'name', 'username', 'role', 'joined_on', 'left_on')
                ->get();
            $menus = collect();
        } else {
            $members = $this->rosterQuery($date)
                ->select('id', 'name', 'username', 'role', 'joined_on', 'left_on')
                ->orderBy('name')
                ->orderBy('id')
                ->get();

            $menus = DB::table('menu_items')
                ->where('is_active', 1)
                ->orderBy('name')
                ->get(['id', 'name', 'weight']);
        }

        $monthlyStats = collect();
        if ($period !== null) {
            $query = DB::table('meal_attendance as a')
                ->join('meal_sessions as s', 's.id', '=', 'a.meal_session_id')
                ->where('s.period_id', $period->id)
                ->select('a.member_id')
                ->selectRaw('SUM(a.own_meal) AS own_count, SUM(a.guest_count) AS guest_count, SUM(a.weighted_units) AS total_units')
                ->groupBy('a.member_id');

            if ($readOnly) {
                $query->where('a.member_id', $viewer->id);
            }

            $monthlyStats = $query->get()->keyBy('member_id');
        }

        // Preserve monthly visibility for participants who left before selected day.
        if ($readOnly) {
            $monthlyMembers = $members;
        } else {
            $monthlyMembers = DB::table('users')
                ->whereIn('id', array_unique(array_merge(
                    $members->pluck('id')->all(),
                    $monthlyStats->keys()->all()
                )))
                ->select('id', 'name', 'username', 'role')
                ->orderBy('name')
                ->orderBy('id')
                ->get();
        }

        $prevDate = CarbonImmutable::parse($date, 'Asia/Dhaka')->subDay()->toDateString();
        $nextDate = CarbonImmutable::parse($date, 'Asia/Dhaka')->addDay()->toDateString();

        return view('meals.index', [
            'date' => $date,
            'period' => $period,
            'readOnly' => $readOnly,
            'canEdit' => ! $readOnly && ($period === null || $period->status === 'open')
                && ($date !== MessHelper::CUTOVER_DATE || MessHelper::cutoverWritable()),
            'sessions' => $sessions,
            'attendance' => $attendance,
            'members' => $members,
            'menus' => $menus,
            'monthlyStats' => $monthlyStats,
            'monthlyMembers' => $monthlyMembers,
            'prevDate' => $prevDate >= self::START_DATE ? $prevDate : null,
            'nextDate' => $nextDate,
        ]);
    }

    public function saveMenu(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.self::START_DATE],
            'meal_type' => ['required', Rule::in(['lunch', 'dinner'])],
            'menu_item_id' => ['required', 'integer', 'min:1'],
        ]);
        $date = $data['date'];
        $month = substr($date, 0, 7).'-01';
        $actorId = (int) $request->attributes->get('mess_user')->id;

        DB::transaction(function () use ($request, $data, $date, $month, $actorId): void {
            $this->assertActiveActor($actorId);
            $period = $this->openPeriodForUpdate($month);

            $menu = DB::table('menu_items')
                ->where('id', $data['menu_item_id'])
                ->where('is_active', 1)
                ->lockForUpdate()
                ->first(['id', 'name', 'weight']);

            if (! $menu) {
                throw ValidationException::withMessages([
                    'menu_item_id' => 'This menu is no longer available. Choose an active menu.',
                ]);
            }

            $session = DB::table('meal_sessions')
                ->where('meal_date', $date)
                ->where('meal_type', $data['meal_type'])
                ->lockForUpdate()
                ->first();

            if (! $session) {
                $sessionId = DB::table('meal_sessions')->insertGetId([
                    'period_id' => $period->id,
                    'meal_date' => $date,
                    'meal_type' => $data['meal_type'],
                    'menu_item_id' => $menu->id,
                    'applied_weight' => $menu->weight,
                    'set_by' => $actorId,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                $this->audit($request, $actorId, $period->id, 'meal.menu.created', 'meal_sessions',
                    $sessionId, null, [
                        'date' => $date,
                        'slot' => $data['meal_type'],
                        'menu_item_id' => $menu->id,
                        'applied_weight' => $menu->weight,
                    ]);

                return;
            }

            // Resaving the same menu must NOT change its historical weight snapshot.
            if ((int) $session->menu_item_id === (int) $menu->id) {
                return;
            }

            DB::table('meal_sessions')->where('id', $session->id)->update([
                'menu_item_id' => $menu->id,
                'applied_weight' => $menu->weight,
                'updated_by' => $actorId,
                'updated_at' => now(),
            ]);

            $this->audit($request, $actorId, $period->id, 'meal.menu.changed', 'meal_sessions',
                $session->id, [
                    'menu_item_id' => $session->menu_item_id,
                    'applied_weight' => $session->applied_weight,
                ], [
                    'menu_item_id' => $menu->id,
                    'applied_weight' => $menu->weight,
                ]);

            // Menu edits immediately recalculate every stored host/guest unit.
            foreach (DB::table('meal_attendance')
                ->where('meal_session_id', $session->id)
                ->orderBy('id')
                ->lockForUpdate()
                ->get() as $entry) {
                $newUnits = MessHelper::weightedMealUnits(
                    (int) $entry->own_meal,
                    (int) $entry->guest_count,
                    (string) $menu->weight
                );

                DB::table('meal_attendance')->where('id', $entry->id)->update([
                    'weighted_units' => $newUnits,
                    'updated_by' => $actorId,
                    'updated_at' => now(),
                ]);

                $this->audit($request, $actorId, $period->id, 'meal.attendance.reweighted',
                    'meal_attendance', $entry->id, [
                        'weighted_units' => $entry->weighted_units,
                        'applied_weight' => $session->applied_weight,
                    ], [
                        'weighted_units' => $newUnits,
                        'applied_weight' => $menu->weight,
                    ]);
            }
        }, 3);

        return redirect()->route('meals.index', ['date' => $date])
            ->with('status', ucfirst($data['meal_type']).' menu saved.');
    }

    public function saveAttendance(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.self::START_DATE],
            'meal_type' => ['required', Rule::in(['lunch', 'dinner'])],
            'session_id' => ['required', 'integer', 'min:1'],
            'expected_menu_item_id' => ['required', 'integer', 'min:1'],
            'expected_weight' => ['required', 'regex:/\A\d{1,6}(?:\.\d{1,4})?\z/D'],
            'attendance' => ['required', 'array', 'max:100'],
            'attendance.*' => ['required', 'array:own_meal,guest_count,original_own_meal,original_guest_count'],
            'attendance.*.own_meal' => ['nullable', Rule::in(['0', '1'])],
            'attendance.*.guest_count' => ['required', 'integer', 'between:0,99'],
            'attendance.*.original_own_meal' => ['nullable', Rule::in(['0', '1'])],
            'attendance.*.original_guest_count' => ['required', 'integer', 'between:0,99'],
        ]);

        $date = $data['date'];
        $month = substr($date, 0, 7).'-01';
        $actorId = (int) $request->attributes->get('mess_user')->id;

        DB::transaction(function () use ($request, $data, $date, $month, $actorId): void {
            $this->assertActiveActor($actorId);
            if ($date === MessHelper::CUTOVER_DATE) {
                MessHelper::assertCutoverWritable();
            }

            $period = DB::table('monthly_periods')
                ->where('period_month', $month)
                ->lockForUpdate()
                ->first();

            if (! $period) {
                throw ValidationException::withMessages([
                    'date' => 'Set the menu before entering attendance.',
                ]);
            }

            $this->assertOpen($period);

            $session = DB::table('meal_sessions')
                ->where('period_id', $period->id)
                ->where('meal_date', $date)
                ->where('meal_type', $data['meal_type'])
                ->lockForUpdate()
                ->first();

            if (! $session) {
                throw ValidationException::withMessages([
                    'date' => 'The selected meal session no longer exists. Reload the page.',
                ]);
            }

            if ((int) $session->id !== (int) $data['session_id']
                || (int) $session->menu_item_id !== (int) $data['expected_menu_item_id']
                || (string) $session->applied_weight !== (string) $data['expected_weight']) {
                throw ValidationException::withMessages([
                    'attendance' => 'The menu has changed. Reload the page before updating attendance.',
                ]);
            }

            $ids = array_keys($data['attendance']);
            foreach ($ids as $id) {
                if (! ctype_digit((string) $id) || (int) $id < 1) {
                    throw ValidationException::withMessages([
                        'attendance' => 'Invalid member selection.',
                    ]);
                }
            }

            $eligible = $this->rosterQuery($date)
                ->whereIn('id', $ids)
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->all();

            if (count($eligible) !== count($ids)) {
                throw ValidationException::withMessages([
                    'attendance' => 'A selected member is not eligible for this meal date.',
                ]);
            }

            $existing = DB::table('meal_attendance')
                ->where('meal_session_id', $session->id)
                ->whereIn('member_id', $ids)
                ->orderBy('member_id')
                ->lockForUpdate()
                ->get()->keyBy('member_id');

            foreach ($data['attendance'] as $memberId => $row) {
                $memberId = (int) $memberId;
                $old = $existing->get($memberId);

                $submittedOwn = $this->ownValue($row['own_meal'] ?? null);
                $submittedGuests = (int) $row['guest_count'];
                $originalOwn = $this->ownValue($row['original_own_meal'] ?? null);
                $originalGuests = (int) $row['original_guest_count'];

                if ($submittedOwn === null && $submittedGuests > 0) {
                    throw ValidationException::withMessages([
                        'attendance' => 'Choose Eating or No meal for a member who has guests.',
                    ]);
                }

                // Unchanged rows must not overwrite another member's newer edits.
                if ($submittedOwn === $originalOwn && $submittedGuests === $originalGuests) {
                    continue;
                }

                $currentOwn = $old ? (string) $old->own_meal : null;
                $currentGuests = $old ? (int) $old->guest_count : 0;

                if ($currentOwn !== $originalOwn || $currentGuests !== $originalGuests) {
                    throw ValidationException::withMessages([
                        'attendance' => 'Someone updated attendance while this page was open. Reload and try again.',
                    ]);
                }

                $previous = $old ? [
                    'member_id' => $memberId,
                    'own_meal' => (int) $old->own_meal,
                    'guest_count' => (int) $old->guest_count,
                    'weighted_units' => $old->weighted_units,
                ] : null;

                // Clearing a meal returns it to "Not entered"; this is not "No meal".
                if ($submittedOwn === null) {
                    if ($old) {
                        DB::table('meal_attendance')->where('id', $old->id)->delete();
                        $this->audit($request, $actorId, $period->id, 'meal.attendance.cleared',
                            'meal_attendance', $old->id, $previous, null);
                    }

                    continue;
                }

                $units = MessHelper::weightedMealUnits(
                    (int) $submittedOwn,
                    $submittedGuests,
                    (string) $session->applied_weight
                );

                if ($old) {
                    DB::table('meal_attendance')->where('id', $old->id)->update([
                        'own_meal' => (int) $submittedOwn,
                        'guest_count' => $submittedGuests,
                        'weighted_units' => $units,
                        'updated_by' => $actorId,
                        'updated_at' => now(),
                    ]);
                    $attendanceId = $old->id;
                    $action = 'meal.attendance.updated';
                } else {
                    $attendanceId = DB::table('meal_attendance')->insertGetId([
                        'meal_session_id' => $session->id,
                        'member_id' => $memberId,
                        'own_meal' => (int) $submittedOwn,
                        'guest_count' => $submittedGuests,
                        'weighted_units' => $units,
                        'entered_by' => $actorId,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                    $action = 'meal.attendance.created';
                }

                $this->audit($request, $actorId, $period->id, $action,
                    'meal_attendance', $attendanceId, $previous, [
                        'member_id' => $memberId,
                        'own_meal' => (int) $submittedOwn,
                        'guest_count' => $submittedGuests,
                        'weighted_units' => $units,
                    ]);
            }
        }, 3);

        return redirect()->route('meals.index', ['date' => $date])
            ->with('status', ucfirst($data['meal_type']).' attendance saved.');
    }

    private function selectedDate(Request $request): string
    {
        $data = $request->validate([
            'date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:'.self::START_DATE],
        ]);

        $today = now('Asia/Dhaka')->toDateString();

        return $data['date'] ?? ($today >= self::START_DATE ? $today : self::START_DATE);
    }

    private function rosterQuery(string $date): \Illuminate\Database\Query\Builder
    {
        return DB::table('users')
            ->when($date === MessHelper::CUTOVER_DATE, fn ($q) =>
                $q->whereIn('id', MessHelper::cutoverBaselines()->keys()->all()))
            ->whereIn('role', ['admin', 'member'])
            ->where(function ($q) use ($date): void {
                $q->whereNull('joined_on')->orWhere('joined_on', '<=', $date);
            })
            ->where(function ($q) use ($date): void {
                $q->whereNull('left_on')->orWhere('left_on', '>=', $date);
            });
    }

    private function assertActiveActor(int $actorId): void
    {
        $actor = DB::table('users')
            ->where('id', $actorId)
            ->lockForUpdate()
            ->first(['status']);

        abort_unless($actor && $actor->status === 'active', 403);
    }

    private function openPeriodForUpdate(string $month): object
    {
        if ($month === MessHelper::CUTOVER_MONTH.'-01') {
            MessHelper::assertCutoverWritable();
        }

        DB::table('monthly_periods')->insertOrIgnore([
            'period_month' => $month,
            'status' => 'open',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $period = DB::table('monthly_periods')
            ->where('period_month', $month)
            ->lockForUpdate()
            ->first();

        if (! $period) {
            throw ValidationException::withMessages([
                'date' => 'Unable to create the selected accounting month.',
            ]);
        }

        $this->assertOpen($period);

        return $period;
    }

    private function assertOpen(object $period): void
    {
        if ($period->status !== 'open') {
            throw ValidationException::withMessages([
                'date' => 'This month is closed. Ask Admin to reopen it before making changes.',
            ]);
        }
    }

    private function ownValue(mixed $value): ?string
    {
        return $value === null || $value === '' ? null : (string) $value;
    }

    private function audit(
        Request $request,
        int $actorId,
        int $periodId,
        string $action,
        string $entityType,
        int $entityId,
        ?array $oldData,
        ?array $newData
    ): void {
        DB::table('audit_logs')->insert([
            'actor_id' => $actorId,
            'period_id' => $periodId,
            'action' => $action,
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'old_data' => $oldData === null ? null : json_encode($oldData, JSON_THROW_ON_ERROR),
            'new_data' => $newData === null ? null : json_encode($newData, JSON_THROW_ON_ERROR),
            'ip_address' => $request->ip(),
            'created_at' => now(),
        ]);
    }
}
