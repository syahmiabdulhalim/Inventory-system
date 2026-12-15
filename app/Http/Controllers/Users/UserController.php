<?php

namespace App\Http\Controllers\Users;

use App\Http\Controllers\Controller;
use App\Mail\WelcomeMail;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;

/** People with "Branches and people: change" add people and choose their user type and branch. There is no public sign-up. */
class UserController extends Controller
{
    /** name => label, for every user type. */
    public static function roles(): array
    {
        return Role::orderBy('id')->pluck('name')->mapWithKeys(fn ($name) => [$name => ucfirst($name)])->all();
    }

    public function store(Request $request)
    {
        $request->merge(['email' => Str::lower(trim((string) $request->input('email')))]);
        $validated = $request->validateWithBag('newPerson', [
            'name' => 'required|string|max:255',
            'email' => ['required', 'string', 'email:rfc', 'max:255', Rule::unique('users')],
            ...$this->roleRules($request),
        ], ['email.unique' => 'Someone already has this email.'] + $this->roleMessages());

        $user = DB::transaction(function () use ($validated) {
            $user = User::create(['name' => $validated['name'], 'email' => $validated['email'], 'password' => Str::password(32)]);
            $user->forceFill(['branch_id' => $validated['branch_id'] ?? null])->save();

            AuditLog::record('user.role', "{$user->name} ({$user->email})", ['user_type' => [null, $validated['role']]], $user);

            return $user->assignRole($validated['role']);
        });

        return $this->sendPassword($request, $user, "{$user->name} added.");
    }

    /** Forgot it, never got the email, or it ran out: a new temporary password. */
    public function temporaryPassword(Request $request, User $user)
    {
        $this->refuseUnlessCanManage($request, $user);
        abort_unless($user->isActive(), 409);
        AuditLog::record('user.temp_password', "{$user->name} ({$user->email})", [], $user);

        return $this->sendPassword($request, $user, "New temporary password made for {$user->name}.", again: true);
    }

    /** Off-boarding: no more sign-in anywhere, alerts and emails stop; their history stays. */
    public function deactivate(Request $request, User $user)
    {
        $this->refuseUnlessCanManage($request, $user);
        if ($user->hasRole('admin') && User::role('admin')->active()->count() === 1) {
            throw ValidationException::withMessages(['person' => 'This is the last admin. Make someone else admin first.'])->errorBag('person'.$user->id);
        }
        DB::transaction(function () use ($user) {
            $user->forceFill(['deactivated_at' => now(), 'remember_token' => Str::random(60)])->save();
            // Signed in on another device: that session ends now.
            DB::table('sessions')->where('user_id', $user->id)->delete();
        });
        AuditLog::record('user.deactivated', "{$user->name} ({$user->email})", [], $user);

        return back(fallback: route('branches.index', ['tab' => 'people']))->with('status', "{$user->name} is turned off and signed out everywhere.");
    }

    /** Back again: they get a new temporary password, as the old one may be known to others. */
    public function reactivate(Request $request, User $user)
    {
        $this->refuseUnlessCanManage($request, $user);
        $user->forceFill(['deactivated_at' => null])->save();
        AuditLog::record('user.reactivated', "{$user->name} ({$user->email})", [], $user);

        return $this->sendPassword($request, $user, "{$user->name} is turned on again.", again: true);
    }

    /** Nobody turns themselves off, and only admins change admins. */
    private function refuseUnlessCanManage(Request $request, User $user): void
    {
        abort_if($user->is($request->user()), 403, 'Use your Profile page for your own account.');
        abort_if($user->hasRole('admin') && ! $request->user()->hasRole('admin'), 403, 'Only an admin can change an admin.');
    }

    /** Emails a temporary password; if the email fails, the admin sees it once to pass on in person. */
    private function sendPassword(Request $request, User $user, string $status, bool $again = false)
    {
        $password = $user->giveTemporaryPassword();
        $back = redirect()->route('branches.index', ['tab' => 'people']);
        try {
            Mail::to($user->email)->send(new WelcomeMail($user->load('branch'), $password, $request->user(), $again));
        } catch (\Throwable $e) {
            report($e);

            return $back->with('status', $status)->with('temporary_password', ['name' => $user->name, 'password' => $password]);
        }

        return $back->with('status', "{$status} They were emailed a temporary password, to change when they first sign in.");
    }

    public function update(Request $request, User $user)
    {
        // Each person's row on the page shows its own errors.
        $bag = 'person'.$user->id;
        $validated = $request->validateWithBag($bag, $this->roleRules($request), $this->roleMessages());

        // An admin who demotes themselves could leave the shop with no admin at all.
        if ($user->is($request->user()) && ! $user->hasRole($validated['role'])) {
            throw ValidationException::withMessages(['role' => 'You can\'t change your own role. Ask another admin.'])->errorBag($bag);
        }

        $before = $user->roles->pluck('name')->first();
        DB::transaction(function () use ($user, $validated) {
            $user->forceFill(['branch_id' => $validated['branch_id'] ?? null])->save();
            $user->syncRoles([$validated['role']]);
        });
        if ($before !== $validated['role']) {
            AuditLog::record('user.role', "{$user->name} ({$user->email})", ['user_type' => [$before, $validated['role']]], $user);
        }

        // Back to the same filter and page of the people list.
        return redirect()->back(fallback: route('branches.index', ['tab' => 'people']))->with('status', "{$user->name} updated.");
    }

    private function roleRules(Request $request): array
    {
        return [
            'role' => ['required', Rule::in(array_keys(self::roles())), function ($attribute, $value, $fail) use ($request) {
                // Nobody hands out more than they have: someone who can add people can't make themselves an admin through a friend.
                $type = Role::where('name', $value)->first();
                $actor = $request->user();
                if ($type && ! $actor->hasRole('admin')
                    && ($type->name === 'admin' || $type->permissions->pluck('name')->diff($actor->getAllPermissions()->pluck('name'))->isNotEmpty()
                        || ($type->branch_scope === 'all' && ! $actor->seesAllBranches()))) {
                    $fail('You can\'t give a user type that can do more than yours.');
                }
            }],
            // People kept to their own branch must have one.
            'branch_id' => ['nullable', 'integer', Rule::exists('branches', 'id'),
                Rule::requiredIf(fn () => Role::where('name', $request->input('role'))->value('branch_scope') === 'own')],
        ];
    }

    private function roleMessages(): array
    {
        return ['branch_id.required' => 'This user type only sees its own branch. Choose the branch they work at.'];
    }
}
