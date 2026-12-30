<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class EnsureAuthenticated
{
    public function handle(Request $request, Closure $next): Response
    {
        $userId = $request->session()->get('mess_user_id');

        $user = $userId ? DB::table('users as u')
            ->leftJoin('mess_manager as mm', fn ($join) => $join->where('mm.id', 1))
            ->select('u.id', 'u.name', 'u.username', 'u.role', 'u.status', 'u.settlement_status',
                'mm.id as manager_slot_id', 'mm.manager_user_id as current_manager_id')
            ->where('u.id', $userId)
            ->first() : null;

        if (! $user) {
            if ($userId) {
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }

            return $request->isMethod('GET')
                ? redirect()->guest(route('login'))
                : redirect()->route('login');
        }

        // An incomplete upgrade must not reactivate the legacy rotating admin privileges.
        abort_unless($user->manager_slot_id !== null, 503, 'Manager permissions are not configured.');

        $user->is_manager = $user->status === 'active'
            && (int) $user->current_manager_id === (int) $user->id;

        // Fresh database lookup on each request enforces deactivation/role changes.
        // Inactive members may still sign in, but only read their own history.
        $request->attributes->set('mess_user', $user);

        return $next($request);
    }
}
