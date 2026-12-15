<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use App\Support\TwoFactor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Turning two-step sign-in on and off (Profile), and the code asked for after the password. */
class TwoFactorController extends Controller
{
    public function __construct(private TwoFactor $twoFactor) {}

    /** Step 1: a new secret to scan. Needs the password, so an unlocked computer is not enough. */
    public function enable(Request $request): RedirectResponse
    {
        $request->validateWithBag('twoFactor', ['current_password' => ['required', 'current_password']]);
        $request->user()->forceFill(['two_factor_secret' => $this->twoFactor->newSecret(), 'two_factor_confirmed_at' => null, 'two_factor_recovery_codes' => null])->save();

        return redirect()->to(route('profile.edit').'#two-factor')->with('status', 'Scan the QR code with your authenticator app, then type the code it shows.');
    }

    /** Step 2: a code from the app proves it was set up; recovery codes are shown once. */
    public function confirm(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_if(! $user->two_factor_secret || $user->hasTwoFactor(), 409);
        $request->validateWithBag('twoFactor', ['code' => 'required|string|max:10']);
        if (! $this->twoFactor->verify($user, $request->input('code'))) {
            throw ValidationException::withMessages(['code' => 'That code is not right. Check the time on your phone is set automatically, and type the newest code.'])->errorBag('twoFactor');
        }
        $codes = $this->twoFactor->newRecoveryCodes();
        $user->forceFill(['two_factor_confirmed_at' => now(), 'two_factor_recovery_codes' => $codes])->save();
        AuditLog::record('two_factor.on', $user->name, [], $user);

        return redirect()->to(route('profile.edit').'#two-factor')->with('status', 'Two-step sign-in is on.')->with('recovery_codes', $codes);
    }

    public function recoveryCodes(Request $request): RedirectResponse
    {
        abort_unless($request->user()->hasTwoFactor(), 409);
        $request->validateWithBag('twoFactor', ['current_password' => ['required', 'current_password']]);
        $codes = $this->twoFactor->newRecoveryCodes();
        $request->user()->forceFill(['two_factor_recovery_codes' => $codes])->save();
        AuditLog::record('two_factor.codes', $request->user()->name, [], $request->user());

        return redirect()->to(route('profile.edit').'#two-factor')->with('status', 'New recovery codes made. The old ones no longer work.')->with('recovery_codes', $codes);
    }

    public function disable(Request $request): RedirectResponse
    {
        // Stopping half way through setting up needs no password; turning it off does.
        if ($request->user()->hasTwoFactor()) {
            $request->validateWithBag('twoFactor', ['current_password' => ['required', 'current_password']]);
            AuditLog::record('two_factor.off', $request->user()->name, [], $request->user());
        }
        $request->user()->forceFill(['two_factor_secret' => null, 'two_factor_confirmed_at' => null, 'two_factor_recovery_codes' => null])->save();

        return redirect()->to(route('profile.edit').'#two-factor')->with('status', 'Two-step sign-in is off.');
    }

    /** After a right password: ask for the code. */
    public function challenge(Request $request): View|RedirectResponse
    {
        return $request->session()->has('login.id') ? view('auth.two-factor-challenge') : redirect()->route('login');
    }

    public function verify(Request $request): RedirectResponse
    {
        $user = User::find($request->session()->get('login.id'));
        if (! $user || ! $user->hasTwoFactor() || ! $user->isActive()) {
            return redirect()->route('login');
        }
        $request->validate(['code' => 'nullable|string|max:20', 'recovery_code' => 'nullable|string|max:30']);

        // Five tries a minute, per person and address (OWASP: brute force).
        $key = 'two-factor:'.$user->id.'|'.$request->ip();
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages(['code' => 'Too many tries. Wait '.RateLimiter::availableIn($key).' seconds and try again.']);
        }
        $ok = $request->filled('recovery_code')
            ? $this->twoFactor->useRecoveryCode($user, $request->input('recovery_code'))
            : $this->twoFactor->verify($user, $request->input('code'));
        if (! $ok) {
            RateLimiter::hit($key);
            AuditLog::record('login.code_failed', $user->email, [], $user, $user);
            throw ValidationException::withMessages([$request->filled('recovery_code') ? 'recovery_code' : 'code' => $request->filled('recovery_code')
                ? 'That recovery code is not right, or was used already.'
                : 'That code is not right. Type the newest code from your app.']);
        }
        RateLimiter::clear($key);

        Auth::login($user, (bool) $request->session()->pull('login.remember'));
        AuditLog::record('login', $user->email, $request->filled('recovery_code') ? ['method' => [null, 'recovery code']] : [], $user, $user);
        $user->forceFill(['last_login_at' => now()])->saveQuietly();
        $request->session()->forget('login.id');
        $request->session()->regenerate();

        return redirect()->intended(route('dashboard', absolute: false));
    }
}
