<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Language switch in the header, on the login page and in the profile.
 * Logged-in users: saved on their account. Guests: kept in the session.
 */
class LocaleController extends Controller
{
    public function __invoke(Request $request, string $locale): RedirectResponse
    {
        abort_unless(array_key_exists($locale, config('app.locales')), 404);

        if ($user = $request->user()) {
            $user->update(['language' => $locale]);
        } else {
            $request->session()->put('locale', $locale);
        }

        return back();
    }
}
