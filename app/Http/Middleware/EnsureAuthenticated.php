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

        $user = $userId ? DB::table('users')
            ->select('id', 'name', 'username', 'role', 'status', 'settlement_status')
            ->where('id', $userId)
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

        // Fresh database lookup on each request enforces deactivation/role changes.
        // Inactive members may still sign in, but only read their own history.
        $request->attributes->set('mess_user', $user);

        return $next($request);
    }
}
