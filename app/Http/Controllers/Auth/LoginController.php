<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Username + password login (spec sections 4, 9, 10):
 * - "remember me" keeps the user logged in beyond the 8-hour session (Phase 0 decision #14)
 * - 5 wrong tries lock that username from that IP address for 15 minutes
 * - deactivated users cannot log in
 * - every login and failed login is written to the audit log
 */
class LoginController extends Controller
{
    public const MAX_ATTEMPTS = 5;

    public const LOCK_SECONDS = 15 * 60;

    public function create(): View
    {
        return view('auth.login');
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'username' => ['required', 'string', 'max:50'],
            'password' => ['required', 'string'],
        ]);

        $username = Str::lower(trim($data['username']));
        $key = $this->throttleKey($username, $request);

        if (RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS)) {
            $minutes = (int) ceil(RateLimiter::availableIn($key) / 60);
            AuditLogger::record('login_locked', null, null, ['username' => $username]);

            throw ValidationException::withMessages([
                'username' => __('auth.throttle_minutes', ['minutes' => $minutes]),
            ]);
        }

        $user = User::where('username', $username)->first();
        $valid = Auth::validate(['username' => $username, 'password' => $data['password']]);

        if (! $valid) {
            RateLimiter::hit($key, self::LOCK_SECONDS);
            AuditLogger::record('login_failed', $user, null, ['username' => $username], $user?->id);

            throw ValidationException::withMessages(['username' => __('auth.failed')]);
        }

        if (! $user->is_active) {
            AuditLogger::record('login_failed', $user, null, ['username' => $username, 'reason' => 'inactive'], $user->id);

            throw ValidationException::withMessages(['username' => __('auth.inactive')]);
        }

        RateLimiter::clear($key);

        // A language picked on the login page becomes the user's saved choice.
        $picked = $request->session()->pull('locale');
        if ($picked && $picked !== $user->language && array_key_exists($picked, config('app.locales'))) {
            $user->update(['language' => $picked]);
        }

        Auth::login($user, $request->boolean('remember'));
        $request->session()->regenerate();

        $user->forceFill(['last_login_at' => now()])->saveQuietly();
        AuditLogger::record('login', $user);

        return redirect()->intended(route('home'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        $user = $request->user();
        if ($user) {
            AuditLogger::record('logout', $user);
        }

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }

    private function throttleKey(string $username, Request $request): string
    {
        return 'login:'.$username.'|'.$request->ip();
    }
}
