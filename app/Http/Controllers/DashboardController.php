<?php

namespace App\Http\Controllers;

use App\Helpers\MessHelper;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->attributes->get('mess_user');
        // The system starts in January 2027. Do not accidentally select a future
        // configured period instead of the actual accounting month.
        $month = max('2027-01', now('Asia/Dhaka')->format('Y-m'));
        $memberId = (int) $user->id;

        // Reuse the accounting projection, rather than stale saved summaries.
        // These reads do not create a period, bill, ledger entry or snapshot.
        $dashboard = DB::transaction(function () use ($memberId, $month): array {
            $projection = app(AccountingController::class)->projectionForMonth($month);
            $meal = $projection['members'][$memberId] ?? null;
            $house = app(HouseController::class)->balanceForMonth($memberId, $month);

            $bill = DB::table('house_bills as b')
                ->join('monthly_periods as p', 'p.id', '=', 'b.period_id')
                ->where('b.member_id', $memberId)
                ->where('p.period_month', $month.'-01')
                ->where('b.status', 'posted')
                ->first(['b.id']);

            // Use allocations to THIS bill, not the month's cash receipts.
            // Receipts can settle older dues; prior advances can pay this bill.
            $allocated = $bill ? (string) DB::table('house_payment_allocations as a')
                ->join('house_bill_items as i', 'i.id', '=', 'a.house_bill_item_id')
                ->join('house_payments as hp', 'hp.id', '=', 'a.house_payment_id')
                ->where('i.house_bill_id', $bill->id)
                ->where('i.member_id', $memberId)
                ->where('hp.member_id', $memberId)
                ->where('i.is_opening_component', 0)
                ->where('hp.status', 'posted')
                ->whereNull('a.reversed_at')
                ->sum('a.amount') : '0.00';

            $chargeCents = MessHelper::moneyToCents($house['charges']);
            $paidCents = min($chargeCents, MessHelper::moneyToCents($allocated));
            $billDue = max(0, $chargeCents - $paidCents);
            $billStatus = ! $bill ? 'Not generated'
                : ($billDue === 0 ? 'Paid' : ($paidCents > 0 ? 'Partial Paid' : 'Unpaid'));

            $manager = DB::table('mess_manager as mm')
                ->join('users as u', 'u.id', '=', 'mm.manager_user_id')
                ->where('mm.id', 1)->where('u.status', 'active')
                ->first(['u.id', 'u.name']);

            return [
                'meal' => $meal,
                'mealRate' => $projection['meal_rate'],
                'mealProvisional' => in_array($memberId, $projection['missing_openings'], true)
                    || $projection['unallocated_cents'] > 0,
                'house' => $house,
                'housePaid' => MessHelper::centsToMoney($paidCents),
                'houseBillDue' => MessHelper::centsToMoney($billDue),
                'billStatus' => $billStatus,
                'periodStatus' => $projection['period_status'],
                'manager' => $manager,
                'managerCandidates' => $manager && (int) $manager->id === $memberId
                    ? DB::table('users')->where('status', 'active')->where('id', '!=', $memberId)
                        ->orderBy('name')->orderBy('id')->get(['id', 'name'])
                    : collect(),
            ];
        });

        return view('dashboard.index', $dashboard + [
            'user' => $user,
            'month' => $month,
            'monthLabel' => CarbonImmutable::parse($month.'-01')->format('F Y'),
        ]);
    }

    public function claimManager(Request $request): RedirectResponse
    {
        $actorId = (int) $request->attributes->get('mess_user')->id;

        DB::transaction(function () use ($request, $actorId): void {
            $users = DB::table('users')->orderBy('id')->lockForUpdate()
                ->get(['id', 'status'])->keyBy('id');
            $actor = $users->get($actorId);
            abort_unless($actor && $actor->status === 'active', 403);

            $slot = DB::table('mess_manager')->where('id', 1)->lockForUpdate()->first();
            abort_unless($slot, 503, 'Manager assignment is not configured.');
            $this->transferManager($request, $slot, $actorId, $actorId, 'manager.claimed');
        }, 3);

        return redirect()->route('dashboard')->with('status', 'You are now the mess manager.');
    }

    public function handoverManager(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'member_id' => ['required', 'integer', 'min:1'],
        ]);
        $actorId = (int) $request->attributes->get('mess_user')->id;
        $targetId = (int) $data['member_id'];

        DB::transaction(function () use ($request, $actorId, $targetId): void {
            $users = DB::table('users')->orderBy('id')->lockForUpdate()
                ->get(['id', 'status'])->keyBy('id');
            $actor = $users->get($actorId);
            $slot = DB::table('mess_manager')->where('id', 1)->lockForUpdate()->first();

            // Only the actual current manager may hand over the assignment.
            // The permanent admin may still claim it directly like any active member.
            abort_unless($actor && $actor->status === 'active' && $slot
                && (int) $slot->manager_user_id === $actorId, 403);

            $target = $users->get($targetId);
            if ($targetId === $actorId || ! $target || $target->status !== 'active') {
                throw ValidationException::withMessages([
                    'member_id' => 'Select another active member to hand over to.',
                ]);
            }

            $this->transferManager($request, $slot, $actorId, $targetId, 'manager.handed_over');
        }, 3);

        return redirect()->route('dashboard')->with('status', 'Manager responsibility handed over successfully.');
    }

    /** Change the single locked assignment without touching permanent user roles. */
    private function transferManager(
        Request $request,
        object $slot,
        int $actorId,
        int $targetId,
        string $action
    ): void {
        $previousId = $slot->manager_user_id === null ? null : (int) $slot->manager_user_id;
        if ($previousId === $targetId) {
            return;
        }

        DB::table('mess_manager')->where('id', 1)->update([
            'manager_user_id' => $targetId,
            'assigned_by' => $actorId,
            'updated_at' => now(),
        ]);

        DB::table('audit_logs')->insert([
            'actor_id' => $actorId,
            'action' => $action,
            'entity_type' => 'mess_manager',
            'entity_id' => 1,
            'old_data' => json_encode(['manager_user_id' => $previousId], JSON_THROW_ON_ERROR),
            'new_data' => json_encode(['manager_user_id' => $targetId], JSON_THROW_ON_ERROR),
            'ip_address' => $request->ip(),
            'created_at' => now(),
        ]);
    }
}
