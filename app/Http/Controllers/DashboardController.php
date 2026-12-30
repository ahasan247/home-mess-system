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

            $manager = DB::table('users')->where('role', 'admin')->where('status', 'active')
                ->orderBy('id')->first(['id', 'name']);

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
            // Serialize role claims and handovers, including a vacant manager slot.
            // Auth middleware reloads the role from the DB on every request.
            $users = DB::table('users')->orderBy('id')->lockForUpdate()
                ->get(['id', 'role', 'status'])->keyBy('id');
            $actor = $users->get($actorId);
            abort_unless($actor && $actor->status === 'active', 403);
            if ($actor->role === 'admin') {
                return;
            }

            if ($users->contains(fn ($user): bool => $user->role === 'admin' && $user->status === 'active')) {
                throw ValidationException::withMessages([
                    'manager' => 'The current manager must hand over the responsibility first.',
                ]);
            }

            DB::table('users')->where('id', $actorId)->update([
                'role' => 'admin', 'updated_at' => now(),
            ]);
            $this->auditManager($request, $actorId, 'manager.claimed', 'member', 'admin');
        }, 3);

        return redirect()->route('dashboard')->with('status', 'You are now the manager.');
    }

    public function handoverManager(Request $request): RedirectResponse
    {
        $actorId = (int) $request->attributes->get('mess_user')->id;

        DB::transaction(function () use ($request, $actorId): void {
            $users = DB::table('users')->orderBy('id')->lockForUpdate()
                ->get(['id', 'role', 'status'])->keyBy('id');
            $actor = $users->get($actorId);
            abort_unless($actor && $actor->role === 'admin' && $actor->status === 'active', 403);

            DB::table('users')->where('id', $actorId)->update([
                'role' => 'member', 'updated_at' => now(),
            ]);
            $this->auditManager($request, $actorId, 'manager.handed_over', 'admin', 'member');
        }, 3);

        return redirect()->route('dashboard')->with('status', 'Manager responsibility released.');
    }

    private function auditManager(Request $request, int $actorId, string $action, string $oldRole, string $newRole): void
    {
        DB::table('audit_logs')->insert([
            'actor_id' => $actorId,
            'action' => $action,
            'entity_type' => 'users',
            'entity_id' => $actorId,
            'old_data' => json_encode(['role' => $oldRole], JSON_THROW_ON_ERROR),
            'new_data' => json_encode(['role' => $newRole], JSON_THROW_ON_ERROR),
            'ip_address' => $request->ip(),
            'created_at' => now(),
        ]);
    }
}
