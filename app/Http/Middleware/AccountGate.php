<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** Signs out someone turned off mid-session, and keeps a temporary password from being used for more than changing it. */
class AccountGate
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user) {
            return $next($request);
        }
        if (! $user->isActive()) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->withErrors(['email' => 'This account is turned off. Ask your admin if you need it again.']);
        }
        if ($user->must_change_password && ! $request->routeIs('password.first', 'password.first.update', 'logout')) {
            return redirect()->route('password.first');
        }

        return $next($request);
    }
}
