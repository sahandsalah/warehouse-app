<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Support\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

/** Change own password (also the forced change at first login). */
class PasswordController extends Controller
{
    public function edit(Request $request): View
    {
        return view('auth.change-password', ['forced' => $request->user()->must_change_password]);
    }

    public function update(Request $request): RedirectResponse
    {
        $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'confirmed', Password::min(8), 'different:current_password'],
        ]);

        $user = $request->user();
        $user->update([
            'password' => $request->input('password'),
            'must_change_password' => false,
        ]);

        // Log out other devices that used the old password.
        Auth::logoutOtherDevices($request->input('password'));
        AuditLogger::record('password_changed', $user);

        return redirect()->route('home')->with('success', __('app.password_changed'));
    }
}
