<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->attributes->get('mess_user');

        $stats = null;
        if ($user->role === 'admin' && $user->status === 'active') {
            $stats = [
                'members' => DB::table('users')->where('role', 'member')->count(),
                'active_members' => DB::table('users')
                    ->where('role', 'member')
                    ->where('status', 'active')
                    ->count(),
                'active_menus' => DB::table('menu_items')
                    ->where('is_active', 1)
                    ->count(),
            ];
        }

        $period = DB::table('monthly_periods')
            ->orderByDesc('period_month')
            ->first(['period_month', 'status']);

        return view('dashboard.index', [
            'user' => $user,
            'stats' => $stats,
            'period' => $period,
        ]);
    }
}
