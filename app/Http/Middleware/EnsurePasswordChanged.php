<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * A user with a starting (or reset) password can only use the
 * "change password" page and log out until they choose their own password.
 */
class EnsurePasswordChanged
{
    private const ALLOWED_ROUTES = ['password.edit', 'password.update', 'logout', 'locale.switch'];

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->must_change_password && ! $request->routeIs(...self::ALLOWED_ROUTES)) {
            return redirect()->route('password.edit');
        }

        return $next($request);
    }
}
