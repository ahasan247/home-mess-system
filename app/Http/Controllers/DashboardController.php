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
            // Both entry points lock users in the same order. A concurrent
            // claim waits for the previous transfer to finish.
            $users = DB::table('users')->orderBy('id')->lockForUpdate()
                ->get(['id', 'role', 'status'])->keyBy('id');
            $actor = $users->get($actorId);
            abort_unless($actor && $actor->status === 'active', 403);

            $this->transferManager($request, $users, $actorId, $actorId, 'manager.claimed');
        }, 3);

        return redirect()->route('dashboard')->with('status', 'You are now the manager.');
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
                ->get(['id', 'role', 'status'])->keyBy('id');
            $actor = $users->get($actorId);

            // Recheck permissions after locking: a request that was authorized
            // by middleware may have lost its manager role in the meantime.
            abort_unless($actor && $actor->role === 'admin' && $actor->status === 'active', 403);

            $target = $users->get($targetId);
            if ($targetId === $actorId || ! $target || $target->status !== 'active') {
                throw ValidationException::withMessages([
                    'member_id' => 'Select another active member to hand over to.',
                ]);
            }

            $this->transferManager($request, $users, $actorId, $targetId, 'manager.handed_over');
        }, 3);

        return redirect()->route('dashboard')->with('status', 'Manager responsibility handed over successfully.');
    }

    /**
     * Called only inside the users-locking transactions above.
     * The designated member is the sole admin when the transaction commits.
     */
    private function transferManager(
        Request $request,
        \Illuminate\Support\Collection $users,
        int $actorId,
        int $targetId,
        string $action
    ): void {
        $target = $users->get($targetId);
        abort_unless($target && $target->status === 'active', 403);

        // Demote any existing admin except the designated successor. Also
        // normalize legacy duplicate/inactive admin roles if any exist.
        $previousManagers = $users->filter(fn ($user): bool =>
            $user->role === 'admin' && (int) $user->id !== $targetId
        );

        foreach ($previousManagers as $previous) {
            DB::table('users')->where('id', $previous->id)->update([
                'role' => 'member', 'updated_at' => now(),
            ]);
            $this->auditManager($request, $actorId, (int) $previous->id, $action, 'admin', 'member', $targetId);
        }

        if ($target->role !== 'admin') {
            DB::table('users')->where('id', $targetId)->update([
                'role' => 'admin', 'updated_at' => now(),
            ]);
            $this->auditManager($request, $actorId, $targetId, $action, 'member', 'admin', $targetId);
        }
    }

    private function auditManager(
        Request $request,
        int $actorId,
        int $affectedId,
        string $action,
        string $oldRole,
        string $newRole,
        int $managerId
    ): void {
        DB::table('audit_logs')->insert([
            'actor_id' => $actorId,
            'action' => $action,
            'entity_type' => 'users',
            'entity_id' => $affectedId,
            'old_data' => json_encode(['role' => $oldRole], JSON_THROW_ON_ERROR),
            'new_data' => json_encode(['role' => $newRole, 'manager_id' => $managerId], JSON_THROW_ON_ERROR),
            'ip_address' => $request->ip(),
            'created_at' => now(),
        ]);
    }
}
