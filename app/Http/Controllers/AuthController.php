<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AuthController extends Controller
{
    public function showLogin(Request $request): View|RedirectResponse
    {
        if ($request->session()->has('mess_user_id')) {
            return redirect()->route('dashboard');
        }

        return view('auth.login');
    }

    public function login(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'username' => ['required', 'string', 'max:80'],
            'password' => ['required', 'string', 'max:256'],
        ]);

        $username = trim($data['username']);
        $rateKey = 'mess-login:'.sha1(Str::lower($username).'|'.$request->ip());

        if (RateLimiter::tooManyAttempts($rateKey, 5)) {
            throw ValidationException::withMessages([
                'username' => 'Too many sign-in attempts. Try again in '.RateLimiter::availableIn($rateKey).' seconds.',
            ]);
        }

        $user = DB::table('users')
            ->select('id', 'password_hash')
            ->where('username', $username)
            ->first();

        if (! $user || ! Hash::check($data['password'], $user->password_hash)) {
            RateLimiter::hit($rateKey, 60);

            throw ValidationException::withMessages([
                'username' => 'Invalid username or password.',
            ]);
        }

        RateLimiter::clear($rateKey);

        // Rotate session ID after authentication to prevent session fixation.
        $request->session()->regenerate();
        $request->session()->put('mess_user_id', (int) $user->id);

        DB::table('users')->where('id', $user->id)->update([
            'last_login_at' => now(),
        ]);

        return redirect()->intended(route('dashboard'));
    }

    public function logout(Request $request): RedirectResponse
    {
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('status', 'You have signed out.');
    }
}
