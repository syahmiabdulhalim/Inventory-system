<?php

namespace App\Http\Middleware;

use App\Support\Settings;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** When Settings, Security asks for it: people who can change settings set up two-step sign-in before anything else. */
class RequireTwoFactor
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user && ! $user->hasTwoFactor() && Settings::get('security.require_two_factor') && $user->can('settings.manage')
            && ! $request->routeIs('profile.*', 'two-factor.*', 'password.first*', 'logout')) {
            return redirect()->to(route('profile.edit').'#two-factor')->with('status', 'Turn on two-step sign-in to carry on. Your shop asks for it for people who can change settings.');
        }

        return $next($request);
    }
}
