<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;

/** First sign-in with a temporary password: choose your own before anything else. */
class FirstPasswordController extends Controller
{
    public function edit(Request $request)
    {
        return $request->user()->must_change_password ? view('auth.first-password') : redirect()->route('dashboard');
    }

    public function update(Request $request)
    {
        $user = $request->user();
        abort_unless($user->must_change_password, 409);
        $request->validate(['password' => ['required', Password::defaults(), 'confirmed', function ($attribute, $value, $fail) use ($user) {
            if (Hash::check($value, $user->password)) {
                $fail('Choose a new password, not the temporary one.');
            }
        }]]);
        $user->forceFill(['password' => $request->input('password'), 'must_change_password' => false, 'password_expires_at' => null])->save();
        AuditLog::record('password.changed', $user->email, ['first_sign_in' => [null, 'yes']], $user);

        return redirect()->intended(route('dashboard'))->with('status', 'Password saved. Welcome, '.$user->name.'.');
    }
}
