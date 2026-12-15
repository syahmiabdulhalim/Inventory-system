<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Models\AuditLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AuthenticatedSessionController extends Controller
{
    /**
     * Display the login view.
     */
    public function create(): View
    {
        return view('auth.login');
    }

    /**
     * Handle an incoming authentication request.
     */
    public function store(LoginRequest $request): RedirectResponse
    {
        $request->authenticate();

        $user = $request->user();
        // A right password is not enough for someone who left, or a temporary password that ran out.
        $refused = match (true) {
            ! $user->isActive() => 'This account is turned off. Ask your admin if you need it again.',
            $user->must_change_password && $user->password_expires_at?->isPast() => 'Your temporary password has run out. Ask your admin to send a new one.',
            default => null,
        };
        if ($refused) {
            Auth::guard('web')->logout();
            AuditLog::record('login.refused', $user->email, ['reason' => [null, $refused]], $user, $user);
            throw ValidationException::withMessages(['email' => $refused]);
        }

        // Two-step sign-in: the password was right; the app's code still has to be.

        if ($user->hasTwoFactor()) {
            Auth::guard('web')->logout();
            $request->session()->regenerate();
            $request->session()->put(['login.id' => $user->id, 'login.remember' => $request->boolean('remember')]);

            return redirect()->route('two-factor.challenge');
        }

        $request->session()->regenerate();
        AuditLog::record('login', $user->email, [], $user, $user);
        $user->forceFill(['last_login_at' => now()])->saveQuietly();

        return redirect()->intended(route('dashboard', absolute: false));
    }

    /**
     * Destroy an authenticated session.
     */
    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();

        $request->session()->invalidate();

        $request->session()->regenerateToken();

        return redirect('/');
    }
}
